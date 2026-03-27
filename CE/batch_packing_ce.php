<?php
// htdocs/wo/batch_packing_ce.php
// 說明：專為 Windows CE 5.0 盤點機設計的極簡版 (相容舊版 IE)
// 保留原本所有防呆與自動化掃描邏輯，移除不支援的 JS/CSS

ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

// 導入資料庫連線
$db_path = '../batchapp/db.php';
if (file_exists($db_path)) {
    include $db_path;
} else {
    $conn = null;
    die("資料庫連線檔遺失");
}

date_default_timezone_set('Asia/Taipei');

// ---------------------------------------------------------
// 邏輯處理 (Logic)
// ---------------------------------------------------------

$msg = isset($_GET['msg']) ? trim($_GET['msg']) : '';
$error = '';

// 處理記錄人員記憶邏輯
if (isset($_POST['recorder_name'])) {
    $_SESSION['recorder_name'] = trim($_POST['recorder_name']);
}
$recorder_name = $_SESSION['recorder_name'] ?? '';

$current_pl_id = isset($_POST['packing_list_id']) ? intval($_POST['packing_list_id']) : null;
$current_pl_info = null;
$current_items = [];

// 功能：產生 Packing List No
function generate_packing_list_no($conn, $project_type)
{
    $year_short = date('y'); 
    $mid_code = ($project_type === 'Gen4') ? 'ID' : 'US';
    $prefix_full = 'BOX' . $year_short . $mid_code;
    
    if (!$conn) return $prefix_full . '00000001'; 

    $stmt = $conn->prepare("SELECT packing_list_no FROM packing_lists WHERE packing_list_no LIKE ? ORDER BY packing_list_no DESC LIMIT 1");
    $search_pattern = $prefix_full . '%';
    $stmt->bind_param("s", $search_pattern);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $last_no = $row['packing_list_no'];
        $sequence = (int)substr($last_no, -8);
        $new_sequence = $sequence + 1;
    } else {
        $new_sequence = 1;
    }
    return $prefix_full . sprintf('%08d', $new_sequence);
}

// 1. 處理：結束裝箱 (Reset)
if (isset($_GET['action']) && $_GET['action'] === 'finish') {
    // 重新導向清空畫面，若有訊息則帶上
    $redirect_url = "batch_packing_ce.php";
    if ($msg) {
        $redirect_url .= "?msg=" . urlencode($msg);
    }
    header("Location: " . $redirect_url);
    exit;
}

// 2. 處理：結單與列印 (取代原本前端 fetch 邏輯)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_type']) && $_POST['action_type'] === 'finish_print') {
    $pl_no = $_POST['packing_list_no'];
    
    // 由於 CE 機器不支援 JS fetch，列印指令必須改由伺服器端 (PHP) 直接發送給印表機
    // 這裡示範呼叫你原本的 API，建議你後續可以把 send_zpl_to_printer 寫成一個 PHP function 直接在伺服器內部執行
    
    /* // 伺服器端發送 ZPL 的參考寫法：
    $zplContent = "^XA^BY1,2,70^FO10,40^BCN,100,N,N,N^FD{$pl_no}^FS^FO10,150^FB410,1,0,C^A0N,35,35^FD{$pl_no}^FS^XZ";
    $ch = curl_init('http://localhost/wo/send_zpl_to_printer.php'); // 改成你伺服器實際的內部 URL
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $zplContent);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: text/plain'));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    curl_close($ch);
    */

    $msg = "單號 {$pl_no} 已結單！(請確認標籤是否印出)";
    header("Location: batch_packing_ce.php?action=finish&msg=" . urlencode($msg));
    exit;
}

// 3. 處理：刷入條碼
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['steel_id']) && $conn) {
    $steel_id_input = trim($_POST['steel_id']);
    
    if (empty($recorder_name)) {
        $error = "請先輸入記錄人員姓名";
    } elseif (!empty($steel_id_input)) {
        // A. 查詢 Steel ID 及其工單資訊
        $sql = "SELECT s.id, s.work_order_id, s.steel_id_no, 
                       w.order_no, w.part_no, w.product_name, w.length, w.color, w.nominal_power,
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
            $error = "錯誤: 找不到條碼 '{$steel_id_input}'";
        } else {
            $steel_data = $res->fetch_assoc();
            
            // B. 檢查是否已打包
            $chk_dup = $conn->prepare("SELECT id FROM packing_list_details WHERE steel_id_no = ?");
            $chk_dup->bind_param("s", $steel_id_input);
            $chk_dup->execute();
            
            if ($chk_dup->get_result()->num_rows > 0) {
                $error = "錯誤: '{$steel_id_input}' 已經包裝過了！";
            } else {
                // C. Part No. 卡控邏輯
                if ($current_pl_id) {
                    $chk_pl = $conn->prepare("SELECT w.part_no FROM packing_lists pl JOIN work_orders w ON pl.work_order_id = w.id WHERE pl.id = ?");
                    $chk_pl->bind_param("i", $current_pl_id);
                    $chk_pl->execute();
                    $pl_data = $chk_pl->get_result()->fetch_assoc();
                    
                    if ($pl_data) {
                        $current_part_no = strtoupper(trim($pl_data['part_no']));
                        $new_part_no = strtoupper(trim($steel_data['part_no']));
                        if ($current_part_no !== $new_part_no) {
                            $error = "嚴重錯誤: 料號不符！目前箱子為 {$current_part_no}，掃入的是 {$new_part_no}。";
                        }
                    }
                }

                // D. EL02 缺片卡控邏輯
                if (empty($error)) {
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

                    if ($el_qty < 4) {
                        $missing = 4 - $el_qty;
                        $error = "品質警報: '{$steel_id_input}' 只有 {$el_qty} 片 (缺 {$missing} 片)，禁止打包！";
                    }
                }

                // E. 執行寫入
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
                        $msg = "成功加入: " . $steel_id_input;
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "系統錯誤: " . $e->getMessage();
                    }
                }
            }
        }
    }
}

