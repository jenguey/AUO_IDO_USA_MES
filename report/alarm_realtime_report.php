<?php
// alarm_realtime_report_v9.php
// 終極整合版：日期區間、兩台設備獨立統計、清除重設、實時監控補回

// 1. 錯誤處理 (開發除錯用，穩定後可註解掉)
ini_set('display_errors', 1);
error_reporting(E_ALL);

include '../batchapp/db.php';

// ==========================================================
// 2. 參數與初始化 (日期區間)
// ==========================================================
$today = date('Y-m-d');
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : $today;
$end_date   = isset($_GET['end_date']) ? $_GET['end_date'] : $today;

// 確保結束日期不小於開始日期
if ($end_date < $start_date) { $end_date = $start_date; }

$hours = range(7, 22);
$eqp_ids = ['Z1PMCLH001', 'Z1PMASM001']; 
$colors = ['rgba(239, 68, 68, 1)', 'rgba(59, 130, 246, 1)'];
$bg_colors = ['rgba(239, 68, 68, 0.2)', 'rgba(59, 130, 246, 0.2)'];

// ==========================================================
// 3. 獲取 Mapping 表 (用於解析位元描述)
// ==========================================================
$mappings = ['Alarm' => [], 'Warning' => []];
$sql_map = "SELECT * FROM alarm_mapping";
$result_map = $conn->query($sql_map);
if ($result_map) {
    while ($row = $result_map->fetch_assoc()) {
        $g = $row['alarm_group']; $b = $row['alarm_bit'];
        $desc = !empty($row['description_zh']) ? $row['description_zh'] : $row['description_en'];
        if (empty($desc)) continue;
        $type_key = (stripos($desc, 'Warning') !== false) ? 'Warning' : 'Alarm';
        $mappings[$type_key][$g][$b] = $desc;
    }
}

// ==========================================================
// 4. 歷史區間統計 (每小時累計數量)
// ==========================================================
$stats_data = [];
$chart_data = [];

foreach ($eqp_ids as $eqp) {
    $stats_data[$eqp] = [];
    foreach ($hours as $h) {
        $sql_h = "SELECT COUNT(EQP_ID) as cnt FROM alarm_report 
                WHERE EQP_ID = ? 
                AND Report_Type01 = 'Alarm' 
                AND Create_Time >= ? 
                AND Create_Time <= ?
                AND HOUR(Create_Time) = ?";
        
        $stmt_h = $conn->prepare($sql_h);
        if ($stmt_h) {
            $f_start = $start_date . " 00:00:00";
            $f_end = $end_date . " 23:59:59";
            $stmt_h->bind_param('sssi', $eqp, $f_start, $f_end, $h);
            $stmt_h->execute();
            $row_h = $stmt_h->get_result()->fetch_assoc();
            $stats_data[$eqp][$h] = (int)($row_h['cnt'] ?? 0);
            $stmt_h->close();
        } else {
            $stats_data[$eqp][$h] = 0;
        }
    }
}

// 封裝 Chart.js 資料
foreach ($eqp_ids as $index => $eqp) {
    $chart_data[] = [
        'label' => $eqp,
        'data' => array_values($stats_data[$eqp]),
        'borderColor' => $colors[$index % count($colors)],
        'backgroundColor' => $bg_colors[$index % count($bg_colors)],
        'fill' => false,
        'tension' => 0.1
    ];
}

// ==========================================================
// 5. 獨立設備 Top 10 統計 (區間累計)
// ==========================================================
$eqp_top_alarms = [];
foreach ($eqp_ids as $id) { $eqp_top_alarms[$id] = []; }

$sql_top = "SELECT EQP_ID, Report_Type01, Data_01, Data_02, Data_03, Data_04, Data_05, Data_06, Data_07, Data_08, 
                   Data_09, Data_10, Data_11, Data_12, Data_13, Data_14, Data_15, Data_16 
            FROM alarm_report 
            WHERE Create_Time >= ? AND Create_Time <= ? 
            AND EQP_ID IN ('" . implode("','", $eqp_ids) . "')";

