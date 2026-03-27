<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// QNAP 正確路徑（不能用反斜線）
$sourceDir = '/share/Public';
$backupDir = '/share/File Backup';

// MariaDB 資料庫設定
$dsn = 'mysql:host=192.168.0.150;dbname=ido;charset=utf8';
$username = 'pv_power';
$password = 'pv$power';

    

try {
    $pdo = new PDO($dsn, $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $today = date('Y-m-d');
    $destinationDir = $backupDir . '/' . $today;

    // 建立目標資料夾
    if (!is_dir($destinationDir)) {
        mkdir($destinationDir, 0777, true);
    }

    $files = scandir($sourceDir);

    foreach ($files as $file) {
        if ($file == '.' || $file == '..') continue;

        // 忽略 QNAP 系統資料夾
        if ($file == '@Recycle' || $file == '@Recently-Snapshot') continue;

        $sourceFile = $sourceDir . '/' . $file;
        $destinationFile = $destinationDir . '/' . $file;

        if (!is_file($sourceFile)) continue;

        // 查詢搬移次數
        $stmt = $pdo->prepare("
            SELECT move_count FROM file_move_log 
            WHERE filename = :filename 
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([':filename' => $file]);
        $lastMove = $stmt->fetch(PDO::FETCH_ASSOC);

        $moveCount = $lastMove ? $lastMove['move_count'] + 1 : 1;

        // 使用 copy + unlink 搬檔（避免跨磁區 rename 失敗）
        if (copy($sourceFile, $destinationFile)) {
            unlink($sourceFile);

            // DB 寫入紀錄
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("
                INSERT INTO file_move_log (filename, move_count, move_date, source_path, destination_path)
                VALUES (:filename, :move_count, :move_date, :source_path, :destination_path)
            ");
            $stmt->execute([
                ':filename' => $file,
                ':move_count' => $moveCount,
                ':move_date' => $now,
                ':source_path' => $sourceFile,
                ':destination_path' => $destinationFile
            ]);

            echo "✔ 已搬移：$file<br>";
        } else {
            echo "✘ 搬移失敗：$file<br>";
        }
    }

} catch (Exception $e) {
    echo "錯誤： " . $e->getMessage();
}
