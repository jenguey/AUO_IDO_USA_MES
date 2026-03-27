<?php
// 連線資料庫
// 假設此檔案放在 report/ 資料夾下，db.php 在 batchapp/ 資料夾下
require_once '../batchapp/db.php';

// 設定查詢限制 (顯示最新的 50 筆)
$limit = 50;

// 1. 查詢 hourly_data_assembliing (組裝機即時資料)
$sql_asm = "SELECT * FROM hourly_data_assembliing 
            WHERE Report_type = 'Real_Data' 
            ORDER BY Create_Time DESC 
            LIMIT $limit";
$result_asm = $conn->query($sql_asm);

// 2. 查詢 hourly_data_clinch (鉚接機即時資料)
$sql_clinch = "SELECT * FROM hourly_data_clinch 
               WHERE Report_type = 'Real_Data' 
               ORDER BY Create_Time DESC 
               LIMIT $limit";
$result_clinch = $conn->query($sql_clinch);
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="30">
    <title>即時資料監控 (Real-time Monitor)</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <style>
        /* 針對表格過寬時的處理 */
        .table-container {
            overflow-x: auto;
        }
        th, td {
            white-space: nowrap;
        }
    </style>
</head>
<body class="bg-gray-100 font-sans leading-normal tracking-normal">

    <div class="container mx-auto px-4 py-8">
        
        <div class="flex justify-between items-center mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">即時生產數據監控</h1>
                <p class="text-gray-600 text-sm mt-1">Real-time Data Monitor (Auto-refresh: 30s)</p>
            </div>
            <a href="../index.php" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded transition duration-150">
                &larr; 返回首頁
            </a>
        </div>

        <div class="bg-white rounded-lg shadow-lg mb-10 overflow-hidden">
            <div class="bg-indigo-600 px-6 py-4 border-b border-indigo-700">
                <h2 class="text-xl font-bold text-white flex items-center">
                    <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path></svg>
                    組裝機即時資料 (Assembling)
                </h2>
            </div>
            <div class="p-4 table-container">
                <table class="min-w-full leading-normal">
                    <thead>
                        <tr class="bg-indigo-50 text-indigo-800">
                            <th class="px-4 py-2 border-b-2 border-indigo-200 text-left text-xs font-semibold uppercase tracking-wider">時間</th>
                            <th class="px-4 py-2 border-b-2 border-indigo-200 text-left text-xs font-semibold uppercase tracking-wider">機台 ID</th>
                            <th class="px-4 py-2 border-b-2 border-indigo-200 text-right text-xs font-semibold uppercase tracking-wider">Run Time<br>(mins)</th>
                            <th class="px-4 py-2 border-b-2 border-indigo-200 text-right text-xs font-semibold uppercase tracking-wider">Stop Time<br>(mins)</th>
                            <th class="px-4 py-2 border-b-2 border-indigo-200 text-right text-xs font-semibold uppercase tracking-wider">Alarm<br>Count</th>
                            <th class="px-4 py-2 border-b-2 border-indigo-200 text-right text-xs font-semibold uppercase tracking-wider">Input<br>Module</th>
                            <th class="px-4 py-2 border-b-2 border-indigo-200 text-right text-xs font-semibold uppercase tracking-wider">Input<br>Steel</th>
                            <th class="px-4 py-2 border-b-2 border-indigo-200 text-right text-xs font-semibold uppercase tracking-wider">Cycle Time<br>(Module)</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white">
                        <?php if ($result_asm && $result_asm->num_rows > 0): ?>
                            <?php while($row = $result_asm->fetch_assoc()): ?>
                            <tr class="hover:bg-gray-100 border-b border-gray-200">
                                <td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($row['Create_Time']); ?></td>
                                <td class="px-4 py-3 text-sm font-bold"><?php echo htmlspecialchars($row['EQP_ID']); ?></td>
                                <td class="px-4 py-3 text-sm text-right text-green-600"><?php echo htmlspecialchars($row['Run Time_(mins)']); ?></td>
                                <td class="px-4 py-3 text-sm text-right text-red-500"><?php echo htmlspecialchars($row['Stop Time_(mins)']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['System Alarm count']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Input Module (count at module mounting )']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Input Steel (count after passing Silicone station )']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Average cycle time /per module']); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="px-4 py-3 text-sm text-center text-gray-500">目前無組裝機即時資料</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-lg mb-10 overflow-hidden">
            <div class="bg-green-600 px-6 py-4 border-b border-green-700">
                <h2 class="text-xl font-bold text-white flex items-center">
                    <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    鉚接機即時資料 (Clinching)
                </h2>
            </div>
            <div class="p-4 table-container">
                <table class="min-w-full leading-normal">
                    <thead>
                        <tr class="bg-green-50 text-green-800">
                            <th class="px-4 py-2 border-b-2 border-green-200 text-left text-xs font-semibold uppercase tracking-wider">時間</th>
                            <th class="px-4 py-2 border-b-2 border-green-200 text-left text-xs font-semibold uppercase tracking-wider">機台 ID</th>
                            <th class="px-4 py-2 border-b-2 border-green-200 text-right text-xs font-semibold uppercase tracking-wider">Run Time<br>(mins)</th>
                            <th class="px-4 py-2 border-b-2 border-green-200 text-right text-xs font-semibold uppercase tracking-wider">Input<br>Steel</th>
                            <th class="px-4 py-2 border-b-2 border-green-200 text-right text-xs font-semibold uppercase tracking-wider">Input<br>Bracket</th>
                            <th class="px-4 py-2 border-b-2 border-green-200 text-right text-xs font-semibold uppercase tracking-wider">OK<br>Steel</th>
                            <th class="px-4 py-2 border-b-2 border-green-200 text-right text-xs font-semibold uppercase tracking-wider">Clinch #1<br>(Right)</th>
                            <th class="px-4 py-2 border-b-2 border-green-200 text-right text-xs font-semibold uppercase tracking-wider">Clinch #2<br>(Left)</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white">
                        <?php if ($result_clinch && $result_clinch->num_rows > 0): ?>
                            <?php while($row = $result_clinch->fetch_assoc()): ?>
                            <tr class="hover:bg-gray-100 border-b border-gray-200">
                                <td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($row['Create_Time']); ?></td>
                                <td class="px-4 py-3 text-sm font-bold"><?php echo htmlspecialchars($row['EQP_ID']); ?></td>
                                <td class="px-4 py-3 text-sm text-right text-green-600"><?php echo htmlspecialchars($row['Run Time_(mins)']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Input Steel']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Input Bracket']); ?></td>
                                <td class="px-4 py-3 text-sm text-right font-bold text-blue-600"><?php echo htmlspecialchars($row['OK Steel count']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Clinch Amount Right#1']); ?></td>
                                <td class="px-4 py-3 text-sm text-right"><?php echo htmlspecialchars($row['Clinch Amount Left#2']); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="px-4 py-3 text-sm text-center text-gray-500">目前無鉚接機即時資料</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="text-center text-gray-500 text-xs mt-4">
            <p>最後更新時間: <?php echo date('Y-m-d H:i:s'); ?></p>
        </div>

    </div>

</body>
</html>