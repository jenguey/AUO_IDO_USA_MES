<?php
// USA/report/material_anomaly_report.php
include '../batchapp/db.php'; 

// 預設查詢本週
$default_start = date('Y-m-d', strtotime('-7 days'));
$default_end = date('Y-m-d');

$start_date = $_GET['start_date'] ?? $default_start;
$end_date = $_GET['end_date'] ?? $default_end;
$search_type = $_GET['material_type'] ?? '';

// 組合 SQL
$sql = "SELECT record_date, material_type, used_qty, ng_qty 
        FROM material_anomaly_log 
        WHERE record_date BETWEEN ? AND ?";
$params = ["ss", $start_date, $end_date];

if ($search_type !== '') {
    $sql .= " AND material_type = ?";
    $params[0] .= "s";
    $params[] = $search_type;
}

$sql .= " ORDER BY record_date DESC, material_type ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param(...$params);
$stmt->execute();
$result = $stmt->get_result();

$report_data = [];
$total_used = 0;
$total_ng = 0;

// 用於圖表的資料結構
$chart_data = [];
$material_types = [];

while ($row = $result->fetch_assoc()) {
    // 核心邏輯：投入母數 = 已投入 + NG
    $total_base = $row['used_qty'] + $row['ng_qty'];
    
    // 計算不良率 (防呆：避免分母為0)
    $defect_rate = 0;
    if ($total_base > 0) {
        $defect_rate = round(($row['ng_qty'] / $total_base) * 100, 2);
    }

    $row['total_base'] = $total_base;
    $row['defect_rate'] = $defect_rate;
    
    $total_used += $row['used_qty'];
    $total_ng += $row['ng_qty'];
    
    $report_data[] = $row;

    // --- 彙整圖表資料 (依日期群組) ---
    $date = $row['record_date'];
    $mat = $row['material_type'];
    
    if (!isset($chart_data[$date])) {
        $chart_data[$date] = [
            'total_base' => 0,
            'total_ng' => 0,
            'materials' => []
        ];
    }
    
    $chart_data[$date]['total_base'] += $total_base;
    $chart_data[$date]['total_ng'] += $row['ng_qty'];
    
    // 獨立記錄每種材料的「良品(used)」與「異常(ng)」
    if (!isset($chart_data[$date]['materials'][$mat])) {
        $chart_data[$date]['materials'][$mat] = ['used' => 0, 'ng' => 0];
    }
    $chart_data[$date]['materials'][$mat]['used'] += $row['used_qty'];
    $chart_data[$date]['materials'][$mat]['ng'] += $row['ng_qty'];
    
    if (!in_array($mat, $material_types)) {
        $material_types[] = $mat;
    }
}

$stmt->close();

// 整理供 Chart.js 使用的陣列
ksort($chart_data); // 確保圖表 X 軸日期由舊到新排列
$chart_dates = [];

// 分別儲存各材料的良品、不良品、以及各自的不良率陣列供圖表使用
$chart_materials_used = [];
$chart_materials_ng = [];
$chart_materials_rate = []; // 新增：儲存各別材料的不良率

