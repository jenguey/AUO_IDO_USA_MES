<?php
// machine_status_report.php
// 用於顯示 Assembling 和 Clinching 的 Real_Data 與 Hourly_Data_Report

include '../batchapp/db.php';

// 1. 接收日期參數 (預設今天)
$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// 2. 定義欄位映射 (Database Column Name => Display Header)
// Assembling 機台欄位
$cols_assem = [
    'Create_Time' => 'Time',
    'Run Time_(mins)' => 'Run Time (min)',
    'Stop Time_(mins)' => 'Stop Time (min)',
    'System Alarm count' => 'Sys Alarm',
    'Average cycle time /per module' => 'CT/Module',
    'Average cycle time /per steel' => 'CT/Steel',
    'Dispensing Amount' => 'Disp. Amt',
    'Dispensing Alarm count' => 'Disp. Alarm',
    'Dispensing Precision' => 'Disp. Precision',
    'Input Steel (count after passing Silicone station )' => 'In: Steel (Silicone)',
    'Input Module (count at module mounting )' => 'In: Module (Mount)',
    'NG Steel count (data from EL2 )' => 'NG Steel (EL2)',
    'NG Module count (data from EL1 )' => 'NG Module (EL1)',
    'NG Module count (data from EL2 )' => 'NG Module (EL2)'
];

// Clinching 機台欄位
$cols_clinch = [
    'Create_Time' => 'Time',
    'Run Time_(mins)' => 'Run Time (min)',
    'Stop Time_(mins)' => 'Stop Time (min)',
    'System Alarm count' => 'Sys Alarm',
    'Average cycle time /per bracket' => 'CT/Bracket',
    'Average cycle time /per steel' => 'CT/Steel',
    'Clinch Amount Right#1' => 'Clinch R#1',
    'Clinch Alarm count Right#1' => 'Alarm R#1',
    'Clinch Amount Left#2' => 'Clinch L#2',
    'Clinch Alarm count Left#2' => 'Alarm L#2',
    'Input Steel' => 'In: Steel',
    'Input Bracket' => 'In: Bracket',
    'OK Steel count' => 'OK Steel',
    'NG Steel count' => 'NG Steel',
    'NG Bracket count' => 'NG Bracket',
    'NG Clinch count_Right#1' => 'NG Clinch R#1',
    'NG Clinch count_Left#2' => 'NG Clinch L#2'
];

/**
 * 輔助函數：取得資料
 */
function fetchData($conn, $table, $reportType, $date, $isRealTime = false) {
    $data = [];
    $sql = "SELECT * FROM `$table` WHERE `Report_Type` = ?";
    
    if ($isRealTime) {
        // Real Data 取最新的一筆
        $sql .= " ORDER BY `Create_Time` DESC LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $reportType);
    } else {
        // Hourly Data 取選定日期的資料
        $start = "$date 00:00:00";
        $end = "$date 23:59:59";
        $sql .= " AND `Create_Time` BETWEEN ? AND ? ORDER BY `Create_Time` ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('sss', $reportType, $start, $end);
    }

    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        $stmt->close();
    }
    return $data;
}

/**
 * [新增功能] 輔助函數：計算加總
 * 排除 CT (Cycle Time) 和 Precision (精度) 欄位不進行相加
 */
function calculateTotals($data, $cols) {
    $sums = [];
    
    // 1. 初始化
    foreach ($cols as $key => $label) {
        if ($key === 'Create_Time') {
            $sums[$key] = 'Total'; // 第一欄顯示 Total
        } elseif (
            strpos($label, 'CT') !== false || 
            strpos($label, 'Precision') !== false
        ) {
            $sums[$key] = '-'; // 平均值或精度不適合相加
        } else {
            $sums[$key] = 0;   // 其他數值欄位初始化為 0
        }
    }

    // 2. 加總計算
    foreach ($data as $row) {
        foreach ($cols as $key => $label) {
            // 只有當初始值是數字時才進行加總 (排除 Total 和 -)
            if (is_numeric($sums[$key])) {
                $val = isset($row[$key]) ? $row[$key] : 0;
                $sums[$key] += (float)$val;
            }
        }
    }
    
    return $sums;
}

// 3. 獲取資料
// Assembling
$assem_real = fetchData($conn, 'hourly_data_assembliing', 'Real_Data', $date, true);
$assem_hourly = fetchData($conn, 'hourly_data_assembliing', 'Hourly_Data_Report', $date, false);