// 4. 讀取顯示資料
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

<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN" "http://www.w3.org/TR/html4/loose.dtd">
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>CE Packing</title>
    <style type="text/css">
        body { font-family: Arial, sans-serif; background-color: #f0f0f0; margin: 0; padding: 5px; font-size: 16px; color: #000; }
        .container { background-color: #fff; padding: 8px; border: 1px solid #ccc; }
        .alert-error { background-color: #ffebee; color: #c62828; border: 2px solid #c62828; padding: 10px; margin-bottom: 10px; font-weight: bold; font-size: 18px; }
        .alert-success { background-color: #e8f5e9; color: #2e7d32; border: 2px solid #2e7d32; padding: 10px; margin-bottom: 10px; font-weight: bold; font-size: 16px; }
        .form-group { margin-bottom: 10px; }
        label { font-weight: bold; display: block; margin-bottom: 2px; }
        input[type="text"] { width: 95%; padding: 8px; font-size: 20px; border: 1px solid #666; }
        .btn { padding: 12px; font-size: 18px; font-weight: bold; width: 100%; margin-top: 5px; cursor: pointer; border: 1px solid #333; }
        .btn-primary { background-color: #1976d2; color: #fff; }
        .btn-success { background-color: #388e3c; color: #fff; margin-top: 15px; }
        hr { border: 0; border-top: 2px solid #ccc; margin: 15px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
        th, td { border: 1px solid #999; padding: 6px; text-align: center; }
        th { background-color: #e0e0e0; }
        .info-box { background-color: #e3f2fd; padding: 8px; border: 1px solid #90caf9; margin-bottom: 10px; }
        .info-box p { margin: 2px 0; font-weight: bold; font-size: 18px; }
    </style>
    <script type="text/javascript">
        // 確保網頁載入後，游標自動停在掃描框，並移到最後面
        function setFocus() {
            var input = document.getElementById('steel_id_input');
            if(input) {
                input.focus();
                var val = input.value;
                input.value = '';
                input.value = val;
            }
        }
    </script>
</head>
<body onload="setFocus()">
    <div class="container">
        
        <?php if ($error): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($msg): ?>
            <div class="alert-success"><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>

        <form method="POST" action="batch_packing_ce.php">
            <?php if ($current_pl_id): ?>
                <input type="hidden" name="packing_list_id" value="<?= $current_pl_id ?>">
            <?php endif; ?>
            
            <div class="form-group">
                <label>人員 (Name):</label>
                <input type="text" name="recorder_name" value="<?= htmlspecialchars($recorder_name) ?>">
            </div>
            
            <div class="form-group">
                <label>掃描條碼 (Scan ID):</label>
                <input type="text" name="steel_id" id="steel_id_input">
            </div>
            
            <input type="submit" value="手動加入 (Add)" class="btn btn-primary">
        </form>

        <?php if ($current_pl_info): ?>
            <hr>
            
            <div class="info-box">
                <p>箱號: <?= htmlspecialchars($current_pl_info['packing_list_no']) ?></p>
                <p>數量: <?= count($current_items) ?></p>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>項次</th>
                        <th>條碼</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($current_items as $index => $item): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= htmlspecialchars($item['steel_id_no']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <form method="POST" action="batch_packing_ce.php" onsubmit="return confirm('確定要結單嗎？');">
                <input type="hidden" name="action_type" value="finish_print">
                <input type="hidden" name="packing_list_no" value="<?= htmlspecialchars($current_pl_info['packing_list_no']) ?>">
                <input type="submit" value="結單並印標籤 (Finish)" class="btn btn-success">
            </form>
        <?php endif; ?>
    </div>
</body>
</html>