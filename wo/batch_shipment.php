<?php
// 檔案位置: wo/batch_shipment.php
// 功能: 裝車出貨管理 (修正版: 增加二次確認掃描 & 裝車人員紀錄)

// --- 1. 除錯設定 ---
ini_set('display_errors', 1);
error_reporting(E_ALL);

// --- 2. 資料庫連線 ---
$db_path = '../batchapp/db.php';
if (file_exists($db_path)) {
    include $db_path;
} else {
    die("❌ 錯誤：找不到資料庫連線檔案 ($db_path)");
}

date_default_timezone_set('Asia/Taipei');

// --- 3. 輔助函式 ---
function get_param($key, $default = null) {
    return $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$key]) ? trim($_POST[$key]) : $default;
}

function generate_shipment_no($conn) {
    $prefix = 'SH-' . date('Ymd') . '-';
    
    $checkTable = $conn->query("SHOW TABLES LIKE 'shipments'");
    if($checkTable->num_rows == 0) {
        die("❌ 資料庫錯誤：找不到 `shipments` 資料表。");
    }

    $stmt = $conn->prepare("SELECT shipment_no FROM shipments WHERE shipment_no LIKE ? ORDER BY shipment_no DESC LIMIT 1");
    $param = $prefix . '%';
    $stmt->bind_param("s", $param);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $next_seq = 1;
    if ($row = $result->fetch_assoc()) {
        $last_seq = (int)substr($row['shipment_no'], -3);
        $next_seq = $last_seq + 1;
    }
    $stmt->close();
    return $prefix . str_pad($next_seq, 3, '0', STR_PAD_LEFT);
}

// --- 4. 變數初始化 ---
$vehicle_no = get_param('vehicle_no');
$loader_names = get_param('loader_names'); // 新增：裝車人員

// 原始輸入
$stacks_input = [
    1 => get_param('stack_1', ''),
    2 => get_param('stack_2', ''),
    3 => get_param('stack_3', '')
];

// 確認輸入 (用於後端雙重檢查)
$verify_input = [
    1 => get_param('verify_stack_1', ''),
    2 => get_param('verify_stack_2', ''),
    3 => get_param('verify_stack_3', '')
];

$error_message = '';
$shipment_data = null; 

