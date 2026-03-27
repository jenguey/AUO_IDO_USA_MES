<?php
// report/status_monitor.php
// V5 更新版: 回復顯示所有資料，但將 'No_Function' 與 'No_BCR' 顯示為空白

require_once '../batchapp/db.php';

// 設定要監控的機台 ID
$eqp_ids = ['Z1PMASM001', 'Z1PMCLH001'];
$eqp_list_str = "'" . implode("','", $eqp_ids) . "'";

// ---------------------------------------------------------
// 1. 查詢設備狀態 (status_report)
// ---------------------------------------------------------
// 條件: Report_Type02='Real'
$sql_status = "SELECT * FROM status_report 
               WHERE EQP_ID IN ($eqp_list_str) 
               AND Report_Type02 = 'Real' 
               AND Report_Type01 IN ('Function_Status', 'BCR_Status', 'EQP_Status')
               ORDER BY EQP_ID ASC, Report_Type01 ASC, Status01 ASC";

$result_status = $conn->query($sql_status);

// 將狀態資料整理為陣列
$status_map = [];
if ($result_status) {
    while ($row = $result_status->fetch_assoc()) {
        $eqp = $row['EQP_ID'];
        $type = $row['Report_Type01'];
        $status_map[$eqp][$type][] = $row;
    }
}

// ---------------------------------------------------------
// 2. 查詢即時警報 (alarm_report)
// ---------------------------------------------------------
$sql_alarm = "SELECT * FROM alarm_report 
              WHERE EQP_ID IN ($eqp_list_str) 
              AND Report_Type02 = 'Real' 
              ORDER BY Create_Time DESC";

$result_alarm = $conn->query($sql_alarm);

?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="10"> <title>設備即時狀態監控 (Status Monitor)</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <style>
        /* 表格樣式調整 */
        .status-table th, .status-table td { 
            padding: 0.5rem; 
            text-align: left; 
            font-size: 0.8rem; 
            white-space: nowrap; 
        }
        /* 閃爍動畫 */
        @keyframes blink { 0% { opacity: 1; } 50% { opacity: 0.5; } 100% { opacity: 1; } }
        .animate-blink { animation: blink 2s infinite; }
    </style>