// Clinching
$clinch_real = fetchData($conn, 'hourly_data_clinch', 'Real_Data', $date, true);
$clinch_hourly = fetchData($conn, 'hourly_data_clinch', 'Hourly_Data_Report', $date, false);

// [新增] 計算加總資料
$assem_totals = calculateTotals($assem_hourly, $cols_assem);
$clinch_totals = calculateTotals($clinch_hourly, $cols_clinch);

/**
 * 輔助函數：決定數值顯示顏色
 */
function getValueColorClass($label) {
    // 轉小寫以利判斷
    $l = strtolower($label);
    
    // 紅色系：NG, Alarm, Stop
    if (strpos($l, 'ng') !== false || strpos($l, 'alarm') !== false || strpos($l, 'stop') !== false) {
        return 'text-red-600';
    }
    // 綠色系：OK, Run Time
    if (strpos($l, 'ok') !== false || strpos($l, 'run time') !== false) {
        return 'text-green-600';
    }
    // 預設深色
    return 'text-gray-800';
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>Machine Status Report</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <style>
        .table-wrapper {
            overflow-x: auto;
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
        }
        th, td {
            white-space: nowrap; 
        }
        /* [新增] Total 列的樣式增強 */
        tfoot tr {
            background-color: #e5e7eb; /* bg-gray-200 */
        }
        tfoot td {
            font-weight: bold;
            color: #1f2937; /* text-gray-800 */
        }
    </style>
</head>
<body class="bg-gray-100 p-6">

    <div class="max-w-7xl mx-auto">
        
        <div class="bg-white p-6 rounded shadow mb-6">
            <div class="flex flex-col md:flex-row justify-between items-center">
                <h1 class="text-2xl font-bold text-gray-800 flex items-center mb-4 md:mb-0">
                    <svg class="w-8 h-8 mr-2 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    Machine Status Report / 機台狀態報表
                </h1>
                
                <form method="get" class="flex items-center bg-gray-50 p-3 rounded border">
                    <label for="date" class="mr-3 font-medium text-gray-700">查詢日期:</label>
                    <input type="date" id="date" name="date" value="<?php echo htmlspecialchars($date); ?>" class="border rounded px-3 py-1 focus:ring focus:ring-indigo-300">
                    <button type="submit" class="ml-3 bg-indigo-600 text-white px-5 py-1.5 rounded hover:bg-indigo-700 transition shadow">查詢</button>
                </form>
            </div>
        </div>

        <div class="bg-white p-6 rounded shadow border-t-4 border-pink-500 mb-8">
            <h2 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                <span class="bg-pink-100 text-pink-800 py-1 px-3 rounded text-sm mr-2">Z1PMCLH001</span>
                Clinching Process (鉚合)
            </h2>

            <?php if (!empty($clinch_real)): 
                $curr = $clinch_real[0]; 
            ?>
            <div class="mb-6 bg-gradient-to-r from-pink-50 to-white border border-pink-200 rounded p-4">
                <div class="flex justify-between items-center mb-2">
                    <h3 class="font-bold text-pink-700 text-sm uppercase tracking-wide">Current Status (Real Data)</h3>
                    <span class="text-xs text-gray-500">Last Upd: <?php echo isset($curr['Create_Time']) ? $curr['Create_Time'] : '--'; ?></span>
                </div>
                
                <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4 text-sm">
                    <?php foreach ($cols_clinch as $key => $label): 
                        // 跳過 Time 欄位，因為右上角已經有 Last Upd
                        if ($key === 'Create_Time') continue;
                        
                        $val = isset($curr[$key]) ? $curr[$key] : 0;
                        $colorClass = getValueColorClass($label);
                    ?>
                    <div class="bg-white p-2 rounded shadow-sm border">
                        <span class="block text-gray-500 text-xs truncate" title="<?php echo $label; ?>"><?php echo $label; ?></span>
                        <span class="font-bold text-lg <?php echo $colorClass; ?>">
                            <?php echo htmlspecialchars($val); ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php else: ?>
                <div class="mb-6 text-gray-500 text-sm italic">No Real Data Found.</div>
            <?php endif; ?>

            <div class="table-wrapper">
                <table class="min-w-full text-sm text-left">
                    <thead class="bg-gray-100 text-gray-700 font-medium">
                        <tr>
                            <?php foreach ($cols_clinch as $key => $label): ?>
                                <th class="px-3 py-2 border-b border-r last:border-r-0"><?php echo $label; ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (count($clinch_hourly) > 0): ?>
                            <?php foreach ($clinch_hourly as $row): ?>
                                <tr class="hover:bg-gray-50 transition">
                                    <?php foreach ($cols_clinch as $key => $label): 
                                        $val = isset($row[$key]) ? $row[$key] : '';
                                        if ($key === 'Create_Time') $val = substr($val, 11, 5);
                                    ?>
                                        <td class="px-3 py-2 border-r last:border-r-0 <?php echo ($key == 'Create_Time') ? 'bg-gray-50 font-semibold' : ''; ?>">
                                            <?php echo htmlspecialchars($val); ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo count($cols_clinch); ?>" class="px-4 py-8 text-center text-gray-400">
                                    此日期無 Hourly Data 紀錄
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    
                    <tfoot class="border-t-2 border-gray-300">
                        <tr>
                            <?php if (count($clinch_hourly) > 0): ?>
                                <?php foreach ($cols_clinch as $key => $label): ?>
                                    <td class="px-3 py-2 border-r last:border-r-0 border-gray-300">
                                        <?php echo htmlspecialchars($clinch_totals[$key]); ?>
                                    </td>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        

        <div class="bg-white p-6 rounded shadow mb-8 border-t-4 border-blue-500">
            <h2 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                <span class="bg-blue-100 text-blue-800 py-1 px-3 rounded text-sm mr-2">Z1PMASM001</span>
                Assembling Process (組裝)
            </h2>

            <?php if (!empty($assem_real)): 
                $curr = $assem_real[0]; 
            ?>
            <div class="mb-6 bg-gradient-to-r from-blue-50 to-white border border-blue-200 rounded p-4">
                <div class="flex justify-between items-center mb-2">
                    <h3 class="font-bold text-blue-700 text-sm uppercase tracking-wide">Current Status (Real Data)</h3>
                    <span class="text-xs text-gray-500">Last Upd: <?php echo isset($curr['Create_Time']) ? $curr['Create_Time'] : '--'; ?></span>
                </div>
                
                <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4 text-sm">
                    <?php foreach ($cols_assem as $key => $label): 
                        // 跳過 Time 欄位
                        if ($key === 'Create_Time') continue;
                        
                        $val = isset($curr[$key]) ? $curr[$key] : 0;
                        $colorClass = getValueColorClass($label);
                    ?>
                    <div class="bg-white p-2 rounded shadow-sm border">
                        <span class="block text-gray-500 text-xs truncate" title="<?php echo $label; ?>"><?php echo $label; ?></span>
                        <span class="font-bold text-lg <?php echo $colorClass; ?>">
                            <?php echo htmlspecialchars($val); ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php else: ?>
                <div class="mb-6 text-gray-500 text-sm italic">No Real Data Found.</div>
            <?php endif; ?>

            <div class="table-wrapper">
                <table class="min-w-full text-sm text-left">
                    <thead class="bg-gray-100 text-gray-700 font-medium">
                        <tr>
                            <?php foreach ($cols_assem as $key => $label): ?>
                                <th class="px-3 py-2 border-b border-r last:border-r-0"><?php echo $label; ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (count($assem_hourly) > 0): ?>
                            <?php foreach ($assem_hourly as $row): ?>
                                <tr class="hover:bg-gray-50 transition">
                                    <?php foreach ($cols_assem as $key => $label): 
                                        $val = isset($row[$key]) ? $row[$key] : '';
                                        if ($key === 'Create_Time') $val = substr($val, 11, 5); 
                                    ?>
                                        <td class="px-3 py-2 border-r last:border-r-0 <?php echo ($key == 'Create_Time') ? 'bg-gray-50 font-semibold' : ''; ?>">
                                            <?php echo htmlspecialchars($val); ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo count($cols_assem); ?>" class="px-4 py-8 text-center text-gray-400">
                                    此日期無 Hourly Data 紀錄
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>

                    <tfoot class="border-t-2 border-gray-300">
                        <tr>
                            <?php if (count($assem_hourly) > 0): ?>
                                <?php foreach ($cols_assem as $key => $label): ?>
                                    <td class="px-3 py-2 border-r last:border-r-0 border-gray-300">
                                        <?php echo htmlspecialchars($assem_totals[$key]); ?>
                                    </td>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

    </div>

</body>
</html>