$stmt_t = $conn->prepare($sql_top);
if ($stmt_t) {
    $f_start = $start_date . " 00:00:00";
    $f_end = $end_date . " 23:59:59";
    $stmt_t->bind_param('ss', $f_start, $f_end);
    $stmt_t->execute();
    $res_t = $stmt_t->get_result();

    while ($row = $res_t->fetch_assoc()) {
        $id = $row['EQP_ID'];
        $type = $row['Report_Type01'];
        if (!isset($mappings[$type])) continue;
        
        for ($i = 1; $i <= 16; $i++) {
            $col = sprintf("Data_%02d", $i);
            $val = intval($row[$col] ?? 0);
            if ($val == 0) continue;
            $bin_rev = strrev(decbin($val));
            for ($b = 0; $b < strlen($bin_rev); $b++) {
                if ($bin_rev[$b] === '1') {
                    $bit = $b + 1;
                    $desc = $mappings[$type][$i][$bit] ?? "G{$i}-B{$bit}";
                    $key = "[$type] " . $desc;
                    $eqp_top_alarms[$id][$key] = ($eqp_top_alarms[$id][$key] ?? 0) + 1;
                }
            }
        }
    }
    $stmt_t->close();
}

foreach ($eqp_ids as $id) {
    if (!empty($eqp_top_alarms[$id])) {
        arsort($eqp_top_alarms[$id]);
        $eqp_top_alarms[$id] = array_slice($eqp_top_alarms[$id], 0, 10);
    }
}

