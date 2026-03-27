<?php
// report/inspection_chart.php
// 檢測報告圖表 (Inspection Hourly Chart)
// 修改版 v3: 增加 TOTAL_RATIO 欄位 (1 - Op.NG/Total) 與 底部加總 (Total Row)
// 時間範圍: 08:00 ~ 22:00

require_once '../batchapp/db.php';

// 1. 設定查詢日期 (預設今天)
$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// 時間範圍 8-22
$hours = range(8, 22); 

// 初始化資料結構
function initStats($hours) {
    $data = [];
    foreach ($hours as $h) {
        $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
        $data[$h_str] = [
            'OK' => 0,      // 機台 OK
            'NG' => 0,      // 機台 NG
            'OP_OK' => 0,   // 人工複判 OK
            'OP_NG' => 0,   // 人工複判 NG (最終 NG)
            'Total' => 0    // 總產量
        ];
    }
    return $data;
}

// ==========================================================================
// 1. 組裝機 (Assembling) - Z1PMASM001
// ==========================================================================

$asm_categories = [
    'EL01_Module' => 'EL01 - Module',
    'EL02_Module' => 'EL02 - Module'
];

$asm_data = [];
foreach ($asm_categories as $key => $label) {
    $asm_data[$key] = initStats($hours);
}

// 查詢 ASM
$sql_asm = "SELECT Create_Time, Status01, Status02, inspenction_Reasult 
            FROM inspenction_report 
            WHERE EQP_ID = 'Z1PMASM001' 
            AND DATE(Create_Time) = ?
            AND (
                (Status01='EL01' AND Status02='Module') OR
                (Status01='EL02' AND Status02='Module')
            )";

$stmt = $conn->prepare($sql_asm);
if ($stmt) {
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $res_asm = $stmt->get_result();
    
    while ($row = $res_asm->fetch_assoc()) {
        $h = date('H', strtotime($row['Create_Time']));
        $s1 = $row['Status01'];
        $s2 = $row['Status02'];
        $result = strtoupper($row['inspenction_Reasult']);
        
        $cat_key = '';
        if ($s1 == 'EL01' && $s2 == 'Module') $cat_key = 'EL01_Module';
        elseif ($s1 == 'EL02' && $s2 == 'Module') $cat_key = 'EL02_Module';
        
        if ($cat_key && isset($asm_data[$cat_key][$h])) {
            $asm_data[$cat_key][$h]['Total']++;
            if ($result == 'OK') {
                $asm_data[$cat_key][$h]['OK']++;
            } else {
                $asm_data[$cat_key][$h]['NG']++;
            }
        }
    }
    $stmt->close();
}

// 計算 ASM 加總 (Total Row Data)
$asm_totals = [];
foreach ($asm_categories as $key => $label) {
    $asm_totals[$key] = ['OK' => 0, 'NG' => 0, 'Total' => 0];
    foreach ($hours as $h) {
        $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
        $asm_totals[$key]['OK'] += $asm_data[$key][$h_str]['OK'];
        $asm_totals[$key]['NG'] += $asm_data[$key][$h_str]['NG'];
        $asm_totals[$key]['Total'] += $asm_data[$key][$h_str]['Total'];
    }
}

// ==========================================================================
// 2. 鉚接機 (Clinching) - Z1PMCLH001
// ==========================================================================

$clinch_categories = [
    'Clinch_01' => 'Clinch #01',
    'Clinch_02' => 'Clinch #02'
];

$clinch_data = [];
foreach ($clinch_categories as $key => $label) {
    $clinch_data[$key] = initStats($hours);
}

// 查詢 Clinch
$sql_clinch = "SELECT Create_Time, Status01, inspenction_Reasult, Inspenction_Reasult_Operator 
               FROM inspenction_report 
               WHERE EQP_ID = 'Z1PMCLH001' 
               AND DATE(Create_Time) = ?
               AND Status01 IN ('Clinch_01', 'Clinch_02')";

