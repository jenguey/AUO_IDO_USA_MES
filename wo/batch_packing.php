<?php
// htdocs/wo/batch_packing.php
// 說明：保留自動化掃描邏輯，加入記錄人員、檢查確認機制、結單自動列印標籤
// 修改日期：2026/02/24 (加入 Gen4 單號生成邏輯: USA -> IDO)
// 修改日期：2026/03/03 (新增 EL02 缺片卡控：不足 4 片禁止打包)
// 修改日期：2026/03/09 (修正單號生成重複 Duplicate entry 邏輯)
// 修改日期：2026/03/10 (調整卡控數量來自工單 modules_per_sheet，預設為 4 片)
// 修改日期：2026/03/10 (優化：Gen4 模式下長度/顏色/功率改為靠右對齊)

ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start(); 

$db_path = '../batchapp/db.php';
if (file_exists($db_path)) {
    include $db_path;
} else {
    $conn = null;
}

date_default_timezone_set('Asia/Taipei');

if (isset($_POST['recorder_name'])) {
    $_SESSION['recorder_name'] = trim($_POST['recorder_name']);
}
$recorder_name = $_SESSION['recorder_name'] ?? '';

$msg = '';
$error = '';
$current_pl_id = isset($_POST['packing_list_id']) ? intval($_POST['packing_list_id']) : null;
$current_pl_info = null;
$current_items = [];

function generate_packing_list_no($conn, $project_type)
{
    $year_short = date('y'); 
    $mid_code = ($project_type === 'Gen4') ? 'ID' : 'US';
    $prefix_full = 'BOX' . $year_short . $mid_code; 
    
    if (!$conn) return $prefix_full . '00000001'; 

    $stmt = $conn->prepare("SELECT packing_list_no FROM packing_lists WHERE packing_list_no LIKE ? ORDER BY id DESC LIMIT 1");
    $search_pattern = $prefix_full . '%';
    $stmt->bind_param("s", $search_pattern);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $last_no = $row['packing_list_no'];
        $num_part = str_replace($prefix_full, '', $last_no);
        $sequence = (int)$num_part;
        $new_sequence = $sequence + 1;
    } else {
        $new_sequence = 1;
    }
    return $prefix_full . sprintf('%08d', $new_sequence);
}

