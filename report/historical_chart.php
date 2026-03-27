<?php
// report/historical_chart.php
// 歷史資料圖表報表 (Historical Data Chart Report)
// 參照 move_report.php 風格，顯示單日的小時趨勢圖與表格

require_once '../batchapp/db.php';

// 1. 設定查詢日期 (預設今天)
$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// 定義小時範圍 (00 ~ 23)
$hours = range(0, 23);

// 初始化資料結構函式
function initHourlyData($hours) {
    $data = [];
    foreach ($hours as $h) {
        $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
        $data[$h_str] = null; // 預設無資料
    }
    return $data;
}

// ---------------------------------------------------------
// 2. 查詢組裝機 (Assembling) 資料
// ---------------------------------------------------------
$asm_data_map = initHourlyData($hours);

$sql_asm = "SELECT * FROM hourly_data_assembliing 
            WHERE Report_type = 'Hourly_Data_Report' 
            AND DATE(Create_Time) = ?
            ORDER BY Create_Time ASC";
$stmt = $conn->prepare($sql_asm);
$stmt->bind_param("s", $date);
$stmt->execute();
$res_asm = $stmt->get_result();

while ($row = $res_asm->fetch_assoc()) {
    // 取得該筆資料的小時 (00~23)
    $h = date('H', strtotime($row['Create_Time']));
    $asm_data_map[$h] = $row;
}

// ---------------------------------------------------------
// 3. 查詢鉚接機 (Clinching) 資料
// ---------------------------------------------------------
$clinch_data_map = initHourlyData($hours);

$sql_clinch = "SELECT * FROM hourly_data_clinch 
               WHERE Report_type = 'Hourly_Data_Report' 
               AND DATE(Create_Time) = ?
               ORDER BY Create_Time ASC";
$stmt = $conn->prepare($sql_clinch);
$stmt->bind_param("s", $date);
$stmt->execute();
$res_clinch = $stmt->get_result();

while ($row = $res_clinch->fetch_assoc()) {
    $h = date('H', strtotime($row['Create_Time']));
    $clinch_data_map[$h] = $row;
}

// ---------------------------------------------------------
// 4. 準備 Chart.js 所需的 JSON 資料
// ---------------------------------------------------------

// 組裝機 Chart Data
$chart_labels = [];
$chart_data_asm_input_steel = [];
$chart_data_asm_input_module = [];

foreach ($hours as $h) {
    $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
    $chart_labels[] = $h_str . ":00";
    
    $row = $asm_data_map[$h_str];
    // 若資料庫欄位是字串，轉為整數，若無資料則為 0
    $chart_data_asm_input_steel[]  = $row ? intval($row['Input Steel (count after passing Silicone station )']) : 0;
    $chart_data_asm_input_module[] = $row ? intval($row['Input Module (count at module mounting )']) : 0;
}

// 鉚接機 Chart Data
$chart_data_clinch_input = [];
$chart_data_clinch_ok = [];

foreach ($hours as $h) {
    $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
    $row = $clinch_data_map[$h_str];
    
    $chart_data_clinch_input[] = $row ? intval($row['Input Steel']) : 0;
    $chart_data_clinch_ok[]    = $row ? intval($row['OK Steel count']) : 0;
}

?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>歷史報表圖表 (Historical Chart)</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <script src="../js/chart.js"></script>
    <style>
        .table-container { overflow-x: auto; }
        th, td { white-space: nowrap; text-align: center; }
        .chart-container { position: relative; height: 300px; width: 100%; }
    </style>
