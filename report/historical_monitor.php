<?php
// report/historical_monitor.php
// 歷史資料查詢頁面 (Historical Data Monitor)

// 連線資料庫
require_once '../batchapp/db.php';

// --- 1. 處理篩選條件 ---
// 預設日期範圍：今天
$default_date = date('Y-m-d');
$start_date = $_GET['start_date'] ?? $default_date;
$end_date   = $_GET['end_date'] ?? $default_date;

// 建立查詢時間範圍字串 (00:00:00 ~ 23:59:59)
$search_start = $start_date . " 00:00:00";
$search_end   = $end_date . " 23:59:59";

// --- 2. 查詢組裝機 (Assembling) 歷史資料 ---
// 資料表名稱依據 SQL 檔為: hourly_data_assembliing (注意拼字)
$sql_asm = "SELECT * FROM hourly_data_assembliing 
            WHERE Report_type = 'Hourly_Data_Report' 
            AND Create_Time BETWEEN ? AND ?
            ORDER BY Create_Time DESC";

$stmt_asm = $conn->prepare($sql_asm);
$stmt_asm->bind_param("ss", $search_start, $search_end);
$stmt_asm->execute();
$result_asm = $stmt_asm->get_result();

// --- 3. 查詢鉚接機 (Clinching) 歷史資料 ---
$sql_clinch = "SELECT * FROM hourly_data_clinch 
               WHERE Report_type = 'Hourly_Data_Report' 
               AND Create_Time BETWEEN ? AND ?
               ORDER BY Create_Time DESC";

$stmt_clinch = $conn->prepare($sql_clinch);
$stmt_clinch->bind_param("ss", $search_start, $search_end);
$stmt_clinch->execute();
$result_clinch = $stmt_clinch->get_result();

?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>歷史生產資料查詢 (Historical Data)</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <style>
        .table-container { overflow-x: auto; }
        th, td { white-space: nowrap; }
    </style>
</head>
<body class="bg-gray-100 font-sans leading-normal tracking-normal">

    <div class="container mx-auto px-4 py-8">
        
        <div class="flex flex-col md:flex-row justify-between items-center mb-6">
            <div class="mb-4 md:mb-0">
                <h1 class="text-3xl font-bold text-gray-800">歷史生產數據查詢</h1>
                <p class="text-gray-600 text-sm mt-1">查詢 Report_type='Hourly_Data_Report' 之紀錄</p>
            </div>
            <div class="flex space-x-2">
                <a href="realtime_monitor.php" class="bg-indigo-500 hover:bg-indigo-600 text-white font-bold py-2 px-4 rounded">
                    看即時資料
                </a>
                <a href="../index.php" class="bg-gray-500 hover:bg-gray-600 text-white font-bold py-2 px-4 rounded">
                    返回首頁
                </a>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6 mb-8">
            <form method="GET" action="" class="flex flex-col md:flex-row md:items-end gap-4">
                <div>
                    <label for="start_date" class="block text-gray-700 text-sm font-bold mb-2">開始日期</label>
                    <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" 
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                </div>
                <div>
                    <label for="end_date" class="block text-gray-700 text-sm font-bold mb-2">結束日期</label>
                    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" 
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                </div>
                <div>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-6 rounded focus:outline-none focus:shadow-outline transition duration-150">
                        查詢
                    </button>
                </div>
            </form>
        </div>

        <div class="bg-white rounded-lg shadow-lg mb-10 overflow-hidden">
            <div class="bg-gray-700 px-6 py-4 border-b border-gray-800">
                <h2 class="text-xl font-bold text-white flex items-center">
                    組裝機歷史資料 (Assembling - Hourly Report)
                    <span class="ml-2 text-sm bg-gray-500 px-2 py-1 rounded-full"><?php echo $result_asm->num_rows; ?> 筆</span>
                </h2>
            </div>
            <div class="p-4 table-container">
                <table class="min-w-full leading-normal">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 border-b-2 border-gray-300">
                            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider">時間</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider">機台 ID</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Run Time</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Stop Time</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Alarm Count</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Input Module</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Input Steel</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Dispensing Amt</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if ($result_asm && $result_asm->num_rows > 0): ?>
                            <?php while($row = $result_asm->fetch_assoc()): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-sm whitespace-nowrap"><?php echo htmlspecialchars($row['Create_Time']); ?></td>
                                <td class="px-4 py-3 text-sm font-bold"><?php echo htmlspecialchars($row['EQP_ID']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Run Time_(mins)']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Stop Time_(mins)']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['System Alarm count']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Input Module (count at module mounting )']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Input Steel (count after passing Silicone station )']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Dispensing Amount']); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="px-4 py-8 text-center text-gray-500">
                                    在此日期範圍內查無組裝機歷史資料
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-lg mb-10 overflow-hidden">
            <div class="bg-gray-700 px-6 py-4 border-b border-gray-800">
                <h2 class="text-xl font-bold text-white flex items-center">
                    鉚接機歷史資料 (Clinching - Hourly Report)
                    <span class="ml-2 text-sm bg-gray-500 px-2 py-1 rounded-full"><?php echo $result_clinch->num_rows; ?> 筆</span>
                </h2>
            </div>
            <div class="p-4 table-container">
                <table class="min-w-full leading-normal">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 border-b-2 border-gray-300">
                            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider">時間</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider">機台 ID</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Run Time</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Stop Time</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Input Steel</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">Input Bracket</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">OK Steel</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider">NG Steel</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if ($result_clinch && $result_clinch->num_rows > 0): ?>
                            <?php while($row = $result_clinch->fetch_assoc()): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-sm whitespace-nowrap"><?php echo htmlspecialchars($row['Create_Time']); ?></td>
                                <td class="px-4 py-3 text-sm font-bold"><?php echo htmlspecialchars($row['EQP_ID']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Run Time_(mins)']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Stop Time_(mins)']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Input Steel']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Input Bracket']); ?></td>
                                <td class="px-4 py-3 text-sm text-right text-blue-600 font-bold"><?php echo htmlspecialchars($row['OK Steel count']); ?></td>
                                <td class="px-4 py-3 text-sm text-right text-red-500"><?php echo htmlspecialchars($row['NG Steel count']); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="px-4 py-8 text-center text-gray-500">
                                    在此日期範圍內查無鉚接機歷史資料
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="text-center text-gray-500 text-xs mt-4">
            <p>系統時間: <?php echo date('Y-m-d H:i:s'); ?></p>
        </div>

    </div>

</body>
</html>