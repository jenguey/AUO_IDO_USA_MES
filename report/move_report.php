<?php
// move_report.php
// 修正版本 v36: In-Line Issue 新增「產出內/僅移入」子分類，並整合 7.C (產出內解 Hold) 邏輯

// 開啟錯誤顯示 (測試正常後可註解掉)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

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
    // 針對每個機台初始化所有陣列 (包含 7C)
    $data[$eqp] = [
        'Move_In' => [],
        'Production' => [], 
        'Pending_3A' => [], 
        'Pending_3B' => [], 
        'Scrap_4A' => [], 
        'Scrap_4B' => [], 
        'Off_Line_Pending' => [], 
        'Off_Line_Scrap' => [], 
        'Un_Hold_7A' => [], 
        'Un_Hold_7B' => [], 
        'Un_Hold_7C' => [], // 新增：產出內解 Hold
        'Chart_Production' => [],
        'Daily_Move_In_IDs' => [],
        'Daily_Accounted_IDs' => [], 
        'Missing_WIPs' => [] 
    ];

    $station_type = ($eqp == 'Z1PMCLH001') ? 'CLH' : (($eqp == 'Z1PMASM001') ? 'ASM' : '');

    // 定義全日時間範圍
    $day_start = "$date 00:00:00";
    $day_end   = "$date 23:59:59";

    foreach ($hours as $h) {
        $start_time = "$date " . sprintf("%02d", $h) . ":00:00";
        $end_time = "$date " . sprintf("%02d", $h) . ":59:59";

        // ==========================================
        // 1. 移入 (Move In)
        // ==========================================
        $sql1 = "SELECT WIP_ID as target_id 
                 FROM move_report 
                 WHERE EQP_ID = ? AND Report_Type01 = 'EQP_Movement' AND Report_Status01 = 'Move_In'
                 AND WIP_ID IS NOT NULL AND TRIM(WIP_ID) != '' 
                 AND WIP_ID NOT LIKE '%TT%'
                 AND Create_Time >= ? AND Create_Time <= ?
                 GROUP BY WIP_ID HAVING MIN(Create_Time) >= ? AND MIN(Create_Time) <= ?";
        $stmt1 = $conn->prepare($sql1);
        $cnt1 = 0;
        if ($stmt1) {
            $stmt1->bind_param('sssss', $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt1->execute();
            $result1 = $stmt1->get_result();
            while($row1 = $result1->fetch_assoc()) {
                $data[$eqp]['Daily_Move_In_IDs'][] = strtoupper(trim($row1['target_id'])); 
                $cnt1++;
            }
            $stmt1->close();
        }

        // ==========================================
        // 2. 產出 (Production) - 僅撈取 inspenction_report
        // ==========================================
        $sql2 = "SELECT Steel_ID as target_id 
                 FROM inspenction_report 
                 WHERE EQP_ID = ? AND Status02 = 'Steel' 
                 AND Steel_ID IS NOT NULL AND TRIM(Steel_ID) != '' 
                 AND Steel_ID NOT LIKE '%TT%'
                 AND Create_Time >= ? AND Create_Time <= ?
                 GROUP BY Steel_ID HAVING MAX(Create_Time) >= ? AND MAX(Create_Time) <= ?";
        $stmt2 = $conn->prepare($sql2);
        $cnt2 = 0;
        if ($stmt2) {
            $stmt2->bind_param('sssss', $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt2->execute();
            $result2 = $stmt2->get_result();
            while($row2 = $result2->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row2['target_id'])); 
                $cnt2++;
            }
            $stmt2->close();
        }

        // ==========================================
        // 3.A IN_Line待判定 (在產出裡面)
        // ==========================================
        $sql3A = "SELECT d.steel_id as target_id 
                  FROM defect_logs d
                  WHERE d.station_type = ? 
                  AND d.steel_id NOT LIKE '%TT%'
                  AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = ''))
                  AND d.created_at >= ? AND d.created_at <= ?
                  AND EXISTS (
                      SELECT 1 FROM inspenction_report i
                      WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?
                  )
                  GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?";
        $stmt3A = $conn->prepare($sql3A);
        $cnt3A = 0;
        if ($stmt3A) {
            $stmt3A->bind_param('ssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt3A->execute();
            $result3A = $stmt3A->get_result();
            while($row3A = $result3A->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row3A['target_id'])); 
                $cnt3A++;
            }
            $stmt3A->close();
        }

        // ==========================================
        // 3.B IN_Line待判定 (不在產出內，但在移入內)
        // ==========================================
        $sql3B = "SELECT d.steel_id as target_id 
                  FROM defect_logs d
                  WHERE d.station_type = ? 
                  AND d.steel_id NOT LIKE '%TT%'
                  AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = ''))
                  AND d.created_at >= ? AND d.created_at <= ?
                  AND NOT EXISTS (
                      SELECT 1 FROM inspenction_report i
                      WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?
                  )
                  AND EXISTS (
                      SELECT 1 FROM move_report m
                      WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?
                  )
                  GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?";
        $stmt3B = $conn->prepare($sql3B);
        $cnt3B = 0;
        if ($stmt3B) {
            $stmt3B->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt3B->execute();
            $result3B = $stmt3B->get_result();
            while($row3B = $result3B->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row3B['target_id'])); 
                $cnt3B++;
            }
            $stmt3B->close();
        }

        // ==========================================
        // 4.A IN_Line報廢 (在產出裡面)
        // ==========================================
        $sql4A = "SELECT d.steel_id as target_id 
                  FROM defect_logs d
                  WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap'
                  AND d.created_at >= ? AND d.created_at <= ?
                  AND EXISTS (
                      SELECT 1 FROM inspenction_report i
                      WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?
                  )
                  GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?";
        $stmt4A = $conn->prepare($sql4A);
        $cnt4A = 0;
        if ($stmt4A) {
            $stmt4A->bind_param('ssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt4A->execute();
            $result4A = $stmt4A->get_result();
            while($row4A = $result4A->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row4A['target_id'])); 
                $cnt4A++;
            }
            $stmt4A->close();
        }

        // ==========================================
        // 4.B IN_Line報廢 (不在產出內，但在移入內)
        // ==========================================
        $sql4B = "SELECT d.steel_id as target_id 
                  FROM defect_logs d
                  WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap'
                  AND d.created_at >= ? AND d.created_at <= ?
                  AND NOT EXISTS (
                      SELECT 1 FROM inspenction_report i
                      WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?
                  )
                  AND EXISTS (
                      SELECT 1 FROM move_report m
                      WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?
                  )
                  GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?";
        $stmt4B = $conn->prepare($sql4B);
        $cnt4B = 0;
        if ($stmt4B) {
            $stmt4B->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt4B->execute();
            $result4B = $stmt4B->get_result();
            while($row4B = $result4B->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row4B['target_id'])); 
                $cnt4B++;
            }
            $stmt4B->close();
        }

        // ==========================================
        // 5. 離線待判定 (Off-Line) -> 不在產出也不在移入，移入數量+1
        // ==========================================
        $sql5 = "SELECT d.steel_id as target_id 
                 FROM defect_logs d
                 WHERE d.station_type = ? 
                 AND d.steel_id NOT LIKE '%TT%'
                 AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = ''))
                 AND d.created_at >= ? AND d.created_at <= ?
                 AND NOT EXISTS (
                     SELECT 1 FROM inspenction_report i
                     WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?
                 )
                 AND NOT EXISTS (
                     SELECT 1 FROM move_report m
                     WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?
                 )
                 GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?";
        $stmt5 = $conn->prepare($sql5);
        $cnt5_offline = 0;
        if ($stmt5) {
            $stmt5->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt5->execute();
            $result5 = $stmt5->get_result();
            while($row5 = $result5->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row5['target_id'])); 
                $cnt5_offline++;
            }
            $stmt5->close();
        }

        // ==========================================
        // 6. 離線報廢 (Off-Line Scrap) -> 不在產出也不在移入，移入數量+1
        // ==========================================
        $sql6 = "SELECT d.steel_id as target_id 
                 FROM defect_logs d
                 WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap'
                 AND d.created_at >= ? AND d.created_at <= ?
                 AND NOT EXISTS (
                     SELECT 1 FROM inspenction_report i
                     WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?
                 )
                 AND NOT EXISTS (
                     SELECT 1 FROM move_report m
                     WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?
                 )
                 GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?";
        $stmt6 = $conn->prepare($sql6);
        $cnt6_offline_scrap = 0;
        if ($stmt6) {
            $stmt6->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt6->execute();
            $result6 = $stmt6->get_result();
            while($row6 = $result6->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row6['target_id'])); 
                $cnt6_offline_scrap++;
            }
            $stmt6->close();
        }

        // ==========================================
        // 7.C IN_Line 解 Hold (在產出內)  <-- 新增邏輯
        // ==========================================
        $sql7C = "SELECT d.steel_id as target_id 
                  FROM defect_logs d
                  WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold'
                  AND d.created_at >= ? AND d.created_at <= ?
                  AND EXISTS (
                      SELECT 1 FROM inspenction_report i
                      WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?
                  )
                  GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?";
        $stmt7C = $conn->prepare($sql7C);
        $cnt7C = 0;
        if ($stmt7C) {
            $stmt7C->bind_param('ssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt7C->execute();
            $result7C = $stmt7C->get_result();
            while($row7C = $result7C->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row7C['target_id'])); 
                $cnt7C++;
            }
            $stmt7C->close();
        }

        // ==========================================
        // 7.A IN_Line 解 Hold (僅移入內，不在產出) 
        // ==========================================
        $sql7A = "SELECT d.steel_id as target_id 
                  FROM defect_logs d
                  WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold'
                  AND d.created_at >= ? AND d.created_at <= ?
                  AND NOT EXISTS (
                      SELECT 1 FROM inspenction_report i
                      WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?
                  )
                  AND EXISTS (
                      SELECT 1 FROM move_report m
                      WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?
                  )
                  GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?";
        $stmt7A = $conn->prepare($sql7A);
        $cnt7A = 0;
        if ($stmt7A) {
            $stmt7A->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt7A->execute();
            $result7A = $stmt7A->get_result();
            while($row7A = $result7A->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row7A['target_id'])); 
                $cnt7A++;
            }
            $stmt7A->close();
        }

        // ==========================================
        // 7.B 離線解 Hold (Off-Line Un-Hold) -> 不在產出也不在移入，移入數量+1
        // ==========================================
        $sql7B = "SELECT d.steel_id as target_id 
                  FROM defect_logs d
                  WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold'
                  AND d.created_at >= ? AND d.created_at <= ?
                  AND NOT EXISTS (
                      SELECT 1 FROM inspenction_report i
                      WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM move_report m
                      WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?
                  )
                  GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?";
        $stmt7B = $conn->prepare($sql7B);
        $cnt7B = 0;
        if ($stmt7B) {
            $stmt7B->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time);
            $stmt7B->execute();
            $result7B = $stmt7B->get_result();
            while($row7B = $result7B->fetch_assoc()) {
                $data[$eqp]['Daily_Accounted_IDs'][] = strtoupper(trim($row7B['target_id'])); 
                $cnt7B++;
            }
            $stmt7B->close();
        }

        // ** 執行防呆補票區塊 **
        $cnt1 = $cnt1 ;
        $cnt2 = $cnt2 ;

        // --- 存入每小時統計陣列 ---
        $data[$eqp]['Move_In'][$h] = $cnt1;             
        $data[$eqp]['Production'][$h] = $cnt2;           
        
        $data[$eqp]['Pending_3A'][$h] = $cnt3A;             
        $data[$eqp]['Pending_3B'][$h] = $cnt3B;             
        $data[$eqp]['Scrap_4A'][$h] = $cnt4A; 
        $data[$eqp]['Scrap_4B'][$h] = $cnt4B; 
        
        $data[$eqp]['Off_Line_Pending'][$h] = $cnt5_offline;          
        $data[$eqp]['Off_Line_Scrap'][$h] = $cnt6_offline_scrap; 
        
        // 寫入 7A, 7B, 7C
        $data[$eqp]['Un_Hold_7A'][$h] = $cnt7A; 
        $data[$eqp]['Un_Hold_7B'][$h] = $cnt7B; 
        $data[$eqp]['Un_Hold_7C'][$h] = $cnt7C; 

        // 圖表產出線
        $data[$eqp]['Chart_Production'][$h] = $cnt2; 
    }

    // --- 最終計算 Missing WIP (字串去空白轉大寫防呆過濾) ---
    $clean_move_in = array_map(function($id) { return strtoupper(trim($id)); }, $data[$eqp]['Daily_Move_In_IDs']);
    $clean_accounted = array_map(function($id) { return strtoupper(trim($id)); }, $data[$eqp]['Daily_Accounted_IDs']);

    $unique_move_in = array_unique($clean_move_in);
    $unique_accounted = array_unique($clean_accounted);
    
    $missing_wips = array_diff($unique_move_in, $unique_accounted);
    $data[$eqp]['Missing_WIPs'] = array_values($missing_wips);
}