foreach ($chart_data as $date => $data) {
    $chart_dates[] = $date;
    
    foreach ($material_types as $mat) {
        $m_used = $data['materials'][$mat]['used'] ?? 0;
        $m_ng = $data['materials'][$mat]['ng'] ?? 0;
        $m_base = $m_used + $m_ng;
        
        // 計算該材料當日不良率
        $m_rate = $m_base > 0 ? round(($m_ng / $m_base) * 100, 2) : 0;

        $chart_materials_used[$mat][] = $m_used;
        $chart_materials_ng[$mat][] = $m_ng;
        $chart_materials_rate[$mat][] = $m_rate; // 存入陣列
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>來料異常統計報表 / Material Anomaly Report</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-gray-100 p-8">
    <div class="max-w-6xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        <h2 class="text-3xl font-bold mb-6 text-gray-800 text-center">來料異常統計報表 / Material Anomaly Report</h2>
        
        <form method="GET" action="" class="bg-gray-50 p-4 rounded-md mb-6 flex flex-wrap gap-4 items-end border">
            <div>
                <label class="block text-sm font-medium text-gray-700">開始日期 (Start Date)</label>
                <input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" class="mt-1 border rounded px-3 py-1.5">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">結束日期 (End Date)</label>
                <input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" class="mt-1 border rounded px-3 py-1.5">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">材料種類 (Type)</label>
                <select name="material_type" class="mt-1 border rounded px-3 py-1.5">
                    <option value="">全部 (All)</option>
                    <option value="Br (支架)" <?php echo $search_type === 'Br (支架)' ? 'selected' : ''; ?>>Br (支架)</option>
                    <option value="Sheet (浪板)" <?php echo $search_type === 'Sheet (浪板)' ? 'selected' : ''; ?>>Sheet (浪板)</option>
                    <option value="Module (模組)" <?php echo $search_type === 'Module (模組)' ? 'selected' : ''; ?>>Module (模組)</option>
                </select>
            </div>
            <div>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-6 rounded">
                    搜尋 (Search)
                </button>
            </div>
            <div class="ml-auto">
                <a href="material_anomaly_input.php" class="text-sm bg-green-500 hover:bg-green-600 text-white py-1.5 px-4 rounded inline-block">
                    + 每日資料 Key-in
                </a>
            </div>
        </form>

        <div class="grid grid-cols-3 gap-4 mb-6 text-center">
            <div class="bg-blue-50 p-4 rounded-lg border border-blue-100">
                <div class="text-sm text-gray-500">區間總投入 (良品)</div>
                <div class="text-2xl font-bold text-blue-700"><?php echo number_format($total_used); ?></div>
            </div>
            <div class="bg-red-50 p-4 rounded-lg border border-red-100">
                <div class="text-sm text-gray-500">區間總異常 (NG)</div>
                <div class="text-2xl font-bold text-red-600"><?php echo number_format($total_ng); ?></div>
            </div>
            <div class="bg-purple-50 p-4 rounded-lg border border-purple-100">
                <div class="text-sm text-gray-500">區間平均不良率</div>
                <div class="text-2xl font-bold text-purple-700">
                    <?php 
                        $grand_base = $total_used + $total_ng;
                        echo $grand_base > 0 ? round(($total_ng / $grand_base) * 100, 2) . '%' : '0%'; 
                    ?>
                </div>
            </div>
        </div>

        <div class="bg-white p-4 mb-6 border border-gray-200 rounded-lg shadow-sm">
            <canvas id="anomalyChart" height="100"></canvas>
        </div>

        <div class="overflow-x-auto shadow ring-1 ring-black ring-opacity-5 rounded-lg">
            <table class="min-w-full divide-y divide-gray-300">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-600 uppercase">日期 (Date)</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-600 uppercase">材料 (Material)</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-600 uppercase">已投入(良) (Used)</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-600 uppercase">異常 (NG)</th>
                        <th class="px-4 py-3 text-right text-xs font-bold text-gray-800 uppercase bg-yellow-50">投入母數 (Base)</th>
                        <th class="px-4 py-3 text-right text-xs font-bold text-gray-800 uppercase">不良率 (Defect %)</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (count($report_data) > 0): ?>
                        <?php foreach ($report_data as $row): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 text-sm text-gray-900"><?php echo htmlspecialchars($row['record_date']); ?></td>
                            <td class="px-4 py-3 text-sm font-medium text-indigo-600"><?php echo htmlspecialchars($row['material_type']); ?></td>
                            <td class="px-4 py-3 text-sm text-right text-gray-500"><?php echo number_format($row['used_qty']); ?></td>
                            <td class="px-4 py-3 text-sm text-right text-red-500 font-semibold"><?php echo number_format($row['ng_qty']); ?></td>
                            <td class="px-4 py-3 text-sm text-right font-bold bg-yellow-50/30"><?php echo number_format($row['total_base']); ?></td>
                            <td class="px-4 py-3 text-sm text-right font-bold <?php echo $row['defect_rate'] > 5 ? 'text-red-600' : 'text-green-600'; ?>">
                                <?php echo $row['defect_rate']; ?> %
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">此區間無異常紀錄。</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('anomalyChart').getContext('2d');
            
            // 接收 PHP 資料
            const labels = <?php echo json_encode($chart_dates); ?>;
            const materials = <?php echo json_encode($material_types); ?>;
            const materialsUsed = <?php echo json_encode($chart_materials_used); ?>;
            const materialsNg = <?php echo json_encode($chart_materials_ng); ?>;
            const materialsRate = <?php echo json_encode($chart_materials_rate); ?>;

            // 定義各材料專屬配色 (淺色為良品/基底，深色為NG及折線顏色)
            const colorPalette = [
                { used: 'rgba(59, 130, 246, 0.3)', ng: 'rgba(37, 99, 235, 1)', border: 'rgba(37, 99, 235, 1)' },   // Blue (Module等)
                { used: 'rgba(16, 185, 129, 0.3)', ng: 'rgba(5, 150, 105, 1)', border: 'rgba(5, 150, 105, 1)' },   // Green
                { used: 'rgba(245, 158, 11, 0.3)', ng: 'rgba(217, 119, 6, 1)', border: 'rgba(217, 119, 6, 1)' },   // Amber
                { used: 'rgba(239, 68, 68, 0.3)',  ng: 'rgba(220, 38, 38, 1)', border: 'rgba(220, 38, 38, 1)' }    // Red
            ];

            const datasets = [];

            // 依序建立各材料的「堆疊柱狀圖」與「不良率折線圖」
            materials.forEach((mat, index) => {
                const colorMap = colorPalette[index % colorPalette.length];
                
                // 1. 該材料的不良率 (折線圖)
                datasets.push({
                    type: 'line',
                    label: mat + ' (不良率 %)',
                    data: materialsRate[mat],
                    borderColor: colorMap.border, // 使用材料主色
                    backgroundColor: 'transparent',
                    borderWidth: 2,
                    pointBackgroundColor: colorMap.border,
                    pointRadius: 4,
                    yAxisID: 'y1',
                    tension: 0.3, 
                    order: 1 // 折線圖顯示在最上層
                });

                // 2. 長條圖下半段：良品數 (Used)
                datasets.push({
                    type: 'bar',
                    label: mat + ' (良品)',
                    data: materialsUsed[mat],
                    backgroundColor: colorMap.used,
                    borderColor: colorMap.border,
                    borderWidth: 1,
                    stack: mat, // 將同材料綁定在同一個堆疊柱狀圖
                    yAxisID: 'y',
                    order: 3
                });

                // 3. 長條圖上半段：異常數 (NG)
                datasets.push({
                    type: 'bar',
                    label: mat + ' (NG)',
                    data: materialsNg[mat],
                    backgroundColor: colorMap.ng,
                    borderColor: colorMap.border,
                    borderWidth: 1,
                    stack: mat, 
                    yAxisID: 'y',
                    order: 2 
                });
            });

            // 繪製圖表
            new Chart(ctx, {
                data: {
                    labels: labels,
                    datasets: datasets
                },
                options: {
                    responsive: true,
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                // 在 tooltip 顯示時，自動計算該材料的母數總和
                                footer: function(tooltipItems) {
                                    let totalText = [];
                                    let stacks = {};
                                    // 依據 tooltip 當下懸停的 stack (材料) 進行分組計算
                                    tooltipItems.forEach(item => {
                                        if (item.dataset.type === 'bar') {
                                            const stackName = item.dataset.stack;
                                            if (!stacks[stackName]) stacks[stackName] = 0;
                                            stacks[stackName] += item.parsed.y;
                                        }
                                    });
                                    // 將計算出的總母數加入 Tooltip 底部
                                    for (let stack in stacks) {
                                        if(stacks[stack] > 0) { 
                                            totalText.push('👉 ' + stack + ' 投入母數: ' + stacks[stack]);
                                        }
                                    }
                                    return totalText.join('\n');
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            stacked: true, // 啟用 X 軸堆疊 (不同 stack ID 會自動並排)
                        },
                        y: {
                            stacked: true, // 啟用 Y 軸堆疊 (同 stack ID 的良品與NG會上下相加)
                            type: 'linear',
                            display: true,
                            position: 'left',
                            title: {
                                display: true,
                                text: '數量 (Quantity)'
                            },
                            beginAtZero: true
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            title: {
                                display: true,
                                text: '各材料不良率 (%)'
                            },
                            beginAtZero: true,
                            grid: {
                                drawOnChartArea: false // 不重複畫網格線
                            }
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>