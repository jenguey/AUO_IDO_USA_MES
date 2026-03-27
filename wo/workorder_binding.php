<?php
// 文件路徑: wo/workorder_binding.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

include '../batchapp/db.php';

// 取得進行中的工單 (In Progress)
$sql = "SELECT w.id, w.order_no, w.plate_type, p.project_name 
        FROM work_orders w
        LEFT JOIN projects p ON w.project_id = p.id
        WHERE w.status = 'In Progress' 
        ORDER BY w.order_no ASC";
$res = $conn->query($sql);
$orders = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $wo_id = (int)$_POST['work_order_id'];
    $barcode_input = trim($_POST['barcode_input']);
    // 分割字串並移除空白行
    $barcodes = array_filter(array_map('trim', explode("\n", $barcode_input)));
    
    if ($wo_id > 0 && !empty($barcodes)) {
        
        // 1. 準備查詢語句 (Lookup SQL)
        $sql_lookup = "SELECT i.Mtrl_name, t.Mtrl_type 
                       FROM h_dax_mtrl_issue i
                       LEFT JOIN c_mat_mtrltype t ON i.Mtrl_name = t.Mtrl_name
                       WHERE i.Mtrl_barcode = ? 
                       LIMIT 1";
        $stmt_lookup = $conn->prepare($sql_lookup);

        // 暫存掃描資料與需要清理的群組
        $scan_data = [];
        $groups_to_clear = []; // 格式: "Name|Type" 用於去重

        // --- 階段一：預先查詢所有條碼資訊 ---
        foreach ($barcodes as $code) {
            if(empty($code)) continue;

            $stmt_lookup->bind_param("s", $code);
            $stmt_lookup->execute();
            $res_lookup = $stmt_lookup->get_result();
            $row = $res_lookup->fetch_assoc();

            $m_name = $row ? $row['Mtrl_name'] : null;
            $m_type = $row ? $row['Mtrl_type'] : null;

            // 加入待寫入清單
            $scan_data[] = [
                'code' => $code,
                'name' => $m_name,
                'type' => $m_type
            ];

            // 記錄需要「洗掉」舊資料的分類 (僅針對已識別出 Name 和 Type 的材料)
            if ($m_name && $m_type) {
                $key = $m_name . '|||' . $m_type; // 使用特殊分隔符避免撞名
                $groups_to_clear[$key] = [
                    'name' => $m_name,
                    'type' => $m_type
                ];
            }
        }
        $stmt_lookup->close();

        // --- 階段二：資料庫交易處理 (刪除舊的 -> 寫入新的) ---
        $conn->begin_transaction();
        try {
            $del_count = 0;
            $ins_count = 0;

            // 2.1 執行「洗掉」動作：刪除該工單下，符合本次掃描類型的舊資料
            // 邏輯：既然我這次重新掃描了 "Resistor A"，代表我要用這次的清單完全取代舊的 "Resistor A" 清單
            if (!empty($groups_to_clear)) {
                $sql_del = "DELETE FROM material_bindings 
                            WHERE work_order_id = ? 
                            AND material_name = ? 
                            AND material_type = ?";
                $stmt_del = $conn->prepare($sql_del);
                
                foreach ($groups_to_clear as $group) {
                    $stmt_del->bind_param("iss", $wo_id, $group['name'], $group['type']);
                    $stmt_del->execute();
                    $del_count += $conn->affected_rows;
                }
                $stmt_del->close();
            }

            // 2.2 執行寫入/更新動作
            // 使用 ON DUPLICATE KEY UPDATE 確保如果條碼原本在別的工單，會被搶過來
            $sql_insert = "INSERT INTO material_bindings 
                           (work_order_id, material_barcode, material_name, material_type, bind_time) 
                           VALUES (?, ?, ?, ?, NOW()) 
                           ON DUPLICATE KEY UPDATE 
                               work_order_id = VALUES(work_order_id), 
                               material_name = VALUES(material_name),
                               material_type = VALUES(material_type),
                               bind_time = NOW()";
            $stmt_insert = $conn->prepare($sql_insert);

            foreach ($scan_data as $item) {
                $stmt_insert->bind_param("isss", $wo_id, $item['code'], $item['name'], $item['type']);
                $stmt_insert->execute();
                $ins_count++;
            }
            $stmt_insert->close();

            $conn->commit();
            $message = "✅ Success: Bound $ins_count items. (Cleared $del_count old records of same type). <br>中文: 成功綁定 $ins_count 筆。 (已依據材料類型清除 $del_count 筆舊紀錄，確保數量正確)";

        } catch (Exception $e) {
            $conn->rollback();
            $message = "❌ Error: Database transaction failed. (錯誤: " . $e->getMessage() . ")";
        }
        
    } else {
        $message = "⚠️ Warning: Please select a work order and input barcodes. (中文: 請選擇工單並輸入條碼)";
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Material Binding | 工單綁料</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 p-8">
    <div class="max-w-4xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        <h1 class="text-3xl font-bold mb-6 text-gray-800">Material Binding / 工單綁料</h1>
        
        <?php if ($message): ?>
            <div class="p-4 mb-4 rounded-lg shadow-sm 
                <?php echo str_contains($message, '✅') ? 'bg-green-100 text-green-700' : (str_contains($message, '❌') ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700'); ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-6">
            <div>
                <label for="work_order_id" class="block text-sm font-medium text-gray-700">
                    Select Work Order (In Progress) / 選擇工單
                </label>
                <select name="work_order_id" id="work_order_id" required 
                        class="mt-1 block w-full border border-gray-300 rounded-md p-2 shadow-sm focus:ring-indigo-500 focus:border-indigo-500 bg-white">
                    <option value="">-- Select Order / 請選擇工單 --</option>
                    <?php if (empty($orders)): ?>
                        <option disabled>No active orders / 無進行中工單</option>
                    <?php else: ?>
                        <?php foreach ($orders as $o): ?>
                            <option value="<?= $o['id'] ?>">
                                <?php 
                                    $proj_name = $o['project_name'] ? " - {$o['project_name']}" : "";
                                    echo htmlspecialchars("WO: {$o['order_no']} (Type: {$o['plate_type']}){$proj_name}"); 
                                ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div>
                <label for="barcode_input" class="block text-sm font-medium text-gray-700">
                    Barcodes (One per line) / 條碼輸入 (一行一個)
                </label>
                <textarea name="barcode_input" id="barcode_input" rows="10" required 
                          class="mt-1 block w-full border border-gray-300 rounded-md p-3 font-mono text-sm shadow-sm focus:ring-indigo-500 focus:border-indigo-500" 
                          placeholder="Scan barcodes here... / 在此刷入條碼..."></textarea>
                <p class="text-xs text-gray-500 mt-2">
                    Tip: System will replace existing records for the scanned material types in this Work Order.<br>
                    提示: 系統將會「洗掉」此工單中與掃描條碼相同材料類型的舊紀錄，並以本次掃描的清單為準。
                </p>
            </div>

            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-4 rounded transition duration-150 shadow-md">
                Bind Materials / 綁定材料
            </button>
        </form>
        
        <div class="mt-6 text-center border-t pt-4">
             <a href="workorder_list.php" class="text-indigo-600 hover:text-indigo-900 font-medium hover:underline">
                &larr; Back to Work Order List / 返回工單列表
             </a>
        </div>

        <div class="mt-6 text-center border-t pt-4">
             <a href="workorder_binding_manage.php" class="text-indigo-600 hover:text-indigo-900 font-medium hover:underline">
                &larr; Back to Binding Management / 返回綁料管理
             </a>
        </div>

    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('barcode_input').focus();
        });
    </script>
</body>
</html>