// 設定圖表基本顏色對應與主題色
$theme_map = [
    'Z1PMCLH001' => ['border_color' => 'border-blue-500', 'title_color' => 'text-blue-800', 'chart_color' => 'rgba(54, 162, 235, 1)'],
    'Z1PMASM001' => ['border_color' => 'border-red-500', 'title_color' => 'text-red-800', 'chart_color' => 'rgba(255, 99, 132, 1)']
];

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
            
            <div class="mt-3 inline-flex items-center bg-white border border-gray-300 rounded px-3 py-1 text-sm shadow-sm">
    <span class="text-gray-600">最後更新：</span>
    <span class="font-bold text-blue-600 ml-1"><?php echo date('H:i:s'); ?></span>
    <span class="mx-3 text-gray-300">|</span>
    <span class="text-gray-600">下次更新：</span>
    <span id="countdown" class="font-bold text-red-500 mx-1">60</span>
    <span class="text-gray-600">秒</span>
           </div>
        </h1>

        <form method="get" class="mb-8 bg-white p-5 rounded-lg shadow border border-gray-200 flex items-center">
            <label for="date" class="mr-3 font-bold text-gray-700">查詢日期 (Date):</label>
            <input type="date" id="date" name="date" value="<?php echo htmlspecialchars($date); ?>" class="border border-gray-300 rounded-md px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
            <button type="submit" class="ml-4 bg-indigo-600 text-white font-bold px-6 py-2 rounded-md hover:bg-indigo-700 transition duration-150 shadow-sm">查詢 / Search</button>
        </form>

        <div class="mb-8 bg-blue-50 border-l-4 border-blue-500 p-5 rounded-r-lg shadow-sm">
            <h3 class="text-lg font-extrabold text-blue-800 mb-4 flex items-center">
                <svg class="w-6 h-6 mr-2 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                報表計算邏輯與帳料閉環說明
                <span class="text-sm font-normal text-blue-600/70 ml-2 mt-1">(Calculation Formulas & Accountability)</span>
            </h3>
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5 text-sm">
                <div class="bg-white p-4 rounded border border-blue-100 shadow-sm flex flex-col">
                    <div class="font-extrabold text-blue-800 border-b border-blue-100 pb-2 mb-3">1. 生產流程 (Production)</div>
                    <ul class="list-disc pl-4 space-y-2 text-gray-700 flex-grow">
                        <li><span class="font-bold text-gray-900">1.1 移入 (Move In)：</span>當日實體進站紀錄 (重複取最早)。</li>
                        <li><span class="font-bold text-gray-900">1.2 產出 (Production)：</span>當日實體機台檢驗產出 (取最新一筆)。</li>
                    </ul>
                </div>
                
                <div class="bg-white p-4 rounded border border-red-100 shadow-sm flex flex-col">
                    <div class="font-extrabold text-red-800 border-b border-red-100 pb-2 mb-3">2. 在線異常 (In-Line Issue)</div>
                    <ul class="list-disc pl-4 space-y-2 text-gray-700 flex-grow">
                        <li><span class="font-bold text-red-600">產出內：</span>該鋼捲包含在「今日產出」名單中。</li>
                        <li><span class="font-bold text-red-600">僅移入：</span>該鋼捲僅有「今日移入」，未包含在「今日產出」名單中。</li>
                    </ul>
                </div>

                <div class="bg-white p-4 rounded border border-orange-100 shadow-sm flex flex-col">
                    <div class="font-extrabold text-orange-800 border-b border-orange-100 pb-2 mb-3">3. 離線異常 (Off-Line Issue)</div>
                    <div class="text-gray-700 leading-relaxed mb-3 flex-grow">
                        <span class="font-bold text-orange-600">歷史滯留料件判定：</span><br>
                        今日無移入、無產出紀錄，卻在今日系統中被執行了待判定、解 Hold 或報廢的靜態庫存。
                    </div>
                </div>
            </div>
        </div>

        <?php foreach ($data as $eqp => $categories): ?>
            <?php 
                $theme = $theme_map[$eqp]; 
                $total_in = array_sum($categories['Move_In']);
                $total_out = array_sum($categories['Production']);
                $total_pending_3A = array_sum($categories['Pending_3A']);
                $total_pending_3B = array_sum($categories['Pending_3B']);
                $total_scrap_4A = array_sum($categories['Scrap_4A']);
                $total_scrap_4B = array_sum($categories['Scrap_4B']);
                $total_offline_pending = array_sum($categories['Off_Line_Pending']); 
                $total_offline_scrap = array_sum($categories['Off_Line_Scrap']); 
                $total_unhold_7A = array_sum($categories['Un_Hold_7A']); 
                $total_unhold_7B = array_sum($categories['Un_Hold_7B']); 
                $total_unhold_7C = array_sum($categories['Un_Hold_7C']); // 新增 7.C 總和
            ?>
            <div class="mb-10 bg-white rounded-xl shadow-lg border-t-8 <?php echo $theme['border_color']; ?> overflow-hidden">
                
                <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 flex justify-between items-center">
                    <h2 class="text-2xl font-bold <?php echo $theme['title_color']; ?>">站點: <?php echo htmlspecialchars($eqp); ?></h2>
                </div>

                <div class="p-6">
                    <div class="overflow-x-auto mb-4">
                        <table class="min-w-full border border-gray-300 text-sm">
                            <thead class="bg-gray-200 text-gray-700">
                                <tr>
                                    <th class="border px-3 py-2 text-center w-24 leading-tight bg-gray-300">大類<br><span class="text-xs font-normal text-gray-600">(Category)</span></th>
                                    <th class="border px-3 py-2 text-center w-24 leading-tight bg-gray-300">子項<br><span class="text-xs font-normal text-gray-600">(Sub)</span></th>
                                    <th class="border px-3 py-2 text-left w-32 leading-tight">狀態<br><span class="text-xs font-normal text-gray-500">(Status)</span></th>
                                    <?php foreach ($hours as $h): ?>
                                        <th class="border px-2 py-2 text-center w-12"><?php echo sprintf("%02d", $h); ?></th>
                                    <?php endforeach; ?>
                                    <th class="border px-3 py-2 bg-gray-300 text-right w-24">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td rowspan="2" class="border px-3 py-3 text-center align-middle font-extrabold bg-blue-50 text-blue-800">
                                        1. 生產<br><span class="text-xs font-normal text-blue-600/80">(Production)</span>
                                    </td>
                                    
                                    <td colspan="2" class="border px-3 py-3 text-left text-gray-600 font-medium bg-gray-50 leading-tight">
                                        1.1 移入 <span class="text-xs font-normal text-gray-400 ml-1">(Move In)</span>
                                    </td>
                                    <?php foreach ($categories['Move_In'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-gray-800 font-semibold' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-bold text-gray-800 bg-gray-100"><?php echo number_format($total_in); ?></td>
                                </tr>
                                
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td colspan="2" class="border px-3 py-3 text-left <?php echo $theme['title_color']; ?> font-bold bg-gray-50 leading-tight">
                                        1.2 產出 <span class="text-xs font-normal opacity-70 ml-1">(Production)</span><br>
                                        
                                    </td>
                                    <?php foreach ($categories['Production'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? $theme['title_color'] . ' font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold <?php echo $theme['title_color']; ?> bg-gray-100"><?php echo number_format($total_out); ?></td>
                                </tr>

                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td rowspan="6" class="border px-3 py-3 text-center align-middle font-extrabold bg-red-50 text-red-800">
                                        2. In-Line<br><span class="text-xs font-normal text-red-600/80">Issue</span>
                                    </td>

                                    <td rowspan="3" class="border px-2 py-3 text-center align-middle font-bold text-red-700 bg-red-50/40 leading-tight">
                                        2.1 產出內<br><span class="text-[10px] font-normal text-red-500">(Production)</span>
                                    </td>

                                    <td class="border px-3 py-3 text-left text-red-500 font-bold bg-gray-50 leading-tight">2.1.1 待判定 <br><span class="text-xs font-normal text-red-400 ml-1">(Pending)</span></td>
                                    <?php foreach ($categories['Pending_3A'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-red-500 font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-red-500 bg-gray-100"><?php echo number_format($total_pending_3A); ?></td>
                                </tr>
                                
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="border px-3 py-3 text-left text-purple-700 font-bold bg-gray-50 leading-tight">2.1.2 報廢 <br><span class="text-xs font-normal text-purple-500 ml-1">(Scrap)</span></td>
                                    <?php foreach ($categories['Scrap_4A'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-purple-700 font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-purple-700 bg-gray-100"><?php echo number_format($total_scrap_4A); ?></td>
                                </tr>

                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="border px-3 py-3 text-left text-green-600 font-bold bg-gray-50 leading-tight">2.1.3 解 Hold <br><span class="text-xs font-normal text-green-500 ml-1">(Un-Hold)</span></td>
                                    <?php foreach ($categories['Un_Hold_7C'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-green-600 font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-green-600 bg-gray-100"><?php echo number_format($total_unhold_7C); ?></td>
                                </tr>

                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td rowspan="3" class="border px-2 py-3 text-center align-middle font-bold text-orange-700 bg-orange-50/50 leading-tight">
                                        2.2 僅移入<br><span class="text-[10px] font-normal text-orange-500">(Move In)</span>
                                    </td>

                                    <td class="border px-3 py-3 text-left text-red-500 font-bold bg-gray-50 leading-tight">2.2.1 待判定 <br><span class="text-xs font-normal text-red-400 ml-1">(Pending)</span></td>
                                    <?php foreach ($categories['Pending_3B'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-red-500 font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-red-500 bg-gray-100"><?php echo number_format($total_pending_3B); ?></td>
                                </tr>

                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="border px-3 py-3 text-left text-purple-700 font-bold bg-gray-50 leading-tight">2.2.2 報廢 <br><span class="text-xs font-normal text-purple-500 ml-1">(Scrap)</span></td>
                                    <?php foreach ($categories['Scrap_4B'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-purple-700 font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-purple-700 bg-gray-100"><?php echo number_format($total_scrap_4B); ?></td>
                                </tr>

                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="border px-3 py-3 text-left text-green-600 font-bold bg-gray-50 leading-tight">2.2.3 解 Hold <br><span class="text-xs font-normal text-green-500 ml-1">(Un-Hold)</span></td>
                                    <?php foreach ($categories['Un_Hold_7A'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-green-600 font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-green-600 bg-gray-100"><?php echo number_format($total_unhold_7A); ?></td>
                                </tr>

                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td rowspan="3" class="border px-3 py-3 text-center align-middle font-extrabold bg-orange-50 text-orange-800">
                                        3. Off-Line<br><span class="text-xs font-normal text-orange-600/80">Issue</span>
                                    </td>

                                    <td colspan="2" class="border px-3 py-3 text-left text-orange-500 font-bold bg-gray-50 leading-tight">3.1 待判定 <span class="text-xs font-normal text-orange-400 ml-1">(Pending)</span></td>
                                    <?php foreach ($categories['Off_Line_Pending'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-orange-500 font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-orange-500 bg-gray-100"><?php echo number_format($total_offline_pending); ?></td>
                                </tr>

                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td colspan="2" class="border px-3 py-3 text-left text-pink-600 font-bold bg-gray-50 leading-tight">3.2 報廢 <span class="text-xs font-normal text-pink-400 ml-1">(Scrap)</span></td>
                                    <?php foreach ($categories['Off_Line_Scrap'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-pink-600 font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-pink-600 bg-gray-100"><?php echo number_format($total_offline_scrap); ?></td>
                                </tr>

                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td colspan="2" class="border px-3 py-3 text-left text-teal-600 font-bold bg-gray-50 leading-tight">3.3 解 Hold <span class="text-xs font-normal text-teal-500 ml-1">(Un-Hold)</span></td>
                                    <?php foreach ($categories['Un_Hold_7B'] as $cnt): ?>
                                        <td class="border px-2 py-3 text-center <?php echo $cnt > 0 ? 'text-teal-600 font-bold text-base' : 'text-gray-300'; ?>"><?php echo $cnt; ?></td>
                                    <?php endforeach; ?>
                                    <td class="border px-3 py-3 text-right font-extrabold text-teal-600 bg-gray-100"><?php echo number_format($total_unhold_7B); ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($categories['Missing_WIPs'])): ?>
                        <div class="mb-6 p-4 bg-red-50 border-l-4 border-red-500 rounded-r-lg shadow-sm">
                            <h4 class="font-bold text-red-700 mb-3 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                Missing WIP Warning (有移入紀錄，但未產出 / 判定 / 報廢 / 解 Hold)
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
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        title: { display: true, text: eqp + ' - 每小時移入與總產出趨勢', font: { size: 15 } },
                        legend: { position: 'top' },
                        tooltip: { enabled: true }
                    },
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: '數量 (Count)' }, ticks: { precision: 0 } },
                        x: { title: { display: true, text: '時間 (Hour)' } }
                    }
                }
            });
        }
    </script>
    <script>
    let timeLeft = 60;
    const countdownElement = document.getElementById('countdown');

    setInterval(function() {
        timeLeft--;
        if (countdownElement) {
            countdownElement.innerText = timeLeft;
        }
        
        // 當倒數到 0 時，重新整理頁面並保留目前的 URL 參數
        if (timeLeft <= 0) {
            window.location.href = window.location.href;
        }
    }, 1000); 
    </script>
</body>
</html>