if (isset($_GET['action']) && $_GET['action'] === 'finish') {
    header("Location: batch_packing.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['steel_id']) && $conn) {
    $steel_id_input = trim($_POST['steel_id']);
    
    if (empty($recorder_name)) {
        $error = "請先輸入記錄人員姓名 (Recorder Name)";
    } elseif (!empty($steel_id_input)) {
        $sql = "SELECT s.id, s.work_order_id, s.steel_id_no, 
                       w.order_no, w.part_no, w.product_name, w.length, w.color, w.nominal_power,
                       w.modules_per_sheet, 
                       p.project_name, p.project_type
                FROM steel_ids s
                JOIN work_orders w ON s.work_order_id = w.id
                LEFT JOIN projects p ON w.project_id = p.id
                WHERE s.steel_id_no = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $steel_id_input);
        $stmt->execute();
        $res = $stmt->get_result();
        
        if ($res->num_rows === 0) {
            $error = "Error: Steel ID '{$steel_id_input}' not found!";
        } else {
            $steel_data = $res->fetch_assoc();
            
            $chk_dup = $conn->prepare("SELECT id FROM packing_list_details WHERE steel_id_no = ?");
            $chk_dup->bind_param("s", $steel_id_input);
            $chk_dup->execute();
            
            if ($chk_dup->get_result()->num_rows > 0) {
                $error = "Error: Steel ID '{$steel_id_input}' is already packed!";
            } else {
                if ($current_pl_id) {
                    $chk_pl = $conn->prepare("SELECT w.part_no FROM packing_lists pl JOIN work_orders w ON pl.work_order_id = w.id WHERE pl.id = ?");
                    $chk_pl->bind_param("i", $current_pl_id);
                    $chk_pl->execute();
                    $pl_data = $chk_pl->get_result()->fetch_assoc();
                    
                    if ($pl_data) {
                        $current_part_no = strtoupper(trim($pl_data['part_no']));
                        $new_part_no = strtoupper(trim($steel_data['part_no']));
                        if ($current_part_no !== $new_part_no) {
                            $error = "CRITICAL ERROR: Part No Mismatch! Box is {$current_part_no}, Item is {$new_part_no}.";
                        }
                    }
                }

                if (empty($error)) {
                    $db_modules = intval($steel_data['modules_per_sheet'] ?? 0);
                    $required_qty = ($db_modules > 0) ? $db_modules : 4;

                    $sql_el_chk = "SELECT COUNT(DISTINCT sn_9g) as qty 
                                   FROM `el_report_data` 
                                   WHERE metal_sheet_id = ? 
                                   AND el_type in ('EL02','GEN4_EL02') 
                                   AND sn_9g <> ''";
                    
                    $stmt_el = $conn->prepare($sql_el_chk);
                    $stmt_el->bind_param("s", $steel_id_input);
                    $stmt_el->execute();
                    $el_res = $stmt_el->get_result()->fetch_assoc();
                    $el_qty = intval($el_res['qty'] ?? 0);

                    if ($el_qty < $required_qty) {
                        $missing = $required_qty - $el_qty;
                        $error = "QUALITY ALERT: Steel ID '{$steel_id_input}' 只有 {$el_qty} 片 (需滿 {$required_qty} 片，缺少 {$missing} 片)，禁止打包！";
                    }
                }

                if (empty($error)) {
                    $conn->begin_transaction();
                    try {
                        if (!$current_pl_id) {
                            $new_pl_no = generate_packing_list_no($conn, $steel_data['project_type']);
                            $creator = !empty($recorder_name) ? $recorder_name : 'Admin';
                            $ins_pl = $conn->prepare("INSERT INTO packing_lists (packing_list_no, work_order_id, created_by) VALUES (?, ?, ?)");
                            $ins_pl->bind_param("sis", $new_pl_no, $steel_data['work_order_id'], $creator);
                            $ins_pl->execute();
                            $current_pl_id = $conn->insert_id;
                        }
                        
                        $seq_sql = "SELECT COALESCE(MAX(scan_sequence), 0) + 1 as next_seq FROM packing_list_details WHERE packing_list_id = ?";
                        $seq_stmt = $conn->prepare($seq_sql);
                        $seq_stmt->bind_param("i", $current_pl_id);
                        $seq_stmt->execute();
                        $next_seq = $seq_stmt->get_result()->fetch_assoc()['next_seq'];

                        $ins_det = $conn->prepare("INSERT INTO packing_list_details (packing_list_id, steel_id_no, scan_sequence) VALUES (?, ?, ?)");
                        $ins_det->bind_param("isi", $current_pl_id, $steel_id_input, $next_seq);
                        $ins_det->execute();
                        
                        $upd_cnt = $conn->prepare("UPDATE packing_lists SET total_steel_count = total_steel_count + 1 WHERE id = ?");
                        $upd_cnt->bind_param("i", $current_pl_id);
                        $upd_cnt->execute();

                        $conn->commit();
                        $msg = "Added: " . $steel_id_input;
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "System Error: " . $e->getMessage();
                    }
                }
            }
        }
    }
}