// ==========================================================
// 6. 實時監控資料 (補回，不受日期篩選影響)
// ==========================================================
$sql_real = "SELECT * FROM alarm_report WHERE Report_Type02 = 'real' ORDER BY Create_Time DESC LIMIT 50"; 
$result_real = $conn->query($sql_real);
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alarm Full Analysis</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <script src="/js/chart.js"></script>
    <style>
        .bit-badge { display: inline-block; padding: 2px 8px; margin: 2px; border-radius: 4px; font-size: 0.85rem; }
        .bit-alarm { background-color: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .bit-warning { background-color: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
    </style>
</head>
<body class="bg-gray-100 p-4 md:p-6 font-sans">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <div class="bg-white p-6 rounded shadow flex flex-col lg:flex-row justify-between items-center">
            <h1 class="text-2xl font-bold text-gray-800 flex items-center mb-4 lg:mb-0">
                <svg class="w-8 h-8 mr-3 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                Alarm Report / 報警統計分析
            </h1>
            <form id="searchForm" method="get" class="flex flex-wrap items-center gap-3 bg-gray-50 p-3 rounded border">
                <div class="flex items-center">
                    <label class="text-sm font-medium text-gray-600 mr-2">From:</label>
                    <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" class="border rounded px-2 py-1 text-sm">
                </div>
                <div class="flex items-center">
                    <label class="text-sm font-medium text-gray-600 mr-2">To:</label>
                    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" class="border rounded px-2 py-1 text-sm">
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="bg-red-600 text-white px-6 py-1 rounded text-sm hover:bg-red-700 transition">查詢</button>
                    <button type="button" onclick="clearDates()" class="bg-gray-400 text-white px-4 py-1 rounded text-sm hover:bg-gray-500 transition">清除重設</button>
                </div>
            </form>
        </div>

        <div class="bg-white p-6 rounded shadow">
            <h2 class="text-lg font-bold text-gray-700 mb-4 border-l-4 border-red-500 pl-3">Hourly Analysis (區間累計)</h2>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 overflow-x-auto">
                    <table class="min-w-full border border-gray-300 text-sm text-center">
                        <thead class="bg-gray-200">
                            <tr>
                                <th class="border px-2 py-3 text-left">Site</th>
                                <?php foreach ($hours as $h): ?><th><?php echo sprintf("%02d", $h); ?></th><?php endforeach; ?>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $idx=0; foreach ($stats_data as $eqp => $values): 
                                $is_blue = ($idx++ % 2 !== 0);
                            ?>
                                <tr>
                                    <td class="border px-2 py-3 font-semibold text-left <?php echo $is_blue?'bg-blue-50 text-blue-800':'bg-red-50 text-red-800'; ?>"><?php echo $eqp; ?></td>
                                    <?php foreach ($values as $cnt): ?>
                                        <td class="border px-2 py-3 <?php echo $cnt>0?($is_blue?'text-blue-600 font-bold bg-blue-50':'text-red-600 font-bold bg-red-50'):'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-2 py-3 font-bold bg-gray-100"><?php echo array_sum($values); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="relative h-64"><canvas id="alarmChart"></canvas></div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <?php foreach ($eqp_ids as $index => $id): 
                $accent = ($index===0)?'border-red-500':'border-blue-500';
                $bar = ($index===0)?'bg-red-500':'bg-blue-600';
            ?>
            <div class="bg-white p-6 rounded shadow">
                <h2 class="text-lg font-bold text-gray-700 mb-4 border-l-4 <?php echo $accent; ?> pl-3">Top 10: <?php echo $id; ?></h2>
                <div class="space-y-4">
                    <?php if (empty($eqp_top_alarms[$id])): ?>
                        <p class="text-gray-400 text-center py-10 italic">該區間無報警資料</p>
                    <?php else: 
                        $max_val = max($eqp_top_alarms[$id]) ?: 1;
                        foreach ($eqp_top_alarms[$id] as $desc => $count): 
                            $percent = ($count / $max_val) * 100;
                    ?>
                        <div>
                            <div class="flex justify-between text-xs mb-1">
                                <span class="truncate pr-4" title="<?php echo htmlspecialchars($desc); ?>"><?php echo htmlspecialchars($desc); ?></span>
                                <span class="font-bold"><?php echo $count; ?>次</span>
                            </div>
                            <div class="w-full bg-gray-100 rounded-full h-1.5">
                                <div class="<?php echo $bar; ?> h-1.5 rounded-full" style="width: <?php echo $percent; ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="bg-white p-6 rounded shadow">
            <h2 class="text-lg font-bold text-gray-800 mb-4 flex items-center">
                <span class="w-3 h-3 rounded-full bg-green-500 mr-2 animate-pulse"></span>
                Real-time Monitor / 實時監控 (最新 50 筆)
            </h2>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-medium text-gray-500">Time / EQP</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-500">Type</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-500">Message Details</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if ($result_real && $result_real->num_rows > 0): while($row = $result_real->fetch_assoc()): 
                            $is_w = ($row['Report_Type01'] == 'Warning');
                            $badge = $is_w ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800';
                        ?>
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-4 py-3">
                                    <div class="font-bold"><?php echo $row['EQP_ID']; ?></div>
                                    <div class="text-xs text-gray-400"><?php echo $row['Create_Time']; ?></div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 text-xs font-semibold rounded-full <?php echo $badge; ?>">
                                        <?php echo $row['Report_Type01']; ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <?php
                                    for ($i = 1; $i <= 16; $i++) {
                                        $val = intval($row["Data_".sprintf("%02d",$i)] ?? 0);
                                        if ($val == 0) continue;
                                        $bin = strrev(decbin($val));
                                        for ($b = 0; $b < strlen($bin); $b++) {
                                            if ($bin[$b] === '1') {
                                                $bit = $b + 1;
                                                $desc = $mappings[$row['Report_Type01']][$i][$bit] ?? "G{$i}-B{$bit}";
                                                echo "<span class='bit-badge ".($is_w?'bit-warning':'bit-alarm')."'>$desc</span>";
                                            }
                                        }
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endwhile; else: ?>
                            <tr><td colspan="3" class="px-6 py-10 text-center text-gray-400 italic">No Real-time Data Found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <script>
        // 清除日期與導回
        function clearDates() {
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('start_date').value = today;
            document.getElementById('end_date').value = today;
            window.location.href = window.location.pathname;
        }

        // 圖表繪製
        const chartData = <?php echo json_encode($chart_data); ?>;
        if (chartData && chartData.length > 0) {
            const ctx = document.getElementById('alarmChart').getContext('2d');
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode(array_map(fn($h)=>sprintf("%02d:00",$h), $hours)); ?>,
                    datasets: chartData
                },
                options: { 
                    responsive: true, 
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false }
                }
            });
        }
    </script>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>