$stmt = $conn->prepare($sql_clinch);
if ($stmt) {
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $res_clinch = $stmt->get_result();
    
    while ($row = $res_clinch->fetch_assoc()) {
        $h = date('H', strtotime($row['Create_Time']));
        $s1 = $row['Status01'];
        $result = strtoupper($row['inspenction_Reasult']);
        $op_result = strtoupper($row['Inspenction_Reasult_Operator']); 
        
        $cat_key = '';
        if ($s1 == 'Clinch_01') $cat_key = 'Clinch_01';
        elseif ($s1 == 'Clinch_02') $cat_key = 'Clinch_02';
        
        if ($cat_key && isset($clinch_data[$cat_key][$h])) {
            $clinch_data[$cat_key][$h]['Total']++;
            
            if ($result == 'OK') {
                $clinch_data[$cat_key][$h]['OK']++;
            } else {
                $clinch_data[$cat_key][$h]['NG']++;
                // NG 時檢查 Operator
                if ($op_result == 'OK') {
                    $clinch_data[$cat_key][$h]['OP_OK']++;
                } else {
                    $clinch_data[$cat_key][$h]['OP_NG']++;
                }
            }
        }
    }
    $stmt->close();
}

// 計算 Clinch 加總 (Total Row Data)
$clinch_totals = [];
foreach ($clinch_categories as $key => $label) {
    $clinch_totals[$key] = ['OK'=>0, 'NG'=>0, 'OP_OK'=>0, 'OP_NG'=>0, 'Total'=>0];
    foreach ($hours as $h) {
        $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
        $s = $clinch_data[$key][$h_str];
        $clinch_totals[$key]['OK'] += $s['OK'];
        $clinch_totals[$key]['NG'] += $s['NG'];
        $clinch_totals[$key]['OP_OK'] += $s['OP_OK'];
        $clinch_totals[$key]['OP_NG'] += $s['OP_NG'];
        $clinch_totals[$key]['Total'] += $s['Total'];
    }
}

$chart_labels = array_map(function($h) { return str_pad($h, 2, '0', STR_PAD_LEFT) . ":00"; }, $hours);