if ($current_pl_id && $conn) {
    $sql_info = "SELECT pl.packing_list_no, pl.created_at, pl.total_steel_count, pl.created_by,
                        w.order_no, w.part_no, w.product_name, w.length, w.color, w.nominal_power,
                        p.project_name, p.project_type
                 FROM packing_lists pl
                 JOIN work_orders w ON pl.work_order_id = w.id
                 LEFT JOIN projects p ON w.project_id = p.id
                 WHERE pl.id = ?";
    $stmt = $conn->prepare($sql_info);
    $stmt->bind_param("i", $current_pl_id);
    $stmt->execute();
    $current_pl_info = $stmt->get_result()->fetch_assoc();
    
    $sql_items = "SELECT * FROM packing_list_details WHERE packing_list_id = ? ORDER BY scan_sequence ASC";
    $stmt = $conn->prepare($sql_items);
    $stmt->bind_param("i", $current_pl_id);
    $stmt->execute();
    $current_items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AUO Packing List (Batch)</title>
    <script src="../js/tailwindcss.js"></script>
    <script src="../js/JsBarcode.all.min.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Arial:wght@400;700&display=swap');
        body { font-family: Arial, Helvetica, sans-serif; background-color: #f3f4f6; color: #000; }
        .control-panel { max-width: 800px; margin: 20px auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .packing-list-page { width: 210mm; min-height: 297mm; background: white; margin: 0 auto 20px auto; padding: 10mm 15mm; box-sizing: border-box; position: relative; }
        .custom-table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        .custom-table thead tr { border-top: 2px solid #000; border-bottom: 2px solid #000; }
        .custom-table th { text-align: center; padding: 12px 4px; font-weight: normal; font-size: 14px; vertical-align: top; color: #000; }
        .custom-table th:first-child { text-align: left; padding-left: 10px; }
        .custom-table tbody tr { border-bottom: 1px solid #ccc; }
        .custom-table td { padding: 10px 4px; font-size: 14px; vertical-align: middle; text-align: center; color: #000; }
        .custom-table td:first-child { text-align: left; font-weight: bold; padding-left: 10px; }
        
        /* Gen4 對齊優化 */
        .custom-table .text-right { text-align: right; padding-right: 15px; }
        .custom-table .th-right { text-align: right; padding-right: 15px; }

        .logo-img { max-height: 40px; font-weight: 900; font-size: 2rem; color: #005087; }
        .spinner { border: 2px solid rgba(255, 255, 255, 0.3); border-radius: 50%; border-top: 2px solid #fff; width: 14px; height: 14px; animation: spin 1s linear infinite; display: inline-block; margin-right: 5px; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        @media print {
            @page { margin: 0; size: A4 portrait; }
            .print-hidden { display: none !important; }
            .packing-list-page { box-shadow: none !important; border: none !important; height: auto !important; background-color: white !important; }
        }
    </style>
</head>
<body>
    <div class="control-panel print-hidden">
        <div class="flex justify-between items-center mb-4">
            <h1 class="text-2xl font-bold text-gray-800">Batch Packing / 批次裝箱</h1>
            <a href="reprint_packing.php" class="text-indigo-600 underline hover:text-indigo-800">&larr; Print Packing List (Label)</a>
        </div>

        <?php if ($error): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-4 animate-pulse">
                <strong class="text-xl">ERROR / 警報:</strong><br><?= $error ?>
            </div>
        <?php endif; ?>

        <?php if ($msg): ?>
            <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-4">
                <?= $msg ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="batch_packing.php" class="mb-6">
            <?php if ($current_pl_id): ?>
                <input type="hidden" name="packing_list_id" value="<?= $current_pl_id ?>">
                <input type="hidden" id="current_pl_no" value="<?= htmlspecialchars($current_pl_info['packing_list_no'] ?? '') ?>">
            <?php endif; ?>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-gray-700 text-sm font-bold mb-2">Recorder Name / 記錄人員</label>
                    <input type="text" name="recorder_name" value="<?= htmlspecialchars($recorder_name) ?>" 
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                           placeholder="Enter your name" required>
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-bold mb-2">Scan Steel ID Barcode</label>
                    <div class="flex gap-2">
                        <input type="text" name="steel_id" id="steel_id_input" 
                               class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline" 
                               placeholder="Scan here..." autofocus autocomplete="off">
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Add</button>
                    </div>
                </div>
            </div>
        </form>

        <div class="border-t pt-4">
            <div class="mb-4 flex items-center">
                <input type="checkbox" id="check_confirm" class="w-5 h-5 text-blue-600 border-gray-300 rounded focus:ring-blue-500 cursor-pointer">
                <label for="check_confirm" class="ml-2 block text-sm font-bold text-gray-900 cursor-pointer select-none">確認檢查項目OK / Confirm Checking Items OK</label>
            </div>
            <div class="flex justify-between gap-3">
                <button type="button" id="btn_print_html" onclick="window.print()" disabled
                        class="bg-gray-400 text-white font-bold py-2 px-4 rounded cursor-not-allowed transition-colors">Print Packing List (A4)</button>
                <button type="button" id="btn_finish" onclick="finishAndPrint()" disabled
                        class="bg-gray-400 text-white font-bold py-2 px-4 rounded flex items-center cursor-not-allowed transition-colors">
                    <span id="finish_spinner" class="spinner hidden"></span>Finish & New Box (Print Label)
                </button>
            </div>
        </div>
    </div>

    <?php if ($current_pl_info): ?>
        <div class="packing-list-page shadow-lg text-black">
            <?php
                $is_gen4 = (isset($current_pl_info['project_type']) && $current_pl_info['project_type'] === 'Gen4');
                $txt_title   = $is_gen4 ? '裝箱單' : 'Packing list';
                $txt_pl_no   = $is_gen4 ? '裝箱單號' : 'Packing List No';
                $txt_id      = $is_gen4 ? '浪板(ID)' : 'Roof Panel ID';
                $txt_barcode = $is_gen4 ? '條碼(Barcode)' : 'Barcode';
                $txt_length  = $is_gen4 ? '長度' : 'Length';
                $txt_color   = $is_gen4 ? '烤漆顏色' : 'Color';
                $txt_power   = $is_gen4 ? '額定功率' : 'Nominal Power';
                $unit        = $is_gen4 ? 'mm' : 'ft';

                // 動態對齊 Class
                $align_class = $is_gen4 ? 'text-right' : '';
                $th_align_class = $is_gen4 ? 'th-right' : '';
            ?>
            <div class="mb-4">
                <?php if(file_exists('Picture1.png')): ?><img src="Picture1.png" alt="AUO" style="height: 45px;">
                <?php else: ?><div class="logo-img">AUO</div><?php endif; ?>
            </div>
            <div class="text-center mb-8"><h1 class="text-2xl font-bold"><?php echo $txt_title; ?></h1></div>
            <div class="flex justify-between items-end mb-4">
                <div class="text-base leading-relaxed">
                    <div>Product: <?php echo htmlspecialchars($current_pl_info['product_name'] ?? ''); ?></div>
                    <div>Part No.: <?php echo htmlspecialchars($current_pl_info['part_no'] ?? ''); ?></div>
                    <div>Quantity: <?php echo number_format(count($current_items)); ?></div>
                </div>
            </div>
            <div class="flex justify-between items-end mb-4">
                <div class="flex items-start">
                    <span class="mr-4 mt-2"><?php echo $txt_pl_no; ?>:</span>
                    <div class="flex flex-col items-center">
                        <svg class="barcode-pl-render" data-value="<?php echo htmlspecialchars($current_pl_info['packing_list_no']); ?>"></svg>
                        <div class="font-bold text-lg mt-1 tracking-wide"><?php echo htmlspecialchars($current_pl_info['packing_list_no']); ?></div>
                    </div>
                </div>
            </div>
            <table class="custom-table">
                <thead>
                    <tr>
                        <th style="width: 28%;"><?php echo $txt_id; ?></th>
                        <th style="width: 30%;"><?php echo $txt_barcode; ?></th>
                        <th style="width: 14%;" class="<?php echo $th_align_class; ?>"><?php echo $txt_length; ?><br>(<?php echo $unit; ?>)</th>
                        <th style="width: 10%;" class="<?php echo $th_align_class; ?>"><?php echo $txt_color; ?></th>
                        <th style="width: 18%;" class="<?php echo $th_align_class; ?>"><?php echo $txt_power; ?><br>(W)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($current_items as $item): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['steel_id_no']); ?></td>
                            <td><svg class="barcode-render" data-value="<?php echo htmlspecialchars($item['steel_id_no']); ?>"></svg></td>
                            <td class="<?php echo $align_class; ?>"><?php echo htmlspecialchars($current_pl_info['length'] ?? ''); ?></td>
                            <td class="<?php echo $align_class; ?>"><?php echo htmlspecialchars($current_pl_info['color'] ?? ''); ?></td>
                            <td class="<?php echo $align_class; ?>"><?php echo htmlspecialchars($current_pl_info['nominal_power'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <script>
        const input = document.getElementById('steel_id_input');
        if(input) {
            input.focus();
            document.body.addEventListener('click', (e) => {
                if (!['BUTTON','A','INPUT','LABEL'].includes(e.target.tagName)) input.focus();
            });
        }

        const chkConfirm = document.getElementById('check_confirm');
        const btnPrintHtml = document.getElementById('btn_print_html');
        const btnFinish = document.getElementById('btn_finish'); // 新增選取 Finish 按鈕

        if(chkConfirm && btnPrintHtml && btnFinish) {
            chkConfirm.addEventListener('change', function() {
                const isChecked = this.checked;
                
                // 同步停用/啟用狀態
                btnPrintHtml.disabled = !isChecked;
                btnFinish.disabled = !isChecked;

                if (isChecked) {
                    // 打勾時：恢復各自原本的顏色與指針樣式
                    btnPrintHtml.classList.remove('bg-gray-400', 'cursor-not-allowed');
                    btnPrintHtml.classList.add('bg-gray-500', 'hover:bg-gray-600', 'cursor-pointer');
                    
                    btnFinish.classList.remove('bg-gray-400', 'cursor-not-allowed');
                    btnFinish.classList.add('bg-green-600', 'hover:bg-green-700', 'cursor-pointer');
                } else {
                    // 取消打勾時：全部變成灰色且不可點擊
                    btnPrintHtml.classList.remove('bg-gray-500', 'hover:bg-gray-600', 'cursor-pointer');
                    btnPrintHtml.classList.add('bg-gray-400', 'cursor-not-allowed');
                    
                    btnFinish.classList.remove('bg-green-600', 'hover:bg-green-700', 'cursor-pointer');
                    btnFinish.classList.add('bg-gray-400', 'cursor-not-allowed');
                }
            });
        }

        async function finishAndPrint() {
            const plNo = document.getElementById('current_pl_no')?.value;
            const btn = document.getElementById('btn_finish');
            const spinner = document.getElementById('finish_spinner');
            if (!plNo) {
                if(confirm('No active packing list. Start new box?')) window.location.href = 'batch_packing.php?action=finish';
                return;
            }
            if (!confirm(`Confirm to finish box ${plNo} and print label?`)) return;

            btn.disabled = true;
            btn.classList.add('opacity-75');
            spinner.classList.remove('hidden');

            try {
                const verifyRes = await fetch('packing_reprint_api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ packing_list_no: plNo })
                });
                const resData = await verifyRes.json();
                if (!resData.success) throw new Error(resData.message);

                const data = resData.data;
                const zplContent = `^XA^BY1,2,70^FO10,40^BCN,100,N,N,N^FD${data.pl_no}^FS^FO10,150^FB410,1,0,C^A0N,35,35^FD${data.pl_no}^FS^XZ`;
                
                await fetch("send_zpl_to_printer.php", { method: "POST", body: zplContent, headers: { "Content-Type": "text/plain" } });
                window.location.href = 'batch_packing.php?action=finish';
            } catch (error) {
                alert(`Error: ${error.message}`);
                btn.disabled = false;
                spinner.classList.add('hidden');
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('.barcode-render').forEach(el => {
                JsBarcode(el, el.dataset.value, { format: "CODE128", displayValue: false, width: 1.5, height: 25, margin: 0 });
            });
            document.querySelectorAll('.barcode-pl-render').forEach(el => {
                JsBarcode(el, el.dataset.value, { format: "CODE128", displayValue: false, width: 1.8, height: 45, margin: 0 });
            });
        });
    </script>
</body>
</html>