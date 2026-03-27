<?php
// move_report.php
// 修正版本 v25: 嚴格時間屏障！強制以 Move In (移入時間) 為起點，只抓取移入「之後」才發生的 Hold 紀錄

include '../batchapp/db.php';

// 取得日期，預設為今天
$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// 小時陣列 07~22
$hours = range(7, 22);

// 設定要查詢的機台 ID 列表
$eqp_ids = ['Z1PMCLH001', 'Z1PMASM001'];

// 初始化資料陣列
$data = [];

// 依站點和小時查詢產出數量
foreach ($eqp_ids as $eqp) {
    $data[$eqp] = [
        'Move_In' => [],
        'Production' => [], 
        'Un_Hold' => [],    
        'Pending' => [],
        'OffLine_Pending' => [], // <-- [新增] 離線待判定的陣列    
        'Chart_Production' => [],
        'Daily_Move_In_IDs' => [],
        'Daily_Accounted_IDs' => [], 
        'Missing_WIPs' => [] 
    ];

    foreach ($hours as $h) {
        $start_time = "$date $h:00:00";
        $end_time = "$date $h:59:59";

        // --- 1. 查詢 inspenction_report (純產出) ---
        // 邏輯：檢查該 Steel_ID 是否在移入之後有被 Pending (如果沒有移入紀錄，則保底使用檢驗時間作為起點)
        $sql1 = "SELECT DISTINCT i.Steel_ID as target_id 
                 FROM inspenction_report i
                 WHERE i.EQP_ID = ? 
                 AND i.Status02 = 'Steel' 
                 AND i.Inspenction_Reasult = 'OK'
                 AND DATE(i.Create_Time) = ?
                 AND i.Steel_ID <> '' 
                 AND NOT EXISTS (
                     SELECT 1 
                     FROM defect_logs d2 
                     WHERE d2.steel_id = i.Steel_ID 
                     AND d2.created_at >= IFNULL((
                         SELECT MIN(m.Create_Time) 
                         FROM move_report m 
                         WHERE m.WIP_ID = i.Steel_ID 
                         AND m.Report_Type01 = 'EQP_Movement' 
                         AND m.Report_Status01 = 'Move_In' 
                         AND DATE(m.Create_Time) = ?
                     ), i.Create_Time)
                     AND ((d2.action_type IS NULL OR TRIM(d2.action_type) = '') OR (d2.final_rejudge IS NULL OR TRIM(d2.final_rejudge) = ''))
                 )
                 GROUP BY i.Steel_ID
                 HAVING MIN(i.Create_Time) BETWEEN ? AND ?";
        
        $stmt1 = $conn->prepare($sql1);
        $cnt1 = 0;
        if ($stmt1) {
            // 需綁定 5 個參數
            $stmt1->bind_param('sssss', $eqp, $date, $date, $start_time, $end_time);
            $stmt1->execute();
            $result1 = $stmt1->get_result();
            while($row1 = $result1->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = $row1['target_id']; 
                $cnt1++;
            }
            $stmt1->close();
        }

        // 取得站點簡稱，對應 defect_logs 的 station_type 欄位
        $station_type = (strpos($eqp, 'CLH') !== false) ? 'CLH' : ((strpos($eqp, 'ASM') !== false) ? 'ASM' : '');

        // --- 2. 查詢 defect_logs (解 Hold 的數量) ---
        // 邏輯：完全不依賴 move_report 的 Move_In，直接從 defect_logs 查詢該時段內被解 Hold 的鋼捲
        $sql2 = "SELECT d.steel_id as target_id 
                 FROM defect_logs d
                 WHERE d.station_type = ? 
                 AND DATE(d.created_at) = ?
                 AND d.steel_id NOT IN (
                     SELECT Steel_ID 
                     FROM inspenction_report 
                     WHERE EQP_ID = ? AND Status02 = 'Steel' AND Inspenction_Reasult = 'OK' AND DATE(Create_Time) = ?
                 )
                 GROUP BY d.steel_id
                 HAVING SUM(CASE WHEN d.final_rejudge = 'Un-hold' THEN 1 ELSE 0 END) = COUNT(*)
                 AND COUNT(*) > 0
                 AND MIN(d.created_at) BETWEEN ? AND ?";

        $stmt2 = $conn->prepare($sql2);
        $cnt2 = 0;
        if ($stmt2) {
            // 綁定參數保持 6 個：$station_type(站點), $date(日期), $eqp(機台), $date(日期), $start_time(起), $end_time(迄)
            $stmt2->bind_param('ssssss', $station_type, $date, $eqp, $date, $start_time, $end_time);
            $stmt2->execute();
            $result2 = $stmt2->get_result();
            while($row2 = $result2->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = $row2['target_id']; 
                $cnt2++;
            }
            $stmt2->close();
        }

        // --- 3. 查詢 move_report (移入 Move_In 的數量) ---
        $sql3 = "SELECT DISTINCT WIP_ID as target_id 
                 FROM move_report 
                 WHERE EQP_ID = ? 
                 AND Report_Type01 = 'EQP_Movement' 
                 AND Report_Status01 = 'Move_In'
                 AND DATE(Create_Time) = ?
                 AND WIP_ID <> '' 
                 GROUP BY WIP_ID
                 HAVING MIN(Create_Time) BETWEEN ? AND ?";
                 
        $stmt3 = $conn->prepare($sql3);
        $cnt3 = 0;
        if ($stmt3) {
            $stmt3->bind_param('ssss', $eqp, $date, $start_time, $end_time);
            $stmt3->execute();
            $result3 = $stmt3->get_result();
            while($row3 = $result3->fetch_assoc()) {
                $data[$eqp]['Daily_Move_In_IDs'][] = $row3['target_id']; 
                $cnt3++;
            }
            $stmt3->close();
        }

        // --- 4. 查詢 defect_logs (待判定 Pending 的數量) ---
        // 邏輯：必須是移入「之後」才發生的 Pending
        $sql4 = "SELECT DISTINCT m.WIP_ID as target_id 
                 FROM move_report m
                 WHERE m.EQP_ID = ? 
                 AND m.Report_Type01 = 'EQP_Movement' 
                 AND m.Report_Status01 = 'Move_In'
                 AND DATE(m.Create_Time) = ?
                 AND EXISTS (
                     SELECT 1 
                     FROM defect_logs d2 
                     WHERE d2.Steel_ID = m.WIP_ID 
                     AND d2.created_at >= m.Create_Time
                     AND ((d2.action_type IS NULL OR TRIM(d2.action_type) = '') OR (d2.final_rejudge IS NULL OR TRIM(d2.final_rejudge) = ''))
                 )
                 GROUP BY m.WIP_ID
                 HAVING MIN(m.Create_Time) BETWEEN ? AND ?";
                 
        $stmt4 = $conn->prepare($sql4);
        $cnt4 = 0;
        if ($stmt4) {
            $stmt4->bind_param('ssss', $eqp, $date, $start_time, $end_time);
            $stmt4->execute();
            $result4 = $stmt4->get_result();
            while($row4 = $result4->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = $row4['target_id']; 
                $cnt4++;
            }
            $stmt4->close();
        }
        // --- 4.5 查詢 defect_logs (離線待判定 Off-Line Pending) ---
        // 邏輯：有待判定紀錄，但該鋼捲在今日 move_report 中沒有對應 EQP 的 Move_In 紀錄
        // 透過 EQP_ID 解析對應的站點簡稱 (例如 Z1PMCLH001 -> CLH)
        $station_type = (strpos($eqp, 'CLH') !== false) ? 'CLH' : ((strpos($eqp, 'ASM') !== false) ? 'ASM' : '');
        
        $sql_offline = "SELECT DISTINCT d.steel_id as target_id 
                 FROM defect_logs d
                 WHERE d.station_type = ? 
                 AND DATE(d.created_at) = ?
                 AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = ''))
                 AND NOT EXISTS (
                     SELECT 1 
                     FROM move_report m 
                     WHERE m.WIP_ID = d.steel_id 
                     AND m.EQP_ID = ? 
                     AND m.Report_Type01 = 'EQP_Movement' 
                     AND m.Report_Status01 = 'Move_In' 
                     AND DATE(m.Create_Time) = ?
                 )
                 GROUP BY d.steel_id
                 HAVING MIN(d.created_at) BETWEEN ? AND ?";
                 
        $stmt_offline = $conn->prepare($sql_offline);
        $cnt_offline = 0;
        if ($stmt_offline) {
            $stmt_offline->bind_param('ssssss', $station_type, $date, $eqp, $date, $start_time, $end_time);
            $stmt_offline->execute();
            $result_offline = $stmt_offline->get_result();
            while($row_offline = $result_offline->fetch_assoc()) {
                // 離線資料原本就沒移入，因此不放入 Daily_Accounted_IDs，避免影響 Missing WIP 邏輯
                $cnt_offline++;
            }
            $stmt_offline->close();
        }
        // --- 將結果存入對應陣列 ---
        $data[$eqp]['Production'][$h] = $cnt1;          
        $data[$eqp]['Un_Hold'][$h] = $cnt2;             
        $data[$eqp]['Pending'][$h] = $cnt4; 
        $data[$eqp]['OffLine_Pending'][$h] = $cnt_offline; // <-- [新增] 存入每小時統計            
        $data[$eqp]['Chart_Production'][$h] = $cnt1 + $cnt2; 
        $data[$eqp]['Move_In'][$h] = $cnt3;             
    }

    // --- 5. 抓出報廢 (Scrap) 的數量 ---
    // 邏輯：必須是移入「之後」才發生的 Scrap
    $sql5 = "SELECT DISTINCT m.WIP_ID as target_id 
             FROM move_report m
             WHERE m.EQP_ID = ? 
             AND m.Report_Type01 = 'EQP_Movement' 
             AND m.Report_Status01 = 'Move_In'
             AND DATE(m.Create_Time) = ?
             AND EXISTS (
                 SELECT 1 
                 FROM defect_logs d2 
                 WHERE d2.Steel_ID = m.WIP_ID 
                 AND d2.created_at >= m.Create_Time
                 AND d2.final_rejudge = 'Scrap'
             )";
    $stmt5 = $conn->prepare($sql5);
    if ($stmt5) {
        $stmt5->bind_param('ss', $eqp, $date);
        $stmt5->execute();
        $result5 = $stmt5->get_result();
        while($row5 = $result5->fetch_assoc()) {
            $data[$eqp]['Daily_Accounted_IDs'][] = $row5['target_id']; 
        }
        $stmt5->close();
    }

    // 計算 Missing WIP
    $unique_move_in = array_unique($data[$eqp]['Daily_Move_In_IDs']);
    $unique_accounted = array_unique($data[$eqp]['Daily_Accounted_IDs']);
    $missing_wips = array_diff($unique_move_in, $unique_accounted);
    $data[$eqp]['Missing_WIPs'] = array_values($missing_wips);
}