</head>
<body class="bg-gray-100 font-sans leading-normal tracking-normal">

    <div class="container mx-auto px-4 py-8">
        
        <div class="flex flex-col md:flex-row justify-between items-center mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">生產歷史圖表報表</h1>
                <p class="text-gray-600 text-sm mt-1">Hourly Data Report Chart</p>
            </div>
            <form method="GET" class="flex items-center mt-4 md:mt-0 bg-white p-2 rounded shadow">
                <label for="date" class="mr-2 text-gray-700 font-bold">選擇日期:</label>
                <input type="date" id="date" name="date" value="<?php echo $date; ?>" 
                       class="border rounded px-3 py-1 text-gray-700 focus:outline-none focus:border-blue-500" 
                       onchange="this.form.submit()">
                <a href="../index.php" class="ml-4 text-blue-500 hover:text-blue-800 text-sm">回首頁</a>
            </form>
        </div>

        <div class="bg-white rounded-lg shadow-lg mb-10 overflow-hidden">
            <div class="bg-indigo-600 px-6 py-3 border-b border-indigo-700 flex justify-between items-center">
                <h2 class="text-xl font-bold text-white">組裝機 (Assembling)</h2>
                <span class="text-indigo-200 text-sm"><?php echo $date; ?></span>
            </div>
            
            <div class="p-6">
                <div class="chart-container mb-6">
                    <canvas id="chartAsm"></canvas>
                </div>

                <div class="table-container">
                    <table class="min-w-full leading-normal border-collapse border border-gray-300">
                        <thead>
                            <tr class="bg-gray-100 text-gray-700">
                                <th class="px-4 py-2 border border-gray-300">時間 (Hour)</th>
                                <th class="px-4 py-2 border border-gray-300">Run Time<br>(mins)</th>
                                <th class="px-4 py-2 border border-gray-300">Stop Time<br>(mins)</th>
                                <th class="px-4 py-2 border border-gray-300">Input Steel</th>
                                <th class="px-4 py-2 border border-gray-300">Input Module</th>
                                <th class="px-4 py-2 border border-gray-300">Dispensing Amt</th>
                                <th class="px-4 py-2 border border-gray-300">Alarm Count</th>
                            </tr>
                        </thead>
                        <tbody class="text-sm">
                            <?php foreach ($hours as $h): 
                                $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
                                $row = $asm_data_map[$h_str];
                            ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2 border border-gray-300 font-bold bg-gray-50"><?php echo $h_str . ":00"; ?></td>
                                <td class="px-4 py-2 border border-gray-300"><?php echo $row ? $row['Run Time_(mins)'] : '-'; ?></td>
                                <td class="px-4 py-2 border border-gray-300"><?php echo $row ? $row['Stop Time_(mins)'] : '-'; ?></td>
                                <td class="px-4 py-2 border border-gray-300 text-blue-600 font-semibold"><?php echo $row ? $row['Input Steel (count after passing Silicone station )'] : '-'; ?></td>
                                <td class="px-4 py-2 border border-gray-300 text-indigo-600 font-semibold"><?php echo $row ? $row['Input Module (count at module mounting )'] : '-'; ?></td>
                                <td class="px-4 py-2 border border-gray-300"><?php echo $row ? $row['Dispensing Amount'] : '-'; ?></td>
                                <td class="px-4 py-2 border border-gray-300 text-red-500"><?php echo $row ? $row['System Alarm count'] : '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-lg mb-10 overflow-hidden">
            <div class="bg-green-600 px-6 py-3 border-b border-green-700 flex justify-between items-center">
                <h2 class="text-xl font-bold text-white">鉚接機 (Clinching)</h2>
                <span class="text-green-200 text-sm"><?php echo $date; ?></span>
            </div>
            
            <div class="p-6">
                <div class="chart-container mb-6">
                    <canvas id="chartClinch"></canvas>
                </div>

                <div class="table-container">
                    <table class="min-w-full leading-normal border-collapse border border-gray-300">
                        <thead>
                            <tr class="bg-gray-100 text-gray-700">
                                <th class="px-4 py-2 border border-gray-300">時間 (Hour)</th>
                                <th class="px-4 py-2 border border-gray-300">Run Time<br>(mins)</th>
                                <th class="px-4 py-2 border border-gray-300">Input Steel</th>
                                <th class="px-4 py-2 border border-gray-300">Input Bracket</th>
                                <th class="px-4 py-2 border border-gray-300">OK Steel</th>
                                <th class="px-4 py-2 border border-gray-300">NG Steel</th>
                            </tr>
                        </thead>
                        <tbody class="text-sm">
                            <?php foreach ($hours as $h): 
                                $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
                                $row = $clinch_data_map[$h_str];
                            ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2 border border-gray-300 font-bold bg-gray-50"><?php echo $h_str . ":00"; ?></td>
                                <td class="px-4 py-2 border border-gray-300"><?php echo $row ? $row['Run Time_(mins)'] : '-'; ?></td>
                                <td class="px-4 py-2 border border-gray-300"><?php echo $row ? $row['Input Steel'] : '-'; ?></td>
                                <td class="px-4 py-2 border border-gray-300"><?php echo $row ? $row['Input Bracket'] : '-'; ?></td>
                                <td class="px-4 py-2 border border-gray-300 text-green-600 font-bold"><?php echo $row ? $row['OK Steel count'] : '-'; ?></td>
                                <td class="px-4 py-2 border border-gray-300 text-red-500"><?php echo $row ? $row['NG Steel count'] : '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>

    <script>
        // 共用設定
        const commonOptions = {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    title: { display: true, text: '數量 (Count)' }
                },
                x: {
                    title: { display: true, text: '時間 (Hour)' }
                }
            }
        };

        // 1. 組裝機圖表
        const ctxAsm = document.getElementById('chartAsm').getContext('2d');
        new Chart(ctxAsm, {
            type: 'bar', // 長條圖
            data: {
                labels: <?php echo json_encode($chart_labels); ?>,
                datasets: [
                    {
                        label: 'Input Steel (矽膠站後)',
                        data: <?php echo json_encode($chart_data_asm_input_steel); ?>,
                        backgroundColor: 'rgba(59, 130, 246, 0.6)', // Blue
                        borderColor: 'rgba(59, 130, 246, 1)',
                        borderWidth: 1
                    },
                    {
                        label: 'Input Module (模組安裝)',
                        data: <?php echo json_encode($chart_data_asm_input_module); ?>,
                        backgroundColor: 'rgba(99, 102, 241, 0.6)', // Indigo
                        borderColor: 'rgba(99, 102, 241, 1)',
                        borderWidth: 1
                    }
                ]
            },
            options: commonOptions
        });

        // 2. 鉚接機圖表
        const ctxClinch = document.getElementById('chartClinch').getContext('2d');
        new Chart(ctxClinch, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($chart_labels); ?>,
                datasets: [
                    {
                        label: 'Input Steel (投入)',
                        data: <?php echo json_encode($chart_data_clinch_input); ?>,
                        backgroundColor: 'rgba(209, 213, 219, 0.6)', // Gray
                        borderColor: 'rgba(156, 163, 175, 1)',
                        borderWidth: 1
                    },
                    {
                        label: 'OK Steel (良品產出)',
                        data: <?php echo json_encode($chart_data_clinch_ok); ?>,
                        backgroundColor: 'rgba(16, 185, 129, 0.6)', // Green
                        borderColor: 'rgba(16, 185, 129, 1)',
                        borderWidth: 1
                    }
                ]
            },
            options: commonOptions
        });
    </script>
</body>
</html>