?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>檢測結果報表 (Inspection Report)</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <script src="../js/chart.js"></script>
    <style>
        .table-container { overflow-x: auto; }
        th, td { white-space: nowrap; text-align: center; }
        .chart-wrapper { position: relative; height: 400px; width: 100%; }
        .border-l-thick { border-left: 2px solid #cbd5e0; }
        /* Total Row Style */
        .total-row td { background-color: #ebf8ff; font-weight: bold; border-top: 2px solid #4299e1; }
    </style>
</head>
<body class="bg-gray-100 font-sans leading-normal tracking-normal">

    <div class="container mx-auto px-4 py-8">
        
        <div class="flex flex-col md:flex-row justify-between items-center mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">檢測結果報表</h1>
                <p class="text-gray-600 text-sm mt-1">Inspection Ratio Chart (08:00 - 22:00)</p>
                
                <div class="mt-3 inline-flex items-center bg-white border border-gray-300 rounded px-3 py-1 text-sm shadow-sm">
                    <span class="text-gray-600">最後更新：</span>
                    <span class="font-bold text-blue-600 ml-1"><?php echo date('H:i:s'); ?></span>
                    <span class="mx-3 text-gray-300">|</span>
                    <span class="text-gray-600">下次更新：</span>
                    <span id="countdown" class="font-bold text-red-500 mx-1">60</span>
                    <span class="text-gray-600">秒</span>
                </div>
                </div>
            <form method="GET" class="flex items-center mt-4 md:mt-0 bg-white p-2 rounded shadow">
                <label for="date" class="mr-2 text-gray-700 font-bold">日期:</label>
                <input type="date" id="date" name="date" value="<?php echo $date; ?>" 
                       class="border rounded px-3 py-1 text-gray-700 focus:outline-none focus:border-blue-500" 
                       onchange="this.form.submit()">
                <a href="../index.php" class="ml-4 text-blue-500 hover:text-blue-800 text-sm">回首頁</a>
            </form>
        </div>

        <div class="bg-white rounded-lg shadow-lg mb-10 overflow-hidden">
            <div class="bg-green-600 px-6 py-3 border-b border-green-700">
                <h2 class="text-xl font-bold text-white">鉚合機 (Z1PMCLH001) - 總合良率統計</h2>
            </div>
            
            <div class="p-6">
                <div class="chart-wrapper mb-8">
                    <canvas id="chartClinch"></canvas>
                </div>

                <div class="table-container">
                    <table class="min-w-full leading-normal border-collapse border border-gray-300">
                        <thead>
                            <tr class="bg-gray-100 text-gray-700 text-xs uppercase">
                                <th class="px-4 py-2 border border-gray-300 bg-gray-200" rowspan="2">Time</th>
                                <?php foreach ($clinch_categories as $key => $label): ?>
                                    <th class="px-4 py-2 border border-gray-300 border-l-thick" colspan="7"><?php echo $label; ?></th>
                                <?php endforeach; ?>
                            </tr>
                            <tr class="bg-gray-50 text-gray-600 text-xs">
                                <?php foreach ($clinch_categories as $key => $label): ?>
                                    <th class="px-2 py-1 border border-gray-300 border-l-thick text-green-600">M.OK</th>
                                    <th class="px-2 py-1 border border-gray-300 text-red-500">M.NG</th>
                                    <th class="px-2 py-1 border border-gray-300 text-blue-600">M.Ratio</th>
                                    
                                    <th class="px-2 py-1 border border-gray-300 bg-yellow-50 text-green-700">Op.OK</th>
                                    <th class="px-2 py-1 border border-gray-300 bg-yellow-50 text-red-700">Op.NG</th>
                                    <th class="px-2 py-1 border border-gray-300 bg-yellow-50 text-purple-600">Op.Rate</th>
                                    
                                    <th class="px-2 py-1 border border-gray-300 bg-blue-50 text-blue-800 font-bold" title="1 - (Op.NG / Total)">Tot.Ratio</th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody class="text-sm">
                            <?php foreach ($hours as $h): 
                                $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
                            ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2 border border-gray-300 font-bold bg-gray-50"><?php echo $h_str . ":00"; ?></td>
                                <?php foreach ($clinch_categories as $key => $label): 
                                    $stats = $clinch_data[$key][$h_str];
                                    
                                    // 1. Machine Ratio
                                    $m_ratio = ($stats['Total'] > 0) ? round(($stats['OK'] / $stats['Total']) * 100, 1) : 0;
                                    
                                    // 2. Operator Save Rate
                                    $op_total = $stats['OP_OK'] + $stats['OP_NG'];
                                    $op_ratio = ($op_total > 0) ? round(($stats['OP_OK'] / $op_total) * 100, 1) : 0;
                                    
                                    // 3. Total Ratio = 1 - (Op.NG / Total)
                                    $total_ratio = ($stats['Total'] > 0) ? round((1 - ($stats['OP_NG'] / $stats['Total'])) * 100, 1) : 0;
                                    $total_ratio_class = ($total_ratio < 98 && $stats['Total'] > 0) ? 'text-red-600 font-bold' : 'text-gray-800';
                                ?>
                                    <td class="px-2 py-2 border border-gray-300 border-l-thick"><?php echo $stats['OK'] ?: '-'; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 text-red-500"><?php echo $stats['NG'] ?: '-'; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 text-gray-600">
                                        <?php echo ($stats['Total'] > 0) ? $m_ratio.'%' : '-'; ?>
                                    </td>
                                    
                                    <td class="px-2 py-2 border border-gray-300 bg-yellow-50 text-green-700"><?php echo $stats['OP_OK'] ?: '-'; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 bg-yellow-50 text-red-700"><?php echo $stats['OP_NG'] ?: '-'; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 bg-yellow-50 text-purple-600">
                                        <?php echo ($op_total > 0) ? $op_ratio.'%' : '-'; ?>
                                    </td>

                                    <td class="px-2 py-2 border border-gray-300 bg-blue-50 <?php echo $total_ratio_class; ?>">
                                        <?php echo ($stats['Total'] > 0) ? $total_ratio.'%' : '-'; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>

                            <tr class="total-row">
                                <td class="px-4 py-2 border border-gray-300 text-blue-900">Total</td>
                                <?php foreach ($clinch_categories as $key => $label): 
                                    $t = $clinch_totals[$key];
                                    
                                    // 計算總計的各項 Ratio
                                    $tm_ratio = ($t['Total'] > 0) ? round(($t['OK'] / $t['Total']) * 100, 1) : 0;
                                    $top_total = $t['OP_OK'] + $t['OP_NG'];
                                    $top_ratio = ($top_total > 0) ? round(($t['OP_OK'] / $top_total) * 100, 1) : 0;
                                    $ttotal_ratio = ($t['Total'] > 0) ? round((1 - ($t['OP_NG'] / $t['Total'])) * 100, 1) : 0;
                                ?>
                                    <td class="px-2 py-2 border border-gray-300 border-l-thick"><?php echo $t['OK']; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 text-red-600"><?php echo $t['NG']; ?></td>
                                    <td class="px-2 py-2 border border-gray-300"><?php echo $tm_ratio; ?>%</td>
                                    
                                    <td class="px-2 py-2 border border-gray-300 bg-yellow-100 text-green-800"><?php echo $t['OP_OK']; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 bg-yellow-100 text-red-800"><?php echo $t['OP_NG']; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 bg-yellow-100 text-purple-800"><?php echo $top_ratio; ?>%</td>
                                    
                                    <td class="px-2 py-2 border border-gray-300 bg-blue-100 text-blue-900"><?php echo $ttotal_ratio; ?>%</td>
                                <?php endforeach; ?>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-lg mb-10 overflow-hidden">
            <div class="bg-indigo-600 px-6 py-3 border-b border-indigo-700">
                <h2 class="text-xl font-bold text-white">組裝機 (Z1PMASM001)</h2>
            </div>
            
            <div class="p-6">
                <div class="chart-wrapper mb-8">
                    <canvas id="chartAsm"></canvas>
                </div>

                <div class="table-container">
                    <table class="min-w-full leading-normal border-collapse border border-gray-300">
                        <thead>
                            <tr class="bg-gray-100 text-gray-700 text-xs uppercase">
                                <th class="px-4 py-2 border border-gray-300 bg-gray-200" rowspan="2">Time</th>
                                <?php foreach ($asm_categories as $key => $label): ?>
                                    <th class="px-4 py-2 border border-gray-300" colspan="3"><?php echo $label; ?></th>
                                <?php endforeach; ?>
                            </tr>
                            <tr class="bg-gray-50 text-gray-600 text-xs">
                                <?php foreach ($asm_categories as $key => $label): ?>
                                    <th class="px-2 py-1 border border-gray-300 text-green-600">OK</th>
                                    <th class="px-2 py-1 border border-gray-300 text-red-500">NG</th>
                                    <th class="px-2 py-1 border border-gray-300 text-blue-600">Ratio</th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody class="text-sm">
                            <?php foreach ($hours as $h): 
                                $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
                            ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2 border border-gray-300 font-bold bg-gray-50"><?php echo $h_str . ":00"; ?></td>
                                <?php foreach ($asm_categories as $key => $label): 
                                    $stats = $asm_data[$key][$h_str];
                                    $ratio = ($stats['Total'] > 0) ? round(($stats['OK'] / $stats['Total']) * 100, 1) : 0;
                                    $ratio_class = ($ratio < 90 && $stats['Total'] > 0) ? 'text-red-600 font-bold' : 'text-gray-700';
                                ?>
                                    <td class="px-2 py-2 border border-gray-300"><?php echo $stats['OK'] ?: '-'; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 text-red-500"><?php echo $stats['NG'] ?: '-'; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 <?php echo $ratio_class; ?>">
                                        <?php echo ($stats['Total'] > 0) ? $ratio.'%' : '-'; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>

                            <tr class="total-row">
                                <td class="px-4 py-2 border border-gray-300 text-indigo-900">Total</td>
                                <?php foreach ($asm_categories as $key => $label): 
                                    $t = $asm_totals[$key];
                                    $tratio = ($t['Total'] > 0) ? round(($t['OK'] / $t['Total']) * 100, 1) : 0;
                                ?>
                                    <td class="px-2 py-2 border border-gray-300"><?php echo $t['OK']; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 text-red-600"><?php echo $t['NG']; ?></td>
                                    <td class="px-2 py-2 border border-gray-300 text-blue-900"><?php echo $tratio; ?>%</td>
                                <?php endforeach; ?>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>

    <script>
        const chartLabels = <?php echo json_encode($chart_labels); ?>;
        const commonOptions = {
            responsive: true,
            maintainAspectRatio: false,
            scales: { 
                y: { beginAtZero: true, max: 100, title: {display: true, text: 'Ratio (%)'} } 
            },
            plugins: {
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': ' + context.parsed.y + ' %';
                        }
                    }
                }
            }
        };

        // 1. ASM Chart
        const asmCtx = document.getElementById('chartAsm').getContext('2d');
        const asmDatasets = [];
        <?php 
        $colors = ['EL01_Module'=>['#60A5FA','#2563EB'], 'EL02_Module'=>['#818CF8','#4F46E5']];
        foreach ($asm_categories as $key => $label) {
            $ratio_arr = [];
            foreach ($hours as $h) {
                $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
                $s = $asm_data[$key][$h_str];
                $ratio_arr[] = ($s['Total'] > 0) ? round(($s['OK'] / $s['Total']) * 100, 1) : 0;
            }
            echo "asmDatasets.push({
                label: '{$label}',
                data: " . json_encode($ratio_arr) . ",
                backgroundColor: '{$colors[$key][0]}',
                borderColor: '{$colors[$key][1]}',
                borderWidth: 2,
                tension: 0.1,
                fill: false,
                type: 'line' 
            });";
        }
        ?>
        new Chart(asmCtx, {
            type: 'line', 
            data: { labels: chartLabels, datasets: asmDatasets },
            options: { ...commonOptions, plugins: { ...commonOptions.plugins, title: { display: true, text: 'Assembling Hourly Ratio' } } }
        });

        // 2. Clinch Chart (含 Total Ratio 線)
        const clinchCtx = document.getElementById('chartClinch').getContext('2d');
        const clinchDatasets = [];
        <?php 
        $colorsClinch = [
            'Clinch_01'=>['#34D399','#059669', '#3B82F6', '#1D4ED8'], // Machine Green, Total Blue
            'Clinch_02'=>['#FBBF24','#D97706', '#6366F1', '#4338CA']  // Machine Yellow, Total Indigo
        ];
        
        foreach ($clinch_categories as $key => $label) {
            $m_ratio_arr = [];
            $total_ratio_arr = [];
            
            foreach ($hours as $h) {
                $h_str = str_pad($h, 2, '0', STR_PAD_LEFT);
                $s = $clinch_data[$key][$h_str];
                
                // Machine Ratio
                $m_ratio_arr[] = ($s['Total'] > 0) ? round(($s['OK'] / $s['Total']) * 100, 1) : 0;
                // Total Ratio
                $total_ratio_arr[] = ($s['Total'] > 0) ? round((1 - ($s['OP_NG'] / $s['Total'])) * 100, 1) : 0;
            }
            
            // Machine Ratio (虛線 or 較淡)
            echo "clinchDatasets.push({
                label: '{$label} (Machine)',
                data: " . json_encode($m_ratio_arr) . ",
                backgroundColor: '{$colorsClinch[$key][0]}',
                borderColor: '{$colorsClinch[$key][1]}',
                borderWidth: 2,
                borderDash: [5, 5],
                tension: 0.1,
                fill: false,
                hidden: true
            });";
            
            // Total Ratio (實線 - 主要顯示)
            echo "clinchDatasets.push({
                label: '{$label} (Total)',
                data: " . json_encode($total_ratio_arr) . ",
                backgroundColor: '{$colorsClinch[$key][2]}',
                borderColor: '{$colorsClinch[$key][3]}',
                borderWidth: 3,
                tension: 0.1,
                fill: false
            });";
        }
        ?>
        new Chart(clinchCtx, {
            type: 'line',
            data: { labels: chartLabels, datasets: clinchDatasets },
            options: {
                ...commonOptions,
                plugins: { 
                    ...commonOptions.plugins, 
                    title: { display: true, text: 'Clinching: Machine vs Total Ratio' }
                }
            }
        });
        // === 新增：60秒自動更新與倒數計時邏輯 ===
        let timeLeft = 60;
        const countdownElement = document.getElementById('countdown');

        setInterval(function() {
            timeLeft--;
            if (countdownElement) {
                countdownElement.innerText = timeLeft;
            }
            
            // 當倒數到 0 時，重新整理頁面
            if (timeLeft <= 0) {
                // 為了保留使用者目前選擇的日期，我們使用 location.href 重新載入目前網址
                window.location.href = window.location.href;
            }
        }, 1000); 
        // ==========================================
    </script>
</body>
</html>