</head>
<body class="bg-gray-100 font-sans leading-normal tracking-normal">

    <div class="container mx-auto px-4 py-8">
        
        <div class="flex justify-between items-center mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">設備狀態即時看板</h1>
                <p class="text-gray-600 text-sm mt-1">Status Monitor (V5: Blank for No_Function)</p>
            </div>
            <a href="../index.php" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                返回首頁
            </a>
        </div>

        <div class="grid grid-cols-1 gap-6 mb-10">
            <?php foreach ($eqp_ids as $eqp): ?>
            <div class="bg-white rounded-lg shadow-lg overflow-hidden border-t-4 border-blue-500">
                <div class="p-4 bg-gray-50 border-b flex justify-between items-center">
                    <h2 class="text-xl font-bold text-gray-800"><?php echo $eqp; ?></h2>
                    <span class="text-xs text-gray-500">Real-time Status</span>
                </div>
                <div class="p-0">
                    <?php 
                    $types = ['EQP_Status', 'Function_Status', 'BCR_Status'];
                    $has_data = false;
                    
                    foreach ($types as $type):
                        if (isset($status_map[$eqp][$type]) && count($status_map[$eqp][$type]) > 0):
                            $has_data = true;
                            $rows = $status_map[$eqp][$type];
                    ?>
                        <div class="border-b last:border-b-0">
                            <div class="bg-gray-100 px-4 py-2 text-xs font-bold text-gray-600 uppercase tracking-wider flex justify-between">
                                <span><?php echo $type; ?></span>
                                <span class="text-gray-400">Count: <?php echo count($rows); ?></span>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full status-table">
                                    <thead>
                                        <tr class="text-gray-500 border-b border-gray-200 bg-gray-50">
                                            <th class="w-24 bg-gray-50 sticky left-0 z-10 border-r shadow-sm">Time</th>
                                            <th>S01</th>
                                            <th>S02</th>
                                            <th>S03</th>
                                            <th>S04</th>
                                            <th>S05</th>
                                            <th>S06</th>
                                            <th>S07</th>
                                            <th>S08</th>
                                            <th>S09</th>
                                            <th>S10</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $row): 
                                            // 處理 Status01 顯示邏輯：若為特定值則顯示空白
                                            $s1_raw = $row['Status01'];
                                            $s1_display = ($s1_raw === 'No_Function' || $s1_raw === 'No_BCR') ? '' : $s1_raw;

                                            // 簡單的狀態顏色判斷
                                            $val_check = $row['Status01'] . $row['Status02'];
                                            $row_class = "";
                                            // 如果隱藏了標題，通常代表該行是空的或無效的，可以用淡色顯示
                                            if ($s1_display === '') {
                                                $row_class = "text-gray-300"; 
                                            } elseif (stripos($val_check, 'Error') !== false || stripos($val_check, 'Alarm') !== false || stripos($val_check, 'NG') !== false) {
                                                $row_class = "text-red-600 font-bold bg-red-50";
                                            } elseif (stripos($val_check, 'Run') !== false || stripos($val_check, 'OK') !== false) {
                                                $row_class = "text-green-700";
                                            }
                                        ?>
                                        <tr class="border-b border-gray-100 hover:bg-gray-50 <?php echo $row_class; ?>">
                                            <td class="text-gray-500 sticky left-0 bg-white border-r z-10 shadow-sm">
                                                <?php echo date('H:i:s', strtotime($row['Create_Time'])); ?>
                                            </td>
                                            <td class="font-medium"><?php echo htmlspecialchars($s1_display); ?></td>
                                            <td><?php echo htmlspecialchars($row['Status02']); ?></td>
                                            <td><?php echo htmlspecialchars($row['Status03']); ?></td>
                                            <td><?php echo htmlspecialchars($row['Status04']); ?></td>
                                            <td><?php echo htmlspecialchars($row['Status05']); ?></td>
                                            <td><?php echo htmlspecialchars($row['Status06']); ?></td>
                                            <td><?php echo htmlspecialchars($row['Status07']); ?></td>
                                            <td><?php echo htmlspecialchars($row['Status08']); ?></td>
                                            <td><?php echo htmlspecialchars($row['Status09']); ?></td>
                                            <td><?php echo htmlspecialchars($row['Status10']); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php 
                        endif; 
                    endforeach; 

                    if (!$has_data):
                    ?>
                        <div class="p-6 text-center text-gray-400">尚無相關狀態資料</div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="bg-white rounded-lg shadow-lg overflow-hidden border-t-4 border-red-500">
            <div class="bg-red-50 px-6 py-4 border-b border-red-100 flex justify-between items-center">
                <h2 class="text-xl font-bold text-red-800 flex items-center">
                    <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    即時警報 (Real-time Alarms)
                </h2>
                <span class="text-red-600 text-sm font-semibold">Report_Type02='Real'</span>
            </div>
            <div class="p-0 overflow-x-auto">
                <table class="min-w-full leading-normal">
                    <thead>
                        <tr class="bg-gray-100 text-gray-600 uppercase text-xs leading-normal">
                            <th class="py-3 px-6 text-left">發生時間</th>
                            <th class="py-3 px-6 text-left">機台 ID</th>
                            <th class="py-3 px-6 text-left">代碼 (Data_01)</th>
                            <th class="py-3 px-6 text-left">訊息 (Data_02)</th>
                            <th class="py-3 px-6 text-left">狀態</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-600 text-sm font-light">
                        <?php if ($result_alarm && $result_alarm->num_rows > 0): ?>
                            <?php while($row = $result_alarm->fetch_assoc()): ?>
                            <tr class="border-b border-gray-200 hover:bg-gray-50">
                                <td class="py-3 px-6 text-left whitespace-nowrap font-bold">
                                    <?php echo htmlspecialchars($row['Create_Time']); ?>
                                </td>
                                <td class="py-3 px-6 text-left font-bold text-blue-600">
                                    <?php echo htmlspecialchars($row['EQP_ID']); ?>
                                </td>
                                <td class="py-3 px-6 text-left text-red-600 font-bold">
                                    <?php echo htmlspecialchars($row['Data_01']); ?>
                                </td>
                                <td class="py-3 px-6 text-left">
                                    <?php echo htmlspecialchars($row['Data_02']); ?>
                                </td>
                                <td class="py-3 px-6 text-left">
                                    <span class="bg-red-200 text-red-700 py-1 px-3 rounded-full text-xs animate-blink">Active</span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="py-6 text-center text-gray-500 bg-green-50">
                                    <span class="text-green-600 font-bold text-lg">✔ 目前無即時警報</span>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="text-center text-gray-400 text-xs mt-6">
            <p>最後更新時間: <?php echo date('Y-m-d H:i:s'); ?></p>
        </div>
    </div>

</body>
</html>