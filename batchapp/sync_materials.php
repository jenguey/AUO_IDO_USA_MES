<?php
// sync_materials.php
// 顯示所有錯誤以利除錯
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 引入資料庫連線
include '../batchapp/db.php';

// 初始化變數
$message = "";
$status_class = "";
$affected_rows = 0;
$schema_fixed = false;

/**
 * 核心功能 1: 強制檢查並修復資料表結構
 * 解決「重複寫入」問題：如果發現舊表沒有唯一索引，就刪除重建。
 */
function ensureTableStructure($conn) {
    global $schema_fixed;
    
    // 1. 檢查資料表是否存在
    $checkTable = $conn->query("SHOW TABLES LIKE 'steel_material_usage'");
    if ($checkTable->num_rows > 0) {
        // 2. 資料表存在，檢查是否有設定 Unique Key
        $checkKey = $conn->query("SHOW INDEX FROM `steel_material_usage` WHERE Key_name = 'unique_usage'");
        
        // 如果沒有找到 unique_usage 索引，代表這是舊的/錯誤的表結構
        if ($checkKey->num_rows == 0) {
            // 刪除舊表
            $conn->query("DROP TABLE `steel_material_usage`");
            $schema_fixed = true; // 標記已執行修復
        }
    }

    // 3. 建立正確的資料表 (包含 varchar 限制與 Unique Key)
    $table_sql = "CREATE TABLE IF NOT EXISTS `steel_material_usage` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `steel_id_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '浪板 ID',
      `work_order_id` int(11) NOT NULL COMMENT '工單 ID',
      `material_barcode` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '使用之物料條碼',
      `material_name` varchar(90) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT '物料名稱',
      `material_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT '物料類型',
      `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      -- 【防止重複寫入的核心設定】
      UNIQUE KEY `unique_usage` (`steel_id_no`, `material_type`, `material_name`),
      INDEX `idx_steel_id` (`steel_id_no`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    if (!$conn->query($table_sql)) {
        die("Fatal Error: Could not create table. <br>錯誤訊息: " . $conn->error);
    }
}

/**
 * 核心功能 2: 同步資料邏輯
 * 包含雙來源整合 (Inspection & EL Report) 與去重邏輯
 */
function syncData($conn) {
    // SQL 邏輯：
    // 1. 使用 UNION 整合兩個來源：inspenction_report 與 el_report_data
    // 2. 針對 el_report_data 進行 GROUP BY 確保 metal_sheet_id 唯一，並取最新時間
    // 3. 增加 WHERE DATE(source.Create_Time) = CURDATE() 限制只抓今天
    // 4. 使用 COLLATE utf8mb4_unicode_ci 解決編碼比較錯誤
    // 5. 使用 ON DUPLICATE KEY UPDATE 確保重複資料是「更新」而非「新增」
    $sql = "
        INSERT INTO `steel_material_usage` 
        (steel_id_no, work_order_id, material_barcode, material_name, material_type, updated_at)
        SELECT DISTINCT
            source.STEEL_ID,
            si.work_order_id,
            mb.material_barcode,
            mb.material_name,
            mb.material_type,
            NOW()
        FROM (
            -- 來源一：原本的檢驗報告
            SELECT 
                STEEL_ID, 
                Create_Time 
            FROM `inspenction_report` 
            WHERE EQP_ID = 'Z1PMASM001'
            
            UNION
            
            -- 來源二：EL 報告 (確保 metal_sheet_id 唯一，時間取最新)
            SELECT 
                metal_sheet_id AS STEEL_ID, 
                MAX(create_time) AS Create_Time 
            FROM `el_report_data`
            WHERE EL_Type = 'GEN4_EL02'
            GROUP BY metal_sheet_id
        ) AS source
        INNER JOIN `steel_ids` si 
            ON source.STEEL_ID COLLATE utf8mb4_unicode_ci = si.steel_id_no 
        INNER JOIN `material_bindings` mb 
            ON si.work_order_id = mb.work_order_id
        WHERE source.STEEL_ID IS NOT NULL 
          AND source.STEEL_ID != ''
          AND DATE(source.Create_Time) = CURDATE()  -- 僅同步今天建立的資料
        ON DUPLICATE KEY UPDATE
            material_barcode = VALUES(material_barcode),
            work_order_id = VALUES(work_order_id),
            updated_at = NOW();
    ";

    if ($conn->query($sql) === TRUE) {
        return [
            'status' => true, 
            'rows' => $conn->affected_rows, 
            'msg_en' => "Sync successful (Sources: Inspection & Unique EL Data, Today's data only).",
            'msg_zh' => "同步成功 (來源：報工系統與 EL 資料表去重後，僅同步今日資料)。"
        ];
    } else {
        return [
            'status' => false, 
            'rows' => 0, 
            'msg_en' => "Error: " . $conn->error,
            'msg_zh' => "錯誤：" . $conn->error
        ];
    }
}

// --- 程式執行流程 ---

// 1. 執行結構檢查與修復
ensureTableStructure($conn);

// 2. 檢查是否觸發同步 (CLI 模式或 URL 參數 run=1)
$is_cli = (php_sapi_name() === 'cli');
$auto_run = isset($_GET['run']) || $is_cli;

if ($auto_run) {
    $result = syncData($conn);
    // 組合訊息：如果有修復表結構，要告知使用者
    $fix_msg = $schema_fixed ? " (Table structure was automatically fixed/recreated)" : "";
    
    if ($is_cli) {
        echo date("Y-m-d H:i:s") . " - " . $result['msg_en'] . $fix_msg . " Affected rows: " . $result['rows'] . "\n";
        exit;
    } else {
        $message = $result['msg_zh'] . $fix_msg . " <br><span class='text-sm text-gray-500'>" . $result['msg_en'] . "</span>";
        $affected_rows = $result['rows'];
        $status_class = $result['status'] ? "bg-green-100 text-green-800" : "bg-red-100 text-red-800";
    }
}

// 3. 讀取最新資料用於前端顯示
$latest_data = [];
if ($conn->query("SHOW TABLES LIKE 'steel_material_usage'")->num_rows > 0) {
    $query = "SELECT * FROM `steel_material_usage` ORDER BY updated_at DESC LIMIT 20";
    $result = $conn->query($query);
    if ($result) {
        while($row = $result->fetch_assoc()) {
            $latest_data[] = $row;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Material Usage Sync System | 用料資訊同步系統</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-50 font-sans leading-normal tracking-normal">

    <div class="container mx-auto px-4 py-8">
        <div class="mb-8 text-center">
            <h1 class="text-3xl font-bold text-gray-800 mb-2">Material Usage Sync System</h1>
            <p class="text-gray-600 text-lg">用料資訊同步系統</p>
        </div>

        <div class="bg-white shadow-md rounded-lg p-6 mb-8 text-center max-w-2xl mx-auto">
            <?php if ($schema_fixed): ?>
                <div class="mb-4 p-3 bg-yellow-100 text-yellow-800 rounded text-left text-sm border border-yellow-300">
                    <strong>System Notice / 系統通知:</strong><br>
                    Detected incorrect table structure. The table has been automatically recreated to prevent duplicate data.<br>
                    檢測到舊的資料表結構異常，系統已自動重建資料表以防止資料重複寫入。
                </div>
            <?php endif; ?>

            <p class="mb-4 text-gray-700">
                Click the button below to synchronize <strong>Today's</strong> data from Inspection & EL Reports.<br>
                <span class="text-sm text-gray-500">點擊下方按鈕以執行同步作業 (包含報工與EL系統，僅同步今日資料)。</span>
            </p>
            
            <form method="GET" action="">
                <button type="submit" name="run" value="1" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-8 rounded shadow transition duration-300 flex items-center justify-center mx-auto">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                    Run Sync / 執行同步
                </button>
            </form>

            <?php if (!empty($message)): ?>
                <div class="mt-6 p-4 rounded border <?php echo $status_class; ?>">
                    <p class="font-bold text-lg"><?php echo $message; ?></p>
                    <p class="text-sm mt-1 opacity-75">Affected Rows (影響筆數): <?php echo $affected_rows; ?></p>
                </div>
            <?php endif; ?>
        </div>

        <div class="bg-white shadow-md rounded-lg overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-gray-100 flex justify-between items-center flex-wrap">
                <h2 class="font-bold text-gray-700 text-lg">Latest Updates / 最新更新紀錄</h2>
                <span class="text-xs text-gray-500 bg-gray-200 px-2 py-1 rounded">Displaying top 20 / 顯示前 20 筆</span>
            </div>
            
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm whitespace-nowrap">
                    <thead class="uppercase tracking-wider border-b-2 border-gray-200 bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-gray-600 font-bold">Steel ID <br><span class="text-xs font-normal">浪板編號</span></th>
                            <th scope="col" class="px-6 py-3 text-gray-600 font-bold">Work Order <br><span class="text-xs font-normal">工單 ID</span></th>
                            <th scope="col" class="px-6 py-3 text-gray-600 font-bold">Material Type <br><span class="text-xs font-normal">物料類型</span></th>
                            <th scope="col" class="px-6 py-3 text-gray-600 font-bold">Material Name <br><span class="text-xs font-normal">物料名稱</span></th>
                            <th scope="col" class="px-6 py-3 text-gray-600 font-bold">Barcode <br><span class="text-xs font-normal">條碼</span></th>
                            <th scope="col" class="px-6 py-3 text-gray-600 font-bold">Time <br><span class="text-xs font-normal">更新時間</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (count($latest_data) > 0): ?>
                            <?php foreach ($latest_data as $row): ?>
                            <tr class="hover:bg-blue-50 transition duration-150">
                                <td class="px-6 py-4 font-bold text-gray-800"><?php echo htmlspecialchars($row['steel_id_no']); ?></td>
                                <td class="px-6 py-4 text-gray-600"><?php echo htmlspecialchars($row['work_order_id']); ?></td>
                                <td class="px-6 py-4 text-gray-600">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-100 text-blue-800">
                                        <?php echo htmlspecialchars($row['material_type']); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-gray-600"><?php echo htmlspecialchars($row['material_name']); ?></td>
                                <td class="px-6 py-4 text-gray-500 font-mono text-xs"><?php echo htmlspecialchars($row['material_barcode']); ?></td>
                                <td class="px-6 py-4 text-gray-400 text-xs"><?php echo $row['updated_at']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-gray-500 bg-gray-50">
                                    <p class="text-lg">No Data Available / 尚無資料</p>
                                    <p class="text-sm mt-2">Please click the "Run Sync" button above.<br>請點擊上方的「執行同步」按鈕。</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <div class="mt-8 text-center text-gray-400 text-xs">
            System Environment: PHP <?php echo phpversion(); ?> | MariaDB 5.5 compatible
        </div>
    </div>

</body>
</html>
<?php
if(isset($conn)) $conn->close();
?>