<?php
// el_manual_input_ce.php
// 功能: 人員手動補登 SN_9G 與 SN_9B (專為 Windows CE 5.0 盤點機設計)
// 調整: 新增 Enter 鍵攔截機制，避免盤點機連續掃描時提早送出表單

ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

// 導入資料庫連線
$db_path = 'db.php';
if (file_exists($db_path)) {
    include $db_path;
} else {
    $conn = null;
    die("資料庫連線檔遺失");
}

$message = "";
$msg_type = ""; 

// 處理表單提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $operator = isset($_POST['operator']) ? trim($_POST['operator']) : '';
    $sn_9b = isset($_POST['sn_9b']) ? trim($_POST['sn_9b']) : '';
    $sn_9g = isset($_POST['sn_9g']) ? trim($_POST['sn_9g']) : '';

    if (!empty($operator)) {
        $_SESSION['el_operator_name'] = $operator;
    }

    if (empty($operator) || empty($sn_9b) || empty($sn_9g)) {
        $message = "錯誤: 所有欄位皆為必填 (請確認是否漏掃)";
        $msg_type = "error";
    } else {
        if ($stmt = $conn->prepare("INSERT INTO el_manual_log (operator, sn_9b, sn_9g) VALUES (?, ?, ?)")) {
            $stmt->bind_param("sss", $operator, $sn_9b, $sn_9g);
            
            if ($stmt->execute()) {
                $message = "建立成功 (SN_9B: $sn_9b)";
                $msg_type = "success";
            } else {
                $message = "建立失敗: " . $stmt->error;
                $msg_type = "error";
            }
            $stmt->close();
        } else {
            $message = "DB 錯誤: " . $conn->error;
            $msg_type = "error";
        }
    }
}

$saved_operator = isset($_SESSION['el_operator_name']) ? $_SESSION['el_operator_name'] : '';

$today = date('Y-m-d');
$logs = [];
$sql_log = "SELECT * FROM el_manual_log WHERE DATE(scan_time) = '$today' ORDER BY id DESC LIMIT 10";
$result = $conn->query($sql_log);
if ($result) {
    while($row = $result->fetch_assoc()) {
        $logs[] = $row;
    }
}
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN" "http://www.w3.org/TR/html4/loose.dtd">
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>CE EL Manual Input</title>
    <style type="text/css">
        body { font-family: Arial, sans-serif; background-color: #f0f0f0; margin: 0; padding: 5px; font-size: 16px; color: #000; }
        .container { background-color: #fff; padding: 8px; border: 1px solid #ccc; }
        h2 { margin-top: 5px; margin-bottom: 15px; font-size: 22px; color: #333; }
        h3 { font-size: 18px; color: #333; margin-bottom: 10px; border-bottom: 2px solid #ccc; padding-bottom: 5px; }
        .alert-error { background-color: #ffebee; color: #c62828; border: 2px solid #c62828; padding: 10px; margin-bottom: 15px; font-weight: bold; font-size: 18px; }
        .alert-success { background-color: #e8f5e9; color: #2e7d32; border: 2px solid #2e7d32; padding: 10px; margin-bottom: 15px; font-weight: bold; font-size: 16px; }
        .form-group { margin-bottom: 12px; }
        label { font-weight: bold; display: block; margin-bottom: 4px; color: #333; }
        input[type="text"] { width: 95%; padding: 8px; font-size: 20px; border: 1px solid #666; }
        .btn { padding: 12px; font-size: 18px; font-weight: bold; width: 100%; margin-top: 10px; cursor: pointer; border: 1px solid #333; background-color: #1976d2; color: #fff; }
        hr { border: 0; border-top: 2px solid #ccc; margin: 20px 0; }
        .log-list { list-style-type: none; padding: 0; margin: 0; }
        .log-item { border: 1px solid #ddd; padding: 8px; margin-bottom: 8px; background-color: #fafafa; }
        .log-item-title { font-weight: bold; font-size: 18px; color: #1976d2; }
        .log-item-sub { font-size: 16px; color: #555; margin-top: 4px; }
        .log-item-info { font-size: 14px; color: #888; text-align: right; margin-top: 4px; }
        .back-link { display: block; text-align: center; margin-top: 20px; font-size: 18px; color: #1976d2; text-decoration: none; font-weight: bold; }
    </style>
    <script type="text/javascript">
        function initFocus() {
            var opInput = document.getElementById('operator');
            var sn9bInput = document.getElementById('sn_9b');
            
            if (opInput && opInput.value !== '') {
                if (sn9bInput) sn9bInput.focus();
            } else {
                if (opInput) opInput.focus();
            }
        }

        // 關鍵新增：攔截 Enter 鍵，改為跳轉焦點
        function jumpToNext(e, nextFieldId) {
            // 取得按鍵代碼 (相容舊版 IE)
            var keycode = window.event ? window.event.keyCode : e.which;
            
            if (keycode == 13) { // 13 代表 Enter 鍵
                var nextField = document.getElementById(nextFieldId);
                if (nextField) {
                    nextField.focus(); // 游標跳到下一個框
                }
                return false; // 回傳 false 阻止表單提早送出
            }
            return true;
        }
    </script>
</head>
<body onload="initFocus()">
    <div class="container">
        <h2>缺漏資料補登 (CE版)</h2>
        
        <?php if ($message): ?>
            <div class="<?= $msg_type == 'success' ? 'alert-success' : 'alert-error' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="el_manual_input_ce.php">
            <div class="form-group">
                <label>操作人員 (Operator): *</label>
                <input type="text" name="operator" id="operator" value="<?= htmlspecialchars($saved_operator) ?>" onkeypress="return jumpToNext(event, 'sn_9b');">
            </div>

            <div class="form-group">
                <label>SN_9B (Glass ID): *</label>
                <input type="text" name="sn_9b" id="sn_9b" autocomplete="off" onkeypress="return jumpToNext(event, 'sn_9g');">
            </div>

            <div class="form-group">
                <label>SN_9G (Data): *</label>
                <input type="text" name="sn_9g" id="sn_9g" autocomplete="off">
            </div>

            <input type="submit" value="儲存資料 (Save)" class="btn">
        </form>

        <hr>

        <h3>今日最新補登 (Top 10)</h3>
        
        <?php if (empty($logs)): ?>
            <p style="color: #666; text-align: center;">尚無今日資料</p>
        <?php else: ?>
            <ul class="log-list">
                <?php foreach ($logs as $log): ?>
                    <li class="log-item">
                        <div class="log-item-title">9B: <?= htmlspecialchars($log['sn_9b']) ?></div>
                        <div class="log-item-sub">↳ 9G: <?= htmlspecialchars($log['sn_9g']) ?></div>
                        <div class="log-item-info">
                            <?= htmlspecialchars($log['operator']) ?> | <?= date('H:i:s', strtotime($log['scan_time'])) ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <a href="../index.php" class="back-link">← 返回首頁</a>
    </div>
</body>
</html>