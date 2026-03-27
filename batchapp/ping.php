<?php
// --- 1. 設定與引入 ---
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 引入資料庫連線 (依照你的路徑習慣)
include '../batchapp/db.php';

// 檢查資料庫連線物件
if (!isset($conn) || $conn->connect_error) {
    die("<h3 style='color:red'>資料庫連線失敗</h3>");
}

// --- 2. 設定目標 IP 與對應的 Port ---
// 這裡改用陣列結構，可以分別設定每台機器的 Port
$devices = [
    // Windows 電腦 (通常偵測 445 或 139)
    ['ip' => '192.168.1.122', 'port' => 445,  'name' => 'PC-122'],
    ['ip' => '192.168.1.125', 'port' => 445,  'name' => 'PC-125'],
    ['ip' => '192.168.1.155', 'port' => 445,  'name' => 'PC-155'],
    
    // PLC 控制器 (依照你指定的需求 Port 5000)
    ['ip' => '192.168.1.110', 'port' => 5000, 'name' => 'PLC-110']
];

echo "<h2>設備連線監控 (PC & PLC)</h2>";
echo "<p>檢測時間: " . date("Y-m-d H:i:s") . "</p><hr>";

foreach ($devices as $device) {
    $ip   = $device['ip'];
    $port = $device['port'];
    $name = $device['name'];

    // 執行連線檢查 (帶入 IP 和 Port)
    $isOnline = checkConnection($ip, $port);

    if ($isOnline) {
        // 成功顯示綠色
        echo "<div style='color: green; margin-bottom: 5px;'>";
        echo "✅ [OK] <strong>$name</strong> ($ip:$port) 連線正常。</div>";
    } else {
        // 失敗顯示紅色
        echo "<div style='color: red; margin-bottom: 5px;'>";
        echo "❌ [FAIL] <strong>$name</strong> ($ip:$port) 無法連線！正在寫入資料庫...</div>";
        
        // --- 3. 寫入資料庫 ---
        $sql = "INSERT INTO ping_logs (target_ip, log_time) VALUES (?, NOW())";
        
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $ip);
            
            if ($stmt->execute()) {
                echo "<span style='color: gray; font-size: 0.9em;'> &nbsp;&nbsp; └─ 已寫入紀錄。</span><br>";
            } else {
                echo "<span style='color: red;'> &nbsp;&nbsp; └─ 寫入失敗: " . $stmt->error . "</span><br>";
            }
            $stmt->close();
        } else {
            echo "SQL Error: " . $conn->error;
        }
    }
}

$conn->close();

// --- 函式：連線檢查 (支援指定 Port) ---
function checkConnection($ip, $port) {
    $timeout = 1; // 超時設定 1 秒

    // fsockopen 可以針對特定 Port 進行 TCP 連線測試
    // 這對 PLC (Port 5000) 特別有效
    $fp = @fsockopen($ip, $port, $errno, $errstr, $timeout);

    if ($fp) {
        fclose($fp);
        return true; // 連線成功
    } else {
        return false; // 連線失敗
    }
}
?>