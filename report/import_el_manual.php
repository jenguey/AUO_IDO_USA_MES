<?php
// import_el_manual.php
// 功能: 手動上傳 CSV 並匯入 EL 報表資料庫
// 位置: 與 summary_dashboard.php 同目錄

include '../batchapp/db.php';

// 檢查資料庫連線
if (!$conn) {
    die("Database Connection Failed: " . mysqli_connect_error());
}

$message = '';
$message_type = ''; // 'success' or 'error'

// 處理表單提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $el_type_value = isset($_POST['el_type']) ? $_POST['el_type'] : '';
    $valid_types = ['EL01', 'EL02', 'GEN4_EL01', 'GEN4_EL02'];

    // 驗證選項
    if (!in_array($el_type_value, $valid_types)) {
        $message = "請選擇有效的 EL 類型。";
        $message_type = 'error';
    } elseif (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
        $file_tmp_path = $_FILES['csv_file']['tmp_name'];
        
        // 開啟上傳的 CSV 檔案
        if (($handle = fopen($file_tmp_path, "r")) !== FALSE) {
            // 略過第一行 (標題列)
            fgetcsv($handle, 10000, ",");
            
            // 準備 SQL (INSERT IGNORE 忽略重複)
            $sql = "INSERT IGNORE INTO el_report_data 
                    (create_time, model_no, part_no, metal_sheet_id, sn_9g, sn_9b, el_result, defect_code, defect_position, vi_result, vi_defect_code, rework_flag, rework_sn_9b, EL_Type) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    
            $stmt = $conn->prepare($sql);
            
            if ($stmt) {
                $count = 0;
                $total_rows = 0;

                // 逐行讀取與匯入
                while (($data = fgetcsv($handle, 10000, ",")) !== FALSE) {
                    $total_rows++;
                    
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
                $stmt->close();
                
                $message = "匯入完成！成功新增 {$count} 筆資料 (共讀取 {$total_rows} 行資料)。";
                $message_type = 'success';
            } else {
                $message = "資料庫準備失敗：" . $conn->error;
                $message_type = 'error';
            }
            fclose($handle);
        } else {
            $message = "無法讀取上傳的檔案。";
            $message_type = 'error';
        }
    } else {
        $message = "檔案上傳失敗或未選擇檔案。";
        $message_type = 'error';
    }
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>手動匯入 EL 報表</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 p-4 md:p-6 font-sans text-gray-800">

    <div class="max-w-4xl mx-auto"> 
        <div class="bg-white p-6 rounded-lg shadow-md mb-6 border-t-4 border-indigo-600">
            <div class="flex items-center mb-6 border-b pb-4">
                <svg class="w-8 h-8 mr-3 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path>
                </svg>
                <h1 class="text-2xl font-bold text-gray-800">
                    手動匯入 EL 報表資料
                </h1>
            </div>

            <?php if ($message): ?>
                <div class="mb-6 p-4 rounded-lg border-l-4 <?php echo $message_type === 'success' ? 'bg-green-50 border-green-500 text-green-700' : 'bg-red-50 border-red-500 text-red-700'; ?>">
                    <div class="flex">
                        <div class="py-1">
                            <?php if ($message_type === 'success'): ?>
                                <svg class="w-6 h-6 mr-4 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            <?php else: ?>
                                <svg class="w-6 h-6 mr-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <?php endif; ?>
                        </div>
                        <div>
                            <p class="font-bold"><?php echo $message_type === 'success' ? '匯入結果' : '發生錯誤'; ?></p>
                            <p class="text-sm mt-1"><?php echo $message; ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <form method="POST" enctype="multipart/form-data" class="space-y-6">
                <div class="bg-gray-50 p-4 rounded border">
                    <label for="el_type" class="block text-sm font-bold text-gray-700 mb-2">1. 選擇匯入的 EL 類型 (EL_Type)</label>
                    <div class="relative">
                        <select name="el_type" id="el_type" class="block appearance-none w-full md:w-1/2 bg-white border border-gray-300 text-gray-700 py-2 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white focus:border-indigo-500" required>
                            <option value="" disabled selected>請選擇...</option>
                            <option value="EL01">EL01</option>
                            <option value="EL02">EL02</option>
                            <option value="GEN4_EL01">GEN4_EL01</option>
                            <option value="GEN4_EL02">GEN4_EL02</option>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700 md:right-1/2">
                            <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/></svg>
                        </div>
                    </div>
                </div>

                <div class="bg-gray-50 p-4 rounded border">
                    <label for="csv_file" class="block text-sm font-bold text-gray-700 mb-2">2. 選擇 CSV 檔案</label>
                    <input type="file" name="csv_file" id="csv_file" accept=".csv" class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer" required>
                    <p class="mt-2 text-xs text-gray-500">僅支援 .csv 格式。系統會自動略過第一行的標題列。</p>
                </div>

                <div class="flex justify-end pt-4 border-t">
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-6 rounded inline-flex items-center shadow transition duration-150 ease-in-out">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path></svg>
                        開始匯入資料
                    </button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>