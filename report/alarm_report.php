<?php
// alarm_report.php
// 修正版本：適配 alarm_report 新資料表結構 (欄位 Report_Type01)

include '../batchapp/db.php';

// 取得日期，預設為今天
$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// 小時陣列 07~22
$hours = range(7, 22);

// EQP_ID 範例，可依實際調整
$eqp_ids = ['Z1PMCLH001','Z1PMASM001'];

// 初始化資料陣列
$data = [];

// 依站點和小時查詢 Alarm 數量
foreach ($eqp_ids as $eqp) {
    $data[$eqp] = [];
    foreach ($hours as $h) {
        $start_time = "$date $h:00:00";
        $end_time = "$date $h:59:59";

        // --- SQL 查詢修正 ---
        // 1. 資料表: alarm_report
        // 2. 條件: Report_Type01 = 'EQP_Alarm' (對應新欄位)
        // 3. 計數: EQP_ID (或任意非空欄位)
        $sql = "SELECT COUNT(EQP_ID) as cnt 
                FROM alarm_report 
                WHERE EQP_ID = ? 
                AND Report_Type01 = 'Alarm' 
                AND Create_Time BETWEEN ? AND ?";

        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            $stmt->bind_param('sss', $eqp, $start_time, $end_time);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $data[$eqp][$h] = $row['cnt'] ?? 0;
            $stmt->close();
        } else {
            error_log("SQL Prepare Failed: " . $conn->error);
            $data[$eqp][$h] = 0;
        }
    }
}

// JSON 格式資料，用於 Chart.js
$chart_data = [];
foreach ($eqp_ids as $eqp) {
    $chart_data[] = [
        'label' => $eqp,
        'data' => array_values($data[$eqp]),
        'borderColor' => 'rgba(239, 68, 68, 1)', // 使用紅色系 (Red-500) 代表警報
        'backgroundColor' => 'rgba(239, 68, 68, 0.2)',
        'fill' => false,
        'tension' => 0.1
    ];
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>Alarm Report / 報警報告</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <script src="/js/chart.js"></script>
</head>
<body class="bg-gray-100 p-6">

    <div class="max-w-6xl mx-auto bg-white p-6 rounded shadow">
        <h1 class="text-2xl font-bold mb-4 flex items-center text-red-700">
            <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            Alarm Report / 報警報告
        </h1>

        <form method="get" class="mb-6 bg-gray-50 p-4 rounded border">
            <label for="date" class="mr-2 font-medium">日期 / Date:</label>
            <input type="date" id="date" name="date" value="<?php echo htmlspecialchars($date); ?>" class="border rounded px-2 py-1 focus:ring focus:ring-red-300">
            <button type="submit" class="ml-2 bg-red-600 text-white px-4 py-1 rounded hover:bg-red-700 transition">查詢 / Search</button>
        </form>

        <div class="overflow-x-auto mb-8">
            <table class="min-w-full border border-gray-300 text-sm">
                <thead class="bg-gray-200 text-gray-700">
                    <tr>
                        <th class="border px-2 py-2 whitespace-nowrap">站點 / Site</th>
                        <?php foreach ($hours as $h): ?>
                            <th class="border px-2 py-2 text-center"><?php echo sprintf("%02d", $h); ?></th>
                        <?php endforeach; ?>
                        <th class="border px-2 py-2 bg-gray-300">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($data as $eqp => $values): 
                         $total = array_sum($values);
                    ?>
                        <tr class="hover:bg-gray-50">
                            <td class="border px-2 py-2 font-semibold text-red-800 bg-red-50 whitespace-nowrap"><?php echo htmlspecialchars($eqp); ?></td>
                            <?php foreach ($values as $cnt): ?>
                                <td class="border px-2 py-2 text-center <?php echo $cnt > 0 ? 'text-red-600 font-bold bg-red-50' : 'text-gray-300'; ?>">
                                    <?php echo $cnt; ?>
                                </td>
                            <?php endforeach; ?>
                            <td class="border px-2 py-2 text-center font-bold bg-gray-100"><?php echo number_format($total); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="mt-6 border p-4 rounded bg-white">
            <canvas id="alarmChart" height="100"></canvas>
        </div>
    </div>

    <script>
        const ctx = document.getElementById('alarmChart').getContext('2d');
        const alarmChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_map(fn($h)=>sprintf("%02d:00",$h), $hours)); ?>,
                datasets: <?php echo json_encode($chart_data); ?>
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
                        text: 'Hourly Alarm Count (EQP_Alarm) / 每小時報警數',
                        font: { size: 16 }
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
                            text: 'Count (times)'
                        },
                        ticks: {
                            precision: 0
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Hour (Time)'
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>