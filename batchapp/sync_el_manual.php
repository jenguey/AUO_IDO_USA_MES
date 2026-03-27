<?php
// 文件路徑: sync_el_manual.php
// 功能: 將 el_manual_log (手動補登表) 同步回主表 el_report_data
// 邏輯: 
// 1. 來源: el_manual_log 中 sync_time 為 NULL (未同步) 的資料
// 2. 目的: 更新 el_report_data 的 sn_9g 欄位 (強制覆蓋)
// 3. 狀態: 同步完成後，寫入 sync_time 標記已完成

require_once 'db.php'; 

// 設定為純文字輸出 (方便排程看 Log)
header('Content-Type: text/plain; charset=utf-8');

// 記錄開始時間
$start_time = microtime(true);
echo "[" . date('Y-m-d H:i:s') . "] 🚀 開始執行手動資料同步...\n";

// SQL 更新邏輯說明：
// 使用 INNER JOIN 直接關聯兩張表
// t1 = 主表 (el_report_data)
// t2 = 補登表 (el_manual_log)
// 動作：
//    1. 將 t1.sn_9g 更新為 t2.sn_9g (強制覆蓋)
//    2. 將 t2.sync_time 更新為 NOW() (標記這筆資料已處理)
// 條件：
//    1. t1.sn_9b = t2.sn_9b (SN號碼匹配)
//    2. t1.EL_Type = 'EL02' (只針對 EL02 類型)
//    3. t2.sync_time IS NULL (只處理還沒同步過的資料)

$sql = "
    UPDATE el_report_data AS t1
    INNER JOIN el_manual_log AS t2 ON t1.sn_9b = t2.sn_9b
    SET 
        t1.sn_9g = t2.sn_9g,
        t2.sync_time = NOW()
    WHERE 
        t1.EL_Type = 'EL02' 
        AND t2.sync_time IS NULL
";

// 執行 SQL
if ($conn->query($sql) === TRUE) {
    // 取得影響的列數
    // 注意：因為同時更新了兩張表，affected_rows 可能是 (更新主表數 + 更新Log表數)
    // 通常若是 1 對 1 匹配，這個數字會是 更新筆數 * 2
    $affected_rows = $conn->affected_rows;
    
    // 計算執行時間
    $execution_time = round(microtime(true) - $start_time, 4);

    echo "[" . date('Y-m-d H:i:s') . "] ✅ 同步完成。\n";
    echo "----------------------------------------\n";
    echo "📊 執行結果統計：\n";
    
    if ($affected_rows > 0) {
        // 粗估實際更新的案件數 (僅供參考，視資料庫驅動而定)
        $estimated_cases = $affected_rows / 2; 
        echo "   - 資料庫變動行數: $affected_rows 行\n";
        echo "   - 估計同步案件數: 約 $estimated_cases 筆\n";
    } else {
        echo "   - 目前沒有新的補登資料需要同步 (Sync_time 都是有值的)\n";
    }
    
    echo "⏱️ 執行耗時: $execution_time 秒\n";
    echo "----------------------------------------\n";

} else {
    echo "[" . date('Y-m-d H:i:s') . "] ❌ SQL Error: " . $conn->error . "\n";
}

$conn->close();
?>