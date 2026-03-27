<?php
// 文件路徑: USA/batchapp/import_el_csv.php
// 功能: 自動讀取 CSV 並匯入資料庫 (支援遠端掛載路徑)

// 1. 引入資料庫連線
require_once 'db.php'; 

set_time_limit(300);

// --- 設定區 ---
$today_str = date('Ymd');
$filename = "SS_EL Report_{$today_str}.csv";

//SS_EL Report_20240702.csv test
//$filename = "SS_EL Report_20240702.csv";

$el_type_value = 'GEN4_EL02'; // 設定固定的 EL_Type 值

// 定義要搜尋的目錄清單 (您可以把掛載的路徑加在這裡)
// 注意：Linux 路徑區分大小寫，且建議掛載路徑盡量使用英文，若有中文需確認編碼為 UTF-8
$search_dirs = [
    "/share/File_Temp/",                           // 原本的本機暫存路徑
    "/share/Remote_AUO/AUO報表/",                 // 範例：您掛載後的遠端路徑 (請依實際掛載點修改)
    "/share/CIFS/192.168.1.125/txt/AUO報表/",      // 範例：QNAP 自動掛載的常見路徑格式
    "/share/TXT/AUO報表/",
    "/TXT/AUO報表/",

    "/share/GEN4_EL02_TXT_LOCAL/AUO報表/",
];
// -------------

// 2. 搜尋檔案
$target_file_path = "";
foreach ($search_dirs as $dir) {
    // 確保目錄路徑結尾有 /
    $dir = rtrim($dir, '/') . '/';
    $full_path = $dir . $filename;
    
    // 檢查檔案是否存在
    if (file_exists($full_path)) {
        $target_file_path = $full_path;
        break; // 找到了就停止搜尋
    }
    
    // 嘗試處理中文路徑編碼問題 (Big5 轉 UTF-8 嘗試)
    // 如果您的 NAS 是 UTF-8 但 Windows 分享出來是 Big5，可能需要轉碼才能找到
    $full_path_big5 = mb_convert_encoding($full_path, "BIG-5", "UTF-8");
    if (file_exists($full_path_big5)) {
        $target_file_path = $full_path_big5;
        break;
    }
}

// 3. 檢查結果
if (empty($target_file_path)) {
    echo "[" . date('Y-m-d H:i:s') . "] ❌ File not found: $filename in any search directories.\n";
    // 可以列出搜尋過的路徑方便除錯
    // print_r($search_dirs);
    exit;
}

echo "[" . date('Y-m-d H:i:s') . "] 📂 Found file: $target_file_path. Processing...\n";

// 4. 開啟 CSV 檔案
if (($handle = fopen($target_file_path, "r")) !== FALSE) {
    
    // 略過第一行 (標題列)
    fgetcsv($handle, 10000, ",");
    
    // 準備 SQL (INSERT IGNORE 忽略重複)
    $sql = "INSERT IGNORE INTO el_report_data 
            (create_time, model_no, part_no, metal_sheet_id, sn_9g, sn_9b, el_result, defect_code, defect_position, vi_result, vi_defect_code, rework_flag, rework_sn_9b, EL_Type) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
    $stmt = $conn->prepare($sql);
    
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }

    $count = 0;
    $total_rows = 0;

    // 5. 逐行讀取與匯入
    while (($data = fgetcsv($handle, 10000, ",")) !== FALSE) {
        $total_rows++;
        
        // CSV 欄位解析 (確保索引存在，防止錯誤)
        $raw_time       = isset($data[0]) ? trim($data[0]) : null;
        $model_no       = isset($data[1]) ? trim($data[1]) : '';
        $part_no        = isset($data[2]) ? trim($data[2]) : '';
        $metal_sheet_id = isset($data[3]) ? trim($data[3]) : '';
        $sn_9g          = isset($data[4]) ? trim($data[4]) : '';
        $sn_9b          = isset($data[5]) ? trim($data[5]) : '';
        $el_result      = isset($data[6]) ? trim($data[6]) : '';
        $defect_code    = isset($data[7]) ? trim($data[7]) : '';
        $defect_pos     = isset($data[8]) ? trim($data[8]) : '';
        $vi_result      = isset($data[9]) ? trim($data[9]) : '';
        $vi_defect      = isset($data[10]) ? trim($data[10]) : '';
        $rework_flag    = isset($data[11]) ? trim($data[11]) : '';
        $rework_sn      = isset($data[12]) ? trim($data[12]) : '';

        // 日期轉換
        $create_time = null;
        if (!empty($raw_time)) {
            $create_time = date('Y-m-d H:i:s', strtotime($raw_time));
        }

        // 綁定參數
        $stmt->bind_param("ssssssssssssss",
            $create_time, $model_no, $part_no, $metal_sheet_id, $sn_9g, $sn_9b, 
            $el_result, $defect_code, $defect_pos, $vi_result, $vi_defect, $rework_flag, $rework_sn, $el_type_value
        );
        
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            $count++;
        }
    }
    
    fclose($handle);
    $stmt->close();
    
    echo "[" . date('Y-m-d H:i:s') . "] ✅ Done. Inserted $count new records ($el_type_value) from remote/local source.\n";
    
} else {
    echo "[" . date('Y-m-d H:i:s') . "] ❌ Cannot open file: $target_file_path\n";
}

$conn->close();
?>