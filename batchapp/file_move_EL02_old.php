<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

$sourceDir = '/share/Temp_EL02';
$backupDir = '/share/EL02';

// MariaDB 資料庫設定
$dsn = 'mysql:host=192.168.1.150;dbname=ido;charset=utf8';
$username = 'pv_power';
$password = 'pv$power';

try {
    $pdo = new PDO($dsn, $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $today = date('Y-m-d');
    $destinationRoot = $backupDir . '/' . $today;
    //$destinationRoot = $backupDir;

    if (!is_dir($destinationRoot)) {
        mkdir($destinationRoot, 0777, true);
    }

    function moveFilesRecursively($source, $destination, $pdo) {
        $files = scandir($source);

        foreach ($files as $file) {
            if ($file == '.' || $file == '..') continue;
            if ($file == '@Recycle' || $file == '@Recently-Snapshot') continue;

            $sourcePath = $source . '/' . $file;
            $destPath = $destination . '/' . $file;

            if (is_dir($sourcePath)) {
                if (!is_dir($destPath)) {
                    mkdir($destPath, 0777, true);
                }

                // 遞迴搬移子資料夾
                moveFilesRecursively($sourcePath, $destPath, $pdo);

                // 搬完子資料夾後刪除空資料夾
                $isEmpty = (count(scandir($sourcePath)) == 2); // 只有 . 和 ..
                if ($isEmpty) {
                    rmdir($sourcePath);
                    echo "🗑 已刪除空資料夾：$sourcePath<br>";
                }

            } elseif (is_file($sourcePath)) {
                $stmt = $pdo->prepare("
                    SELECT move_count FROM file_move_log 
                    WHERE filename = :filename 
                    ORDER BY id DESC LIMIT 1
                ");
                $stmt->execute([':filename' => $file]);
                $lastMove = $stmt->fetch(PDO::FETCH_ASSOC);
                $moveCount = $lastMove ? $lastMove['move_count'] + 1 : 1;

                if (copy($sourcePath, $destPath)) {
                    unlink($sourcePath);

                    $now = date('Y-m-d H:i:s');
                    $stmt = $pdo->prepare("
                        INSERT INTO file_move_log (filename, move_count, move_date, source_path, destination_path)
                        VALUES (:filename, :move_count, :move_date, :source_path, :destination_path)
                    ");
                    $stmt->execute([
                        ':filename' => $file,
                        ':move_count' => $moveCount,
                        ':move_date' => $now,
                        ':source_path' => $sourcePath,
                        ':destination_path' => $destPath
                    ]);

                    echo "✅ 已搬移：$sourcePath 到 $destPath<br>";
                } else {
                    echo "❌ 搬移失敗：$sourcePath<br>";
                }
            }
        }
    }

    moveFilesRecursively($sourceDir, $destinationRoot, $pdo);

} catch (Exception $e) {
    echo "錯誤： " . $e->getMessage();
}
