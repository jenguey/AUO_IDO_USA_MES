<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

$sourceDir = '/share/GEN4_EL02_PIC_LOCAL';
$backupDir = '/share/GEN4_EL02';

// MariaDB 資料庫設定
$dsn = 'mysql:host=192.168.1.150;dbname=ido;charset=utf8';
$username = 'pv_power';
$password = 'pv$power';

try {
    $pdo = new PDO($dsn, $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $destinationRoot = $backupDir;

    if (!is_dir($destinationRoot)) {
        mkdir($destinationRoot, 0777, true);
    }

    function copyFilesRecursively($source, $destination, $pdo) {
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

                // 遞迴進入子資料夾 (原來的空資料夾刪除邏輯已移除)
                copyFilesRecursively($sourcePath, $destPath, $pdo);

            } elseif (is_file($sourcePath)) {
                
                // 【重要修改】檢查目的端是否已經有檔案
                // 如果檔案已經存在，就跳過，避免重複複製和重複寫入資料庫
                if (file_exists($destPath)) {
                    // 這裡可以選擇是否要 echo 訊息，例如：
                    // echo "跳過已存在檔案：$file<br>";
                    continue; 
                }

                $stmt = $pdo->prepare("
                    SELECT move_count FROM file_move_log 
                    WHERE filename = :filename 
                    ORDER BY id DESC LIMIT 1
                ");
                $stmt->execute([':filename' => $file]);
                $lastMove = $stmt->fetch(PDO::FETCH_ASSOC);
                $moveCount = $lastMove ? $lastMove['move_count'] + 1 : 1;

                // 執行複製 (原本後面接的 unlink 已移除)
                if (copy($sourcePath, $destPath)) {
                    
                    // 【已移除】 unlink($sourcePath);  <-- 這行刪除檔案的動作被拿掉了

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

                    echo "✅ 已複製（保留原檔）：$sourcePath 到 $destPath<br>";
                } else {
                    echo "❌ 複製失敗：$sourcePath<br>";
                }
            }
        }
    }

    copyFilesRecursively($sourceDir, $destinationRoot, $pdo);

} catch (Exception $e) {
    echo "錯誤： " . $e->getMessage();
}
?>