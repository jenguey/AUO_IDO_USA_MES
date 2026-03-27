<?php
// api_send_hourly.php
// 【雙小時明細版】每兩小時速報，包含 11 項詳細數據，產出為 0 則不發送

include '../batchapp/db.php';

// 1. 計算「過去兩個小時」的時間區間 (例如 10:05 觸發，則計算 08:00:00 ~ 09:59:59)
$t_start = strtotime('-2 hours');
$t_end   = strtotime('-1 hour');

$date_start = date('Y-m-d', $t_start);
$date_end   = date('Y-m-d', $t_end);
$h_start    = date('H', $t_start);
$h_end      = date('H', $t_end);

$start_time = "$date_start $h_start:00:00";
$end_time   = "$date_end $h_end:59:59";
$day_start  = "$date_start 00:00:00"; 
$day_end    = "$date_end 23:59:59";

$eqp_ids = ['Z1PMCLH001', 'Z1PMASM001'];
$hourly_data = [];
$total_production = 0;

// 2. 執行 11 項 SQL 查詢 (完整對應 move_report 邏輯)
foreach ($eqp_ids as $eqp) {
    $station_type = ($eqp == 'Z1PMCLH001') ? 'CLH' : (($eqp == 'Z1PMASM001') ? 'ASM' : '');

    // 1.1 移入 (Move In)
    $stmt1 = $conn->prepare("SELECT WIP_ID FROM move_report WHERE EQP_ID = ? AND Report_Type01 = 'EQP_Movement' AND Report_Status01 = 'Move_In' AND WIP_ID IS NOT NULL AND TRIM(WIP_ID) != '' AND WIP_ID NOT LIKE '%TT%' AND Create_Time >= ? AND Create_Time <= ? GROUP BY WIP_ID HAVING MIN(Create_Time) >= ? AND MIN(Create_Time) <= ?");
    $cnt1 = 0; if ($stmt1) { $stmt1->bind_param('sssss', $eqp, $day_start, $day_end, $start_time, $end_time); $stmt1->execute(); $cnt1 = $stmt1->get_result()->num_rows; $stmt1->close(); }

    // 1.2 產出 (Production)
    $stmt2 = $conn->prepare("SELECT Steel_ID FROM inspenction_report WHERE EQP_ID = ? AND Status02 = 'Steel' AND Steel_ID IS NOT NULL AND TRIM(Steel_ID) != '' AND Steel_ID NOT LIKE '%TT%' AND Create_Time >= ? AND Create_Time <= ? GROUP BY Steel_ID HAVING MAX(Create_Time) >= ? AND MAX(Create_Time) <= ?");
    $cnt2 = 0; if ($stmt2) { $stmt2->bind_param('sssss', $eqp, $day_start, $day_end, $start_time, $end_time); $stmt2->execute(); $cnt2 = $stmt2->get_result()->num_rows; $stmt2->close(); }
    $total_production += $cnt2;

    // 2.1.1 產出內 待判定 (Pending_3A)
    $stmt3A = $conn->prepare("SELECT d.steel_id FROM defect_logs d WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = '')) AND d.created_at >= ? AND d.created_at <= ? AND EXISTS (SELECT 1 FROM inspenction_report i WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?) GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?");
    $cnt3A = 0; if ($stmt3A) { $stmt3A->bind_param('ssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time); $stmt3A->execute(); $cnt3A = $stmt3A->get_result()->num_rows; $stmt3A->close(); }

    // 2.1.2 產出內 報廢 (Scrap_4A)
    $stmt4A = $conn->prepare("SELECT d.steel_id FROM defect_logs d WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap' AND d.created_at >= ? AND d.created_at <= ? AND EXISTS (SELECT 1 FROM inspenction_report i WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?) GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?");
    $cnt4A = 0; if ($stmt4A) { $stmt4A->bind_param('ssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time); $stmt4A->execute(); $cnt4A = $stmt4A->get_result()->num_rows; $stmt4A->close(); }

    // 2.1.3 產出內 解Hold (Un_Hold_7C)
    $stmt7C = $conn->prepare("SELECT d.steel_id FROM defect_logs d WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold' AND d.created_at >= ? AND d.created_at <= ? AND EXISTS (SELECT 1 FROM inspenction_report i WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?) GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?");
    $cnt7C = 0; if ($stmt7C) { $stmt7C->bind_param('ssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time); $stmt7C->execute(); $cnt7C = $stmt7C->get_result()->num_rows; $stmt7C->close(); }

    // 2.2.1 僅移入 待判定 (Pending_3B)
    $stmt3B = $conn->prepare("SELECT d.steel_id FROM defect_logs d WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = '')) AND d.created_at >= ? AND d.created_at <= ? AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?) AND EXISTS (SELECT 1 FROM move_report m WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?) GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?");
    $cnt3B = 0; if ($stmt3B) { $stmt3B->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time); $stmt3B->execute(); $cnt3B = $stmt3B->get_result()->num_rows; $stmt3B->close(); }

    // 2.2.2 僅移入 報廢 (Scrap_4B)
    $stmt4B = $conn->prepare("SELECT d.steel_id FROM defect_logs d WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap' AND d.created_at >= ? AND d.created_at <= ? AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?) AND EXISTS (SELECT 1 FROM move_report m WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?) GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?");
    $cnt4B = 0; if ($stmt4B) { $stmt4B->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time); $stmt4B->execute(); $cnt4B = $stmt4B->get_result()->num_rows; $stmt4B->close(); }

    // 2.2.3 僅移入 解Hold (Un_Hold_7A)
    $stmt7A = $conn->prepare("SELECT d.steel_id FROM defect_logs d WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold' AND d.created_at >= ? AND d.created_at <= ? AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?) AND EXISTS (SELECT 1 FROM move_report m WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?) GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?");
    $cnt7A = 0; if ($stmt7A) { $stmt7A->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time); $stmt7A->execute(); $cnt7A = $stmt7A->get_result()->num_rows; $stmt7A->close(); }

    // 3.1 Off-Line 待判定 (Off_Line_Pending)
    $stmt5 = $conn->prepare("SELECT d.steel_id FROM defect_logs d WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = '')) AND d.created_at >= ? AND d.created_at <= ? AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?) AND NOT EXISTS (SELECT 1 FROM move_report m WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?) GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?");
    $cnt5 = 0; if ($stmt5) { $stmt5->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time); $stmt5->execute(); $cnt5 = $stmt5->get_result()->num_rows; $stmt5->close(); }

    // 3.2 Off-Line 報廢 (Off_Line_Scrap)
    $stmt6 = $conn->prepare("SELECT d.steel_id FROM defect_logs d WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap' AND d.created_at >= ? AND d.created_at <= ? AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?) AND NOT EXISTS (SELECT 1 FROM move_report m WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?) GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?");
    $cnt6 = 0; if ($stmt6) { $stmt6->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time); $stmt6->execute(); $cnt6 = $stmt6->get_result()->num_rows; $stmt6->close(); }

    // 3.3 Off-Line 解Hold (Un_Hold_7B)
    $stmt7B = $conn->prepare("SELECT d.steel_id FROM defect_logs d WHERE d.station_type = ? AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold' AND d.created_at >= ? AND d.created_at <= ? AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE i.Steel_ID = d.steel_id AND i.EQP_ID = ? AND i.Status02 = 'Steel' AND i.Create_Time >= ? AND i.Create_Time <= ?) AND NOT EXISTS (SELECT 1 FROM move_report m WHERE m.WIP_ID = d.steel_id AND m.EQP_ID = ? AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= ? AND m.Create_Time <= ?) GROUP BY d.steel_id HAVING MAX(d.created_at) >= ? AND MAX(d.created_at) <= ?");
    $cnt7B = 0; if ($stmt7B) { $stmt7B->bind_param('sssssssssss', $station_type, $day_start, $day_end, $eqp, $day_start, $day_end, $eqp, $day_start, $day_end, $start_time, $end_time); $stmt7B->execute(); $cnt7B = $stmt7B->get_result()->num_rows; $stmt7B->close(); }

    // 存入陣列打包給 Node-RED
    $hourly_data[$eqp] = [
        "move_in" => $cnt1, "production" => $cnt2,
        "pending_3a" => $cnt3A, "scrap_4a" => $cnt4A, "unhold_7c" => $cnt7C,
        "pending_3b" => $cnt3B, "scrap_4b" => $cnt4B, "unhold_7a" => $cnt7A,
        "off_pending" => $cnt5, "off_scrap" => $cnt6, "off_unhold" => $cnt7B
    ];
}

// 🚨 防呆機制：如果雙小時內總產出為 0，直接停止執行，不發送給 Node-RED
if ($total_production == 0) {
    echo "時段 {$h_start}:00 - {$h_end}:59 總產出為 0，取消發送推播。";
    exit;
}

// 3. 組合傳給 Node-RED 的 JSON Payload
$display_hour = "$h_start:00 - $h_end:59";

$payload = [
    "report_type" => "hourly",
    "timestamp"   => $display_hour,
    "data" => [
        "total_output" => $total_production,
        "details"      => $hourly_data // 將 11 項結構化資料完整丟給 Node-RED 去排版
    ]
];

// 4. cURL 發送給 Node-RED
$nodeRedUrl = "http://100.117.44.60:32768/webhook/production";
$jsonData = json_encode($payload, JSON_UNESCAPED_UNICODE);

$ch = curl_init($nodeRedUrl);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Content-Length: ' . strlen($jsonData)]);
$result = curl_exec($ch);
curl_close($ch);

echo "雙小時排程觸發成功。傳送區間：$display_hour";
?>