// --- 5. 表單提交處理 ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($vehicle_no)) {
    
    // ★★★ 0. 後端強制檢查：原始輸入 vs 確認輸入 是否一致 ★★★
    foreach ($stacks_input as $key => $val) {
        // 移除前後空白後比對，確保字串完全一致（包含順序）
        if (trim($val) !== trim($verify_input[$key])) {
            $error_message = "❌ 驗證失敗！Stack {$key} 的「原始掃描」與「確認掃描」內容或順序不符。";
            break;
        }
    }

    if (empty($loader_names)) {
        $error_message = "❌ 請填寫裝車人員 (Loader)。";
    }

    $all_pls = []; // 存所有 PL 號碼
    $stack_data = []; // [stack_id => [pl1, pl2...]]

    // A. 整理輸入資料
    $has_data = false;
    
    if (empty($error_message)) {
        foreach ($stacks_input as $stack_id => $content) {
            // 分割並去空、去重複 (這裡的 unique 只能過濾"同一落"內的重複)
            $pls = array_filter(array_unique(preg_split('/\s+|,/', $content))); 
            if (!empty($pls)) {
                $has_data = true;
                if (count($pls) > 6) {
                    $error_message = "❌ 第 {$stack_id} 落 (Stack {$stack_id}) 數量超過 6 箱，請檢查！";
                    break;
                }
                $stack_data[$stack_id] = array_values($pls);
                // 將此落的箱號合併到總表中
                $all_pls = array_merge($all_pls, $pls);
            }
        }

        if (empty($error_message) && !$has_data) {
            $error_message = "請至少輸入或掃描一個 Packing List 號碼。";
        }
    }

    // ★★★ 新增卡控：檢查本次輸入中是否有重複箱號 (跨 Stack 重複) ★★★
    if (empty($error_message)) {
        $counts = array_count_values($all_pls); // 計算每個箱號出現的次數
        $duplicates_in_form = [];
        foreach ($counts as $pl => $count) {
            if ($count > 1) {
                $duplicates_in_form[] = $pl;
            }
        }
        
        if (!empty($duplicates_in_form)) {
            $error_message = "❌ 重複掃描！以下箱號同時出現在不同落 (Stacks) 中，請修正: <br>" . implode(', ', $duplicates_in_form);
        }
    }

    // B. 資料庫驗證與卡控
    if (empty($error_message) && !empty($all_pls)) {
        $conn->begin_transaction();
        try {
            // 準備查詢參數
            $placeholders = implode(',', array_fill(0, count($all_pls), '?'));
            $types = str_repeat('s', count($all_pls));

            // B-1. 查詢 PL 是否存在，並抓取 Part No 與 Work Order 資訊
            // 同時 LEFT JOIN shipment_details 檢查是否已出貨
            $sql_check = "
                SELECT 
                    pl.packing_list_no, 
                    w.part_no,
                    (SELECT COUNT(*) FROM shipment_details sd WHERE sd.packing_list_no = pl.packing_list_no) as shipped_count
                FROM packing_lists pl
                JOIN work_orders w ON pl.work_order_id = w.id
                WHERE pl.packing_list_no IN ($placeholders)
            ";

            $stmt_check = $conn->prepare($sql_check);
            if (!$stmt_check) throw new Exception("查詢準備失敗: " . $conn->error);

            $stmt_check->bind_param($types, ...$all_pls);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();
            
            $valid_pls_info = [];
            while ($row = $result_check->fetch_assoc()) {
                $valid_pls_info[$row['packing_list_no']] = $row;
            }
            $stmt_check->close();

            // B-2. 執行驗證邏輯
            $first_part_no = null;
            $invalid_pls = [];
            $shipped_pls = [];
            
            foreach ($all_pls as $pl) {
                // 1. 檢查是否存在
                if (!isset($valid_pls_info[$pl])) {
                    $invalid_pls[] = $pl;
                    continue;
                }

                $info = $valid_pls_info[$pl];

                // 2. 檢查是否重複出貨
                if ($info['shipped_count'] > 0) {
                    $shipped_pls[] = $pl;
                }

                // 3. 檢查 Part No 一致性
                $current_part_no = strtoupper(trim($info['part_no']));
                if ($first_part_no === null) {
                    $first_part_no = $current_part_no;
                } else {
                    if ($first_part_no !== $current_part_no) {
                        throw new Exception("❌ Part No 不一致！<br>混入了不同料號: <strong>$current_part_no</strong> (預期為: $first_part_no)");
                    }
                }
            }
            
            // 彙整錯誤訊息
            if (!empty($invalid_pls)) {
                throw new Exception("以下 Packing List 號碼無效或不存在: " . implode(', ', array_unique($invalid_pls)));
            }
            if (!empty($shipped_pls)) {
                throw new Exception("以下 Packing List 已經出貨過 (Cannot ship twice): " . implode(', ', array_unique($shipped_pls)));
            }

            // C. 寫入 shipments 主表 (新增 loader_names)
            $shipment_no = generate_shipment_no($conn);
            
            // 注意：請確保 DB 中已新增 loader_names 欄位
            $sql_insert = "INSERT INTO shipments (shipment_no, vehicle_no, loader_names, created_at) VALUES (?, ?, ?, NOW())";
            $stmt_insert = $conn->prepare($sql_insert);
            if (!$stmt_insert) throw new Exception("主表寫入失敗 (請檢查資料庫是否已有 loader_names 欄位): " . $conn->error);
            
            $stmt_insert->bind_param("sss", $shipment_no, $vehicle_no, $loader_names);
            $stmt_insert->execute();
            $shipment_id = $conn->insert_id;
            $stmt_insert->close();

            // D. 寫入 shipment_details
            $stmt_detail = $conn->prepare("INSERT INTO shipment_details (shipment_id, packing_list_no, stack_id, stack_seq) VALUES (?, ?, ?, ?)");
            
            foreach ($stack_data as $s_id => $pl_list) {
                foreach ($pl_list as $index => $pl_no) {
                    $seq = $index + 1; 
                    $stmt_detail->bind_param("isii", $shipment_id, $pl_no, $s_id, $seq);
                    $stmt_detail->execute();
                }
            }
            $stmt_detail->close();

            $conn->commit();

            // E. 查詢完整資料 (顯示用)
            $query_full = "
                SELECT 
                    sd.packing_list_no,
                    sd.stack_id,
                    sd.stack_seq,
                    w.order_no,
                    w.part_no,
                    CONCAT('Type: ', w.plate_type) AS product_info,
                    pl.total_steel_count
                FROM shipment_details sd
                JOIN packing_lists pl ON sd.packing_list_no = pl.packing_list_no
                JOIN work_orders w ON pl.work_order_id = w.id
                WHERE sd.shipment_id = ?
                ORDER BY sd.stack_id ASC, sd.stack_seq ASC
            ";
            $stmt_full = $conn->prepare($query_full);
            $stmt_full->bind_param("i", $shipment_id);
            $stmt_full->execute();
            $result_full = $stmt_full->get_result();
            
            $loaded_items_by_stack = [1 => [], 2 => [], 3 => []];
            $total_qty = 0;
            $common_part_no = '';
            
            while ($row = $result_full->fetch_assoc()) {
                $sid = $row['stack_id'] ?: 1;
                $loaded_items_by_stack[$sid][] = $row;
                $total_qty += $row['total_steel_count'];
                $common_part_no = $row['part_no'];
            }

            $shipment_data = [
                'shipment_no' => $shipment_no,
                'vehicle_no' => $vehicle_no,
                'loader_names' => $loader_names,
                'part_no' => $common_part_no,
                'created_at' => date('Y-m-d H:i:s'),
                'stacks' => $loaded_items_by_stack,
                'total_qty' => $total_qty
            ];

        } catch (Exception $e) {
            $conn->rollback();
            $error_message = "系統錯誤: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🚚 裝車出貨管理 (Double Check Mode)</title>
    <script src="../js/tailwindcss.js"></script>
    <style>
        body { background-color: #f3f4f6; }
        /* 增加驗證區塊的視覺差異 */
        .verify-box { background-color: #fffbeb; border-color: #fcd34d; }
        .verify-box:focus { ring-color: #fbbf24; border-color: #f59e0b; }
    </style>
</head>
<body class="p-4">

<div class="max-w-6xl mx-auto">

    <div class="bg-white p-6 rounded-lg shadow-md mb-8">
        <h1 class="text-3xl font-bold text-gray-800 mb-2 flex items-center">
            🚚 裝車出貨紀錄 (Double Check Mode)
        </h1>
        <p class="text-gray-500 mb-6 text-sm">程序：輸入資料 -> 二次掃描確認 (順序需一致) -> 儲存 <br> Workflow: Input → Rescan for verification (same order required) → Save</p>

        <?php if ($error_message): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6" role="alert">
                <p class="font-bold text-lg">⚠️ 錯誤訊息 (Error)</p>
                <p><?php echo $error_message; ?></p>
            </div>
        <?php endif; ?>

        <?php if ($shipment_data): ?>
            <div class="bg-green-50 border border-green-200 rounded-lg p-6 mb-6">
                <div class="flex items-center justify-between mb-4 border-b border-green-200 pb-4">
                    <div>
                        <h2 class="text-2xl font-bold text-green-800">✅ 裝車紀錄已儲存 (Saved)</h2>
                        <p class="text-green-700">Shipment No: <strong><?php echo $shipment_data['shipment_no']; ?></strong></p>
                    </div>
                    <div class="text-right">
                        <a href="batch_shipment.php" class="inline-block bg-blue-600 text-white px-6 py-3 rounded hover:bg-blue-700 font-bold shadow transition">
                            ⟳ 下一車 (Next Vehicle)
                        </a>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6 text-sm">
                    <div class="bg-white p-3 rounded border">
                        <span class="text-gray-500 block">Vehicle No</span>
                        <span class="text-xl font-bold"><?php echo htmlspecialchars($shipment_data['vehicle_no']); ?></span>
                    </div>
                    <div class="bg-white p-3 rounded border">
                        <span class="text-gray-500 block">Loader(s)</span>
                        <span class="text-lg font-bold text-gray-700 whitespace-pre-line"><?php echo htmlspecialchars($shipment_data['loader_names']); ?></span>
                    </div>
                    <div class="bg-white p-3 rounded border">
                        <span class="text-gray-500 block">Part No</span>
                        <span class="text-xl font-bold text-blue-700"><?php echo htmlspecialchars($shipment_data['part_no']); ?></span>
                    </div>
                    <div class="bg-white p-3 rounded border">
                        <span class="text-gray-500 block">Total Qty</span>
                        <span class="text-xl font-bold"><?php echo number_format($shipment_data['total_qty']); ?> pcs</span>
                    </div>
                </div>

                <h3 class="font-bold text-gray-700 mb-2">Loaded Items / 裝載明細</h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <?php for($i=1; $i<=3; $i++): ?>
                    <div class="border border-gray-300 rounded overflow-hidden bg-white">
                        <div class="bg-gray-100 text-center font-bold py-2 border-b border-gray-300 text-gray-700">
                            Stack <?php echo $i; ?>
                        </div>
                        <div class="p-2 space-y-2">
                            <?php 
                            $items = $shipment_data['stacks'][$i] ?? [];
                            if (empty($items)): ?>
                                <div class="text-center text-gray-400 py-4 italic text-sm">- Empty -</div>
                            <?php else: 
                                foreach($items as $item): ?>
                                <div class="bg-blue-50 border border-blue-100 p-2 rounded flex justify-between items-center">
                                    <div>
                                        <div class="text-xs font-bold text-blue-800"><?php echo $item['packing_list_no']; ?></div>
                                        <div class="text-[10px] text-gray-500"><?php echo $item['order_no']; ?></div>
                                    </div>
                                    <div class="text-xs font-bold bg-white px-2 py-1 rounded border">
                                        <?php echo $item['total_steel_count']; ?>
                                    </div>
                                </div>
                            <?php endforeach; endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$shipment_data): ?>
        <form method="POST" action="" onsubmit="return validateForm()">
            <div class="flex flex-wrap -mx-3 mb-6">
                <div class="w-full md:w-1/3 px-3 mb-6 md:mb-0">
                    <label class="block text-sm font-bold text-gray-700 mb-2">車號 / Vehicle No.</label>
                    <input type="text" name="vehicle_no" value="<?php echo htmlspecialchars($vehicle_no ?? ''); ?>" required 
                           class="w-full p-3 border border-gray-300 rounded focus:ring-2 focus:ring-blue-500 font-bold text-lg uppercase" 
                           placeholder="EX: ABC-1234">
                </div>
                <div class="w-full md:w-2/3 px-3">
                    <label class="block text-sm font-bold text-gray-700 mb-2">裝車人員 / Loader(s)</label>
                    <textarea name="loader_names" rows="2" required
                              class="w-full p-2 border border-gray-300 rounded focus:ring-2 focus:ring-blue-500 text-base"
                              placeholder="Loading personnel (line break or comma-separated)"><?php echo htmlspecialchars($loader_names ?? ''); ?></textarea>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <?php for($i=1; $i<=3; $i++): ?>
                <div class="flex flex-col gap-4">
                    <div class="bg-blue-50 p-4 rounded-lg border border-blue-200 shadow-sm flex-1">
                        <div class="flex justify-between mb-2">
                            <label class="font-bold text-blue-900 text-lg">Column <?php echo $i; ?> (Primary)</label>
                            <span class="text-xs text-blue-600 bg-white px-2 py-1 rounded border border-blue-100">Max 6</span>
                        </div>
                        <textarea name="stack_<?php echo $i; ?>" id="stack_<?php echo $i; ?>" rows="6" 
                                  class="w-full p-3 border border-blue-300 rounded focus:ring-2 focus:ring-blue-500 font-mono text-sm shadow-inner" 
                                  placeholder="BOX..."><?php echo htmlspecialchars($stacks_input[$i] ?? ''); ?></textarea>
                    </div>

                    <div class="bg-yellow-50 p-4 rounded-lg border border-yellow-200 shadow-sm flex-1">
                         <div class="flex justify-between mb-2">
                            <label class="font-bold text-yellow-800 text-lg">Column <?php echo $i; ?> (Verify)</label>
                            <span class="text-xs text-yellow-700 bg-white px-2 py-1 rounded border border-yellow-200">Double Check</span>
                        </div>
                        <textarea name="verify_stack_<?php echo $i; ?>" id="verify_stack_<?php echo $i; ?>" rows="6" 
                                  class="w-full p-3 border border-yellow-300 rounded focus:ring-2 focus:ring-yellow-500 font-mono text-sm shadow-inner verify-box" 
                                  placeholder="LABEL (Must be in the same order)"><?php echo htmlspecialchars($verify_input[$i] ?? ''); ?></textarea>
                    </div>
                </div>
                <?php endfor; ?>
            </div>

            <button type="submit" class="w-full bg-blue-700 text-white font-bold py-4 px-4 rounded hover:bg-blue-800 shadow-lg transition duration-200 flex justify-center items-center text-xl">
                <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                確認無誤並儲存 (Verify & Save)
            </button>
        </form>
        <?php endif; ?>
    </div>

</div>

<script>
    function validateForm() {
        let hasData = false;
        let valid = true;
        
        // 1. 基本檢查 & 數量檢查
        for(let i=1; i<=3; i++) {
            const primaryEl = document.getElementById('stack_'+i);
            const verifyEl = document.getElementById('verify_stack_'+i);
            
            const valPrimary = primaryEl.value.trim();
            const valVerify = verifyEl.value.trim();

            // 若有輸入資料
            if(valPrimary) {
                hasData = true;
                const lines = valPrimary.split(/\n|,/).filter(s => s.trim() !== '');
                
                // 數量卡控
                if(lines.length > 6) {
                    //alert('Stack '+i+' 數量超過 6 箱 (目前: '+lines.length+')');
                    alert(
                      'Stack ' + i + ' 數量超過 6 箱 (目前: ' + lines.length + ')\n\n' +
                      'Stack ' + i + ' exceeds the limit of 6 boxes (Current: ' + lines.length + ').'
                    );
                    primaryEl.focus();
                    return false;
                }
            }

            // 2. 核心檢查：比對原始輸入 vs 確認輸入
            // 注意：這裡直接比對字串，強制要求順序與內容完全一致
            if(valPrimary !== valVerify) {
                //alert('⚠️ 驗證失敗 (Stack '+i+')\n\n「原始掃描」與「確認掃描」不一致！\n請確保兩次掃描的內容與順序完全相同。');
                alert(
                  '⚠️ 驗證失敗 (Stack ' + i + ')\n\n' +
                  '「原始掃描」與「確認掃描」不一致！\n' +
                  '請確保兩次掃描的內容與順序完全相同。\n\n' +
                  '⚠️ Verification Failed (Stack ' + i + ')\n\n' +
                  'The original scan and the confirmation scan do not match.\n' +
                  'Please ensure that both scans have exactly the same content and order.'
                );
                
                // 視覺提示錯誤
                verifyEl.style.backgroundColor = "#fee2e2"; // 紅色背景
                verifyEl.focus();
                return false;
            } else {
                verifyEl.style.backgroundColor = ""; // 恢復原狀
            }
        }

        if(valid && !hasData) {
            //alert('請至少在一落中掃描 Packing List 條碼');
            alert(
              '請至少在一落中掃描 Packing List 條碼\n\n' +
              'Please scan the Packing List barcode in at least one stack.'
            );
            return false;
        }

        const loader = document.getElementsByName('loader_names')[0].value.trim();
        if(!loader) {
            alert('請輸入裝車人員 (Loader)');
            document.getElementsByName('loader_names')[0].focus();
            return false;
        }

        return valid;
    }
</script>

</body>
</html>
<?php if(isset($conn)) $conn->close(); ?>