// 設定圖表基本顏色對應與主題色
$theme_map = [
    'Z1PMCLH001' => [
        'border_color' => 'border-blue-500',
        'title_color' => 'text-blue-800',
        'chart_color' => 'rgba(54, 162, 235, 1)'
    ],
    'Z1PMASM001' => [
        'border_color' => 'border-red-500',
        'title_color' => 'text-red-800',
        'chart_color' => 'rgba(255, 99, 132, 1)'
    ]
];

// 準備 JSON 格式資料，用於前端產生 Chart.js
$charts_config = [];

foreach ($data as $eqp => $categories) {
    $color = $theme_map[$eqp]['chart_color'];
    $bg_color = str_replace(', 1)', ', 0.1)', $color); 
    
    $charts_config[$eqp] = [
        [
            'label' => "移入 (Move In)",
            'data' => array_values($categories['Move_In']),
            'borderColor' => $color,
            'backgroundColor' => $bg_color,
            'borderDash' => [5, 5], 
            'fill' => false,
            'tension' => 0.1
        ],
        [
            'label' => "產出 (Production)",
            'data' => array_values($categories['Chart_Production']),
            'borderColor' => $color,
            'backgroundColor' => $bg_color,
            'fill' => true, 
            'tension' => 0.1
        ]
    ];
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>MOVE Report / 移動與產出報告</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <script src="../js/chart.js"></script>
</head>
<body class="bg-gray-100 p-6">

    <div class="max-w-7xl mx-auto">
        <h1 class="text-3xl font-extrabold mb-6 text-gray-800 flex items-center">
            <svg class="w-8 h-8 mr-3 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
            MOVE Report / 移入與產出分析報告
        </h1>

        <form method="get" class="mb-8 bg-white p-5 rounded-lg shadow border border-gray-200 flex items-center">
            <label for="date" class="mr-3 font-bold text-gray-700">查詢日期 (Date):</label>
            <input type="date" id="date" name="date" value="<?php echo htmlspecialchars($date); ?>" class="border border-gray-300 rounded-md px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
            <button type="submit" class="ml-4 bg-indigo-600 text-white font-bold px-6 py-2 rounded-md hover:bg-indigo-700 transition duration-150 shadow-sm">查詢 / Search</button>
        </form>

        <?php foreach ($data as $eqp => $categories): ?>
            <?php 
                $theme = $theme_map[$eqp]; 
                $total_in = array_sum($categories['Move_In']);
                $total_out = array_sum($categories['Production']);
                $total_unhold = array_sum($categories['Un_Hold']);
                $total_pending = array_sum($categories['Pending']);
                $total_offline_pending = array_sum($categories['OffLine_Pending']); // <-- [新增] 計算離線總計
            ?>
            <div class="mb-10 bg-white rounded-xl shadow-lg border-t-8 <?php echo $theme['border_color']; ?> overflow-hidden">
                
                <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 flex justify-between items-center">
                    <h2 class="text-2xl font-bold <?php echo $theme['title_color']; ?>">站點: <?php echo htmlspecialchars($eqp); ?></h2>
                    <div class="text-sm font-semibold text-gray-500 bg-white px-3 py-1 rounded-full border">
                        本日總計: 
                        <span class="text-gray-800">移入 <?php echo number_format($total_in); ?></span> / 
                        <span class="text-gray-800">產出 <?php echo number_format($total_out); ?></span> / 
                        <span class="text-red-500">待判定 <?php echo number_format($total_pending); ?></span> / 
                        <span class="text-purple-600">離線待判定 <?php echo number_format($total_offline_pending); ?></span> / <span class="text-green-600">解 Hold <?php echo number_format($total_unhold); ?></span>
                    </div>
                </div>

                <div class="p-6">
                    <div class="overflow-x-auto mb-4">
                        <table class="min-w-full border border-gray-300 text-sm">
                            <thead class="bg-gray-200 text-gray-700">
                                <tr>
                                    <th class="border px-3 py-2 whitespace-nowrap text-left w-32">類別 / Type</th>
                                    <?php foreach ($hours as $h): ?>
                                        <th class="border px-2 py-2 text-center w-12"><?php echo sprintf("%02d", $h); ?></th>
                                    <?php endforeach; ?>
                                    <th class="border px-3 py-2 bg-gray-300 text-right w-24">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="border px-3 py-3 text-left text-gray-600 font-medium bg-gray-50">移入 (Move In)</td>
                                    <?php foreach ($categories['Move_In'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-gray-800 font-semibold' : 'text-gray-300'; ?>">
                                            <?php echo $cnt; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-bold text-gray-800 bg-gray-100"><?php echo number_format($total_in); ?></td>
                                </tr>
                                
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="border px-3 py-3 text-left <?php echo $theme['title_color']; ?> font-bold bg-gray-50">產出 (Production)</td>
                                    <?php foreach ($categories['Production'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? $theme['title_color'] . ' font-bold text-base' : 'text-gray-300'; ?>">
                                            <?php echo $cnt; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold <?php echo $theme['title_color']; ?> bg-gray-100"><?php echo number_format($total_out); ?></td>
                                </tr>

                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="border px-3 py-3 text-left text-red-500 font-bold bg-gray-50">待判定 (Pending)</td>
                                    <?php foreach ($categories['Pending'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-red-500 font-bold text-base' : 'text-gray-300'; ?>">
                                            <?php echo $cnt; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-red-500 bg-gray-100"><?php echo number_format($total_pending); ?></td>
                                </tr>
                                
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="border px-3 py-3 text-left text-purple-600 font-bold bg-gray-50">離線待判定 (Off-Line)</td>
                                    <?php foreach ($categories['OffLine_Pending'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-purple-600 font-bold text-base' : 'text-gray-300'; ?>">
                                            <?php echo $cnt; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-purple-600 bg-gray-100"><?php echo number_format($total_offline_pending); ?></td>
                                </tr>
                                
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="border px-3 py-3 text-left text-green-600 font-bold bg-gray-50">解 Hold (Un-Hold)</td>
                                    <?php foreach ($categories['Un_Hold'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-green-600 font-bold text-base' : 'text-gray-300'; ?>">
                                            <?php echo $cnt; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-green-600 bg-gray-100"><?php echo number_format($total_unhold); ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($categories['Missing_WIPs'])): ?>
                        <div class="mb-6 p-4 bg-red-50 border-l-4 border-red-500 rounded-r-lg shadow-sm">
                            <h4 class="font-bold text-red-700 mb-3 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                Missing WIP Warning (有移入紀錄，但未產出 / 判定 / 報廢)
                                <span class="ml-2 bg-red-600 text-white px-2.5 py-0.5 rounded-full text-xs"><?php echo count($categories['Missing_WIPs']); ?> 片</span>
                            </h4>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach($categories['Missing_WIPs'] as $wip): ?>
                                    <span class="bg-white border border-red-300 text-red-600 px-3 py-1 rounded text-sm font-mono shadow-sm hover:bg-red-100 transition">
                                        <?php echo htmlspecialchars($wip); ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="mb-6 p-4 bg-green-50 border-l-4 border-green-500 rounded-r-lg shadow-sm">
                            <h4 class="font-bold text-green-700 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                All Move-In WIPs Accounted For (所有移入的鋼捲皆有明確下落)
                            </h4>
                        </div>
                    <?php endif; ?>

                    <div class="border border-gray-200 p-4 rounded-lg bg-gray-50/50">
                        <canvas id="chart_<?php echo $eqp; ?>" height="80"></canvas>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

    </div>

    <script>
        const chartsConfig = <?php echo json_encode($charts_config); ?>;
        const labels = <?php echo json_encode(array_map(fn($h)=>sprintf("%02d:00",$h), $hours)); ?>;

        for (const eqp in chartsConfig) {
            const ctx = document.getElementById('chart_' + eqp).getContext('2d');
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: chartsConfig[eqp]
                },
                options: {
                    responsive: true,
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    plugins: {
                        title: {
                            display: true,
                            text: eqp + ' - 每小時移入與總產出(含解Hold)趨勢',
                            font: { size: 15 }
                        },
                        legend: {
                            position: 'top',
                        },
                        tooltip: {
                            enabled: true
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: '數量 (Count)'
                            },
                            ticks: {
                                precision: 0
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: '時間 (Hour)'
                            }
                        }
                    }
                }
            });
        }
    </script>
</body>
</html>