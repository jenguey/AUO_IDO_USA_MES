<?php
// 文件路徑: wo/print_handler.php
include '../batchapp/db.php';

// 1. 驗證輸入
if (!isset($_POST['work_order_ids']) || empty($_POST['work_order_ids'])) {
    die("No work orders selected. <a href='steel_id_print.php'>Go Back</a>");
}

$selected_ids = array_map('intval', $_POST['work_order_ids']);
$print_qtys = $_POST['print_qty'] ?? []; // 取得數量陣列

// 用來收集本次新產生的 ID，用於最後只查詢這些 ID 進行列印
$newly_generated_ids = []; 

try {
    $conn->begin_transaction();

    // 準備日期前綴 (例如 Z1P251208US)
    $date_part = date('ymd'); 
    $prefix_pattern = "Z1P{$date_part}US"; 
    
    // 找出目前當天最大的流水號 (鎖定讀取)
    $sql_check = "SELECT steel_id_no FROM steel_ids WHERE steel_id_no LIKE ? ORDER BY steel_id_no DESC LIMIT 1 FOR UPDATE";
    $stmt_check = $conn->prepare($sql_check);
    $like_param = $prefix_pattern . '%';
    $stmt_check->bind_param('s', $like_param);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    $current_max_seq = 0;
    if ($row = $result_check->fetch_assoc()) {
        $suffix = substr($row['steel_id_no'], -4);
        if (is_numeric($suffix)) {
            $current_max_seq = (int)$suffix;
        }
    }
    $stmt_check->close();

    // 準備插入指令
    $stmt_insert = $conn->prepare("INSERT INTO steel_ids (work_order_id, steel_id_no) VALUES (?, ?)");

    // 針對每一個被勾選的工單進行處理
    foreach ($selected_ids as $wo_id) {
        // 取得使用者輸入的數量，若無輸入或小於1則跳過
        $qty_to_print = isset($print_qtys[$wo_id]) ? (int)$print_qtys[$wo_id] : 0;
        
        if ($qty_to_print > 0) {
            for ($i = 0; $i < $qty_to_print; $i++) {
                $current_max_seq++; // 全域流水號 +1
                $seq_str = str_pad((string)$current_max_seq, 4, '0', STR_PAD_LEFT);
                $new_id = $prefix_pattern . $seq_str;
                
                $stmt_insert->bind_param('is', $wo_id, $new_id);
                if (!$stmt_insert->execute()) {
                    throw new Exception("Error inserting ID: " . $stmt_insert->error);
                }
                
                // 收集這個新 ID
                $newly_generated_ids[] = "'" . $conn->real_escape_string($new_id) . "'";
            }
        }
    }
    $stmt_insert->close();
    $conn->commit();

} catch (Exception $e) {
    $conn->rollback();
    die("System Error (Generation Failed): " . $e->getMessage());
}

// 如果沒有產生任何 ID (例如數量都輸入 0)
if (empty($newly_generated_ids)) {
    die("No new IDs generated. Please check your print quantity. <a href='steel_id_print.php'>Go Back</a>");
}

// 3. 讀取資料並顯示列印頁面 (只讀取 *本次新產生* 的 ID)
$ids_sql_str = implode(',', $newly_generated_ids);

$sql_fetch = "SELECT s.steel_id_no, w.order_no, w.plate_type, p.project_name 
              FROM steel_ids s
              JOIN work_orders w ON s.work_order_id = w.id
              LEFT JOIN projects p ON w.project_id = p.id
              WHERE s.steel_id_no IN ($ids_sql_str)
              ORDER BY w.order_no ASC, s.steel_id_no ASC";

$labels = $conn->query($sql_fetch)->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>Print Labels</title>
    <style>
        /* 螢幕顯示樣式 */
        body { font-family: 'Arial', sans-serif; background: #f0f0f0; margin: 0; padding: 20px; }
        .print-container { max-width: 800px; margin: 0 auto; }
        
        /* 標籤卡片樣式 */
        .label-box {
            background: white;
            border: 2px solid #000;
            padding: 10px;
            margin-bottom: 15px;
            width: 300px; 
            height: 180px; 
            display: inline-block;
            vertical-align: top;
            box-sizing: border-box;
            position: relative;
            margin-right: 10px;
            page-break-inside: avoid;
        }

        .label-header { font-size: 14px; font-weight: bold; border-bottom: 1px solid #ccc; padding-bottom: 5px; margin-bottom: 5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .label-id { font-size: 24px; font-weight: bold; text-align: center; margin: 10px 0; font-family: 'Courier New', monospace; letter-spacing: 1px; }
        .label-meta { font-size: 12px; line-height: 1.5; }

        /* 列印模式設定 */
        @media print {
            body { background: white; padding: 0; }
            .print-container { width: 100%; max-width: none; margin: 0; }
            .no-print { display: none; }
            .label-box { 
                border: 1px solid #000; 
                margin: 0; 
                float: left;
                margin-right: 5px; 
                margin-bottom: 5px;
            }
        }
    </style>
</head>
<body>

    <div class="no-print" style="text-align:center; margin-bottom: 20px;">
        <h2 style="margin-bottom: 10px; color: #333;">Labels Generated: <?= count($labels) ?></h2>
        <button onclick="window.print()" style="padding: 12px 24px; background: #4F46E5; color: white; border: none; border-radius: 5px; cursor: pointer; font-size: 16px; font-weight: bold; box-shadow: 0 2px 4px rgba(0,0,0,0.2);">
            🖨️ Print Labels / 開始列印
        </button>
        <a href="steel_id_print.php" style="margin-left: 20px; color: #666; text-decoration: none;">Cancel / 取消</a>
    </div>

    <div class="print-container">
        <?php foreach ($labels as $label): ?>
            <div class="label-box">
                <div class="label-header" title="<?= htmlspecialchars($label['project_name']) ?>">
                    <?= htmlspecialchars($label['project_name'] ?: 'No Project') ?>
                </div>
                
                <div class="label-id">
                    <?= $label['steel_id_no'] ?>
                </div>
                
                <div class="label-meta">
                    <strong>WO:</strong> <?= $label['order_no'] ?><br>
                    <strong>Type:</strong> <?= $label['plate_type'] ?><br>
                    <strong>Date:</strong> <?= date('Y-m-d') ?>
                </div>
                
                <div style="text-align:center; margin-top:5px;">
                   <img src="https://bwipjs-api.metafloor.com/?bcid=code128&text=<?= $label['steel_id_no'] ?>&scale=2&height=5&incltext=N" style="height:25px; width: auto;" alt="barcode">
                </div>
            </div>
        <?php endforeach; ?>
    </div>

</body>
</html>