<?php
// db.php - 使用 MySQLi 連線

    $servername = '192.168.1.150';
    $dbname = 'ido';
    $username = 'pv_power';
    $password = 'pv$power';
// Create connection
    $conn = new mysqli($servername, $username, $password, $dbname);

    // Check connection
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    // ** 【關鍵修復】設定連線的字符集為 UTF-8 **
    // utf8mb4 支援所有 Unicode 字符，包括常用中文和 Emoji，是 MySQLi 的推薦設置。
    if (!$conn->set_charset('utf8mb4')) {
        error_log("Error loading character set utf8mb4: " . $conn->error);
    }
    
    //echo $dbname;
