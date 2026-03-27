<?php
// api_send_daily.php
// 【終極版】每日下班總結 API - 整合產出、稼動率、良率與 Top 異常

include '../batchapp/db.php';

$date = date('Y-m-d');
$start_time = "$date 00:00:00";
$end_time   = "$date 23:59:59";
$eqp_ids = ['Z1PMCLH001', 'Z1PMASM001'];

// 初始化要傳給 AI 的進階詳細數據 (JSON 結構)
$advanced_details = [
    'Z1PMCLH001' => ['equipment' => '鉚合機 (Clinching)', 'production' => 0, 'defect' => 0, 'run_time_min' => 0, 'stop_time_min' => 0, 'inspection' => [], 'top_alarms' => []],
    'Z1PMASM001' => ['equipment' => '組裝機 (Assembling)', 'production' => 0, 'defect' => 0, 'run_time_min' => 0, 'stop_time_min' => 0, 'inspection' => [], 'top_alarms' => []]
];

// ==========================================
// 1. 基礎產出與異常 (原邏輯)
// ==========================================
foreach ($eqp_ids as $eqp) {
    $station_type = ($eqp == 'Z1PMCLH001') ? 'CLH' : 'ASM';
    
    // 總產出
    $sql_out = "SELECT Steel_ID FROM inspenction_report WHERE EQP_ID = ? AND Status02 = 'Steel' AND Steel_ID IS NOT NULL AND TRIM(Steel_ID) != '' AND Steel_ID NOT LIKE '%TT%' AND Create_Time >= ? AND Create_Time <= ? GROUP BY Steel_ID";
    $stmt_out = $conn->prepare($sql_out);
    if ($stmt_out) { $stmt_out->bind_param('sss', $eqp, $start_time, $end_time); $stmt_out->execute(); $advanced_details[$eqp]['production'] = $stmt_out->get_result()->num_rows; $stmt_out->close(); }

    // 總異常
    $sql_def = "SELECT steel_id FROM defect_logs WHERE station_type = ? AND steel_id NOT LIKE '%TT%' AND created_at >= ? AND created_at <= ? GROUP BY steel_id";
    $stmt_def = $conn->prepare($sql_def);
    if ($stmt_def) { $stmt_def->bind_param('sss', $station_type, $start_time, $end_time); $stmt_def->execute(); $advanced_details[$eqp]['defect'] = $stmt_def->get_result()->num_rows; $stmt_def->close(); }
}

// ==========================================
// 2. 稼動時間 (Run / Stop Time)
// ==========================================
// ASM
$sql_run_asm = "SELECT SUM(`Run Time_(mins)`) as run, SUM(`Stop Time_(mins)`) as stop FROM hourly_data_assembliing WHERE Report_Type = 'Hourly_Data_Report' AND Create_Time BETWEEN '$start_time' AND '$end_time'";
if ($res = $conn->query($sql_run_asm)) { $row = $res->fetch_assoc(); $advanced_details['Z1PMASM001']['run_time_min'] = (int)$row['run']; $advanced_details['Z1PMASM001']['stop_time_min'] = (int)$row['stop']; }
// CLH
$sql_run_clh = "SELECT SUM(`Run Time_(mins)`) as run, SUM(`Stop Time_(mins)`) as stop FROM hourly_data_clinch WHERE Report_Type = 'Hourly_Data_Report' AND Create_Time BETWEEN '$start_time' AND '$end_time'";
if ($res = $conn->query($sql_run_clh)) { $row = $res->fetch_assoc(); $advanced_details['Z1PMCLH001']['run_time_min'] = (int)$row['run']; $advanced_details['Z1PMCLH001']['stop_time_min'] = (int)$row['stop']; }

// ==========================================
// 3. 檢測良率 (Inspection OK/NG)
// ==========================================
$sql_insp = "SELECT EQP_ID, inspenction_Reasult, COUNT(*) as cnt FROM inspenction_report WHERE Create_Time BETWEEN '$start_time' AND '$end_time' AND Status02 = 'Module' GROUP BY EQP_ID, inspenction_Reasult";
if ($res = $conn->query($sql_insp)) {
    while($row = $res->fetch_assoc()) {
        $eqp = $row['EQP_ID'];
        if(isset($advanced_details[$eqp])) {
            $advanced_details[$eqp]['inspection'][$row['inspenction_Reasult']] = (int)$row['cnt'];
        }
    }
}

// ==========================================
// 4. Top 警報 (Alarm Top 3)
// ==========================================
$mappings = [];
if ($res_map = $conn->query("SELECT * FROM alarm_mapping")) {
    while ($row = $res_map->fetch_assoc()) {
        $type = (stripos($row['description_zh'], 'Warning') !== false) ? 'Warning' : 'Alarm';
        $mappings[$type][$row['alarm_group']][$row['alarm_bit']] = !empty($row['description_zh']) ? $row['description_zh'] : $row['description_en'];
    }
}

foreach ($eqp_ids as $eqp) {
    $alarm_counts = [];
    $sql_alm = "SELECT Report_Type01, Data_01, Data_02, Data_03, Data_04, Data_05, Data_06, Data_07, Data_08, Data_09, Data_10, Data_11, Data_12, Data_13, Data_14, Data_15, Data_16 FROM alarm_report WHERE EQP_ID = '$eqp' AND Create_Time BETWEEN '$start_time' AND '$end_time'";
    if ($res_alm = $conn->query($sql_alm)) {
        while ($row = $res_alm->fetch_assoc()) {
            $type = $row['Report_Type01'];
            if (!isset($mappings[$type])) continue;
            for ($i = 1; $i <= 16; $i++) {
                $val = intval($row[sprintf("Data_%02d", $i)] ?? 0);
                if ($val == 0) continue;
                $bin_rev = strrev(decbin($val));
                for ($b = 0; $b < strlen($bin_rev); $b++) {
                    if ($bin_rev[$b] === '1') {
                        $desc = $mappings[$type][$i][$b + 1] ?? "G{$i}-B".($b+1);
                        $alarm_counts[$desc] = ($alarm_counts[$desc] ?? 0) + 1;
                    }
                }
            }
        }
    }
    arsort($alarm_counts);
    $advanced_details[$eqp]['top_alarms'] = array_slice($alarm_counts, 0, 3); // 只抓 Top 3 給 AI
}

// ==========================================
// 5. 組合最終 Payload 發送給 Node-RED
// ==========================================
$total_out = $advanced_details['Z1PMCLH001']['production'] + $advanced_details['Z1PMASM001']['production'];
$total_defect = $advanced_details['Z1PMCLH001']['defect'] + $advanced_details['Z1PMASM001']['defect'];

$payload = [
    "report_type" => "daily",
    "timestamp"   => $date,
    "data" => [
        "total_output" => $total_out,
        "total_defect" => $total_defect,
        "details"      => "詳細數據已打包至 advanced_json 供 AI 分析。",
        "advanced_json" => $advanced_details // 🚀 把大包 JSON 塞進這裡！
    ]
];

$nodeRedUrl = "http://100.117.44.60:32768/webhook/production";
$jsonData = json_encode($payload, JSON_UNESCAPED_UNICODE);
$ch = curl_init($nodeRedUrl);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Content-Length: ' . strlen($jsonData)]);
$result = curl_exec($ch);
curl_close($ch);

echo "每日詳細 JSON 總結排程觸發成功。";
?>