<?php
// summary_dashboard.php
// 功能: 完美對齊 move_report 的帳料閉環邏輯，並全景展開所有細項數據
// 邏輯架構: 嚴格遵守 1.1 ~ 7.2 之標準化推算公式

include '../batchapp/db.php';

if (!$conn) {
    die("Database Connection Failed: " . mysqli_connect_error());
}

function get_metric_count($conn, $sql) {
    $res = mysqli_query($conn, $sql);
    if ($res && $row = mysqli_fetch_assoc($res)) {
        return (int)$row['cnt'];
    }
    return 0;
}

// 1. 接收參數與時間處理
//$mode = isset($_GET['mode']) ? $_GET['mode'] : 'daily';
//$end_date = isset($_GET['end']) ? $_GET['end'] : date('Y-m-d');
//$default_start = ($mode == 'monthly') ? date('Y-m-d', strtotime('-6 months')) : date('Y-m-d', strtotime('-7 days')); 
//$start_date = isset($_GET['start']) ? $_GET['start'] : $default_start;
//$is_export = isset($_GET['export']) && $_GET['export'] == '1';

// 1. 接收參數與時間處理
$mode = isset($_GET['mode']) ? $_GET['mode'] : 'daily';

// 設定預設值 (依照新需求調整：日視角 -7 天，月視角 -3 個月)
$default_end = date('Y-m-d');
if ($mode == 'monthly') {
    $default_start = date('Y-m-d', strtotime('-1 months')); // 月視角：過去1個月
} else {
    $default_start = date('Y-m-d', strtotime('-7 days'));   // 日視角：過去14天
}

// 取得原始輸入值 (改用 !empty 確保如果沒有傳入日期時，能正確套用預設值)
$raw_start = !empty($_GET['start']) ? $_GET['start'] : $default_start;
$raw_end = !empty($_GET['end']) ? $_GET['end'] : $default_end;

if ($mode == 'monthly') {
    // 若為月視角，強制將開始日設為該月 1 號，結束日設為該月最後一天
    $start_date = date('Y-m-01', strtotime($raw_start));
    $end_date = date('Y-m-t', strtotime($raw_end));
    
    // 供 HTML 顯示的 type="month" 格式 (Y-m)
    $input_type = 'month';
    $input_start = date('Y-m', strtotime($start_date));
    $input_end = date('Y-m', strtotime($end_date));
} else {
    // 日視角維持原樣
    $start_date = date('Y-m-d', strtotime($raw_start));
    $end_date = date('Y-m-d', strtotime($raw_end));
    
    // 供 HTML 顯示的 type="date" 格式 (Y-m-d)
    $input_type = 'date';
    $input_start = $start_date;
    $input_end = $end_date;
}

$is_export = isset($_GET['export']) && $_GET['export'] == '1';

$dates = [];
$date_format_php = ($mode == 'monthly') ? 'Y-m' : 'Y-m-d';
$date_format_sql = ($mode == 'monthly') ? "%Y-%m" : "%Y-%m-%d";

try {
    $p_start = new DateTime($start_date);
    $p_end   = new DateTime($end_date);
    $p_end->modify('tomorrow'); 
    $period = new DatePeriod($p_start, new DateInterval($mode == 'monthly' ? 'P1M' : 'P1D'), $p_end);
    foreach ($period as $dt) {
        $dates[] = $dt->format($date_format_php);
    }
} catch (Exception $e) {
    $dates[] = date($date_format_php);
}

// 初始化圖表與表格陣列
$chart_labels = []; $data_clh = []; $data_asm = []; 
$yield_clh = []; $yield_asm = []; $yield_total = [];
$table_data = [];

// 初始化表格加總變數
$table_totals = [
    'clh_m' => 0, 'clh_p' => 0, 'clh_3a' => 0, 'clh_3b' => 0, 'clh_4a' => 0, 'clh_4b' => 0, 'clh_7c' => 0, 'clh_7a' => 0, 'clh_op' => 0, 'clh_os' => 0, 'clh_ou' => 0,
    'asm_m' => 0, 'asm_p' => 0, 'asm_3a' => 0, 'asm_3b' => 0, 'asm_4a' => 0, 'asm_4b' => 0, 'asm_7c' => 0, 'asm_7a' => 0, 'asm_op' => 0, 'asm_os' => 0, 'asm_ou' => 0,
    'oqc_i' => 0, 'oqc_o' => 0, 'oqc_d_in' => 0, 'oqc_scrap_in' => 0, 'oqc_uh_in' => 0, 'oqc_d_off' => 0, 'oqc_scrap_off' => 0, 'oqc_uh_off' => 0,
    'tot_y_i' => 0, 'tot_y_o' => 0
];

// 初始化頂部 KPI 面板加總變數
$kpi_clh = ['input' => 0, 'output' => 0, 'denom' => 0, 'num' => 0];
$kpi_asm = ['input' => 0, 'output' => 0, 'denom' => 0, 'num' => 0];
$kpi_oqc = ['input' => 0, 'output' => 0];
$kpi_tot = ['input' => 0, 'output' => 0];

// 2. 依日期迴圈執行帳料閉環邏輯
foreach ($dates as $date) {
    $day_start = ($mode == 'monthly') ? "$date-01 00:00:00" : "$date 00:00:00";
    $day_end   = ($mode == 'monthly') ? date("Y-m-t 23:59:59", strtotime($day_start)) : "$date 23:59:59";
    
    $v = []; // 每日重置結構化變數陣列

    // ==========================================
    // 1~3. CLH 與 ASM 機台基礎與 Issue 數據擷取
    // ==========================================
    foreach(['CLH' => 'Z1PMCLH001', 'ASM' => 'Z1PMASM001'] as $st => $eqp) {
        
        // 1.1 Move In
        $v[$st]['1.1'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(WIP_ID))) as cnt FROM move_report WHERE EQP_ID = '$eqp' AND Report_Type01 = 'EQP_Movement' AND Report_Status01 = 'Move_In' AND WIP_ID IS NOT NULL AND TRIM(WIP_ID) != '' AND WIP_ID NOT LIKE '%TT%' AND Create_Time >= '$day_start' AND Create_Time <= '$day_end'");
        
        // 1.2 Production 
        $v[$st]['1.2'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(Steel_ID))) as cnt FROM inspenction_report WHERE EQP_ID = '$eqp' AND Status02 = 'Steel' AND Steel_ID IS NOT NULL AND TRIM(Steel_ID) != '' AND Steel_ID NOT LIKE '%TT%' AND Create_Time >= '$day_start' AND Create_Time <= '$day_end'");
        
        // 2.1 產出內 (In Production)
        $v[$st]['2.1.1'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = '$st' AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = '')) AND d.steel_id NOT LIKE '%TT%' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = '$eqp' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end')");
        $v[$st]['2.1.2'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = '$st' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = '$eqp' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end')");
        $v[$st]['2.1.3'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = '$st' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = '$eqp' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end')");

        // 2.2 僅移入 (Move In Only)
        $v[$st]['2.2.1'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = '$st' AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = '')) AND d.steel_id NOT LIKE '%TT%' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = '$eqp' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end') AND EXISTS (SELECT 1 FROM move_report m WHERE TRIM(UPPER(m.WIP_ID)) = TRIM(UPPER(d.steel_id)) AND m.EQP_ID = '$eqp' AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= '$day_start' AND m.Create_Time <= '$day_end')");
        $v[$st]['2.2.2'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = '$st' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = '$eqp' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end') AND EXISTS (SELECT 1 FROM move_report m WHERE TRIM(UPPER(m.WIP_ID)) = TRIM(UPPER(d.steel_id)) AND m.EQP_ID = '$eqp' AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= '$day_start' AND m.Create_Time <= '$day_end')");
        $v[$st]['2.2.3'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = '$st' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = '$eqp' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end') AND EXISTS (SELECT 1 FROM move_report m WHERE TRIM(UPPER(m.WIP_ID)) = TRIM(UPPER(d.steel_id)) AND m.EQP_ID = '$eqp' AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= '$day_start' AND m.Create_Time <= '$day_end')");

        // 3. 離線 (Off-Line)
        $v[$st]['3.1'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = '$st' AND d.steel_id NOT LIKE '%TT%' AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = '')) AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = '$eqp' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end') AND NOT EXISTS (SELECT 1 FROM move_report m WHERE TRIM(UPPER(m.WIP_ID)) = TRIM(UPPER(d.steel_id)) AND m.EQP_ID = '$eqp' AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= '$day_start' AND m.Create_Time <= '$day_end')");
        $v[$st]['3.2'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = '$st' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = '$eqp' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end') AND NOT EXISTS (SELECT 1 FROM move_report m WHERE TRIM(UPPER(m.WIP_ID)) = TRIM(UPPER(d.steel_id)) AND m.EQP_ID = '$eqp' AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= '$day_start' AND m.Create_Time <= '$day_end')");
        $v[$st]['3.3'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = '$st' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = '$eqp' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end') AND NOT EXISTS (SELECT 1 FROM move_report m WHERE TRIM(UPPER(m.WIP_ID)) = TRIM(UPPER(d.steel_id)) AND m.EQP_ID = '$eqp' AND m.Report_Type01 = 'EQP_Movement' AND m.Report_Status01 = 'Move_In' AND m.Create_Time >= '$day_start' AND m.Create_Time <= '$day_end')");

        // -- Yield 計算: Yield = ( 1.2 - 2.1.1 - 2.1.2 + 2.2.3 + 3.3 ) / ( 1.1 + 3.1 + 3.2 + 3.3 ) --
        $num   = $v[$st]['1.2'] - $v[$st]['2.1.1'] - $v[$st]['2.1.2'] + $v[$st]['2.2.3'] + $v[$st]['3.3'];
        $denom = $v[$st]['1.1'] + $v[$st]['3.1'] + $v[$st]['3.2'] + $v[$st]['3.3'];
        $v[$st]['Yield'] = ($denom > 0) ? round(($num / $denom) * 100, 2) : 0;
        
        // 累計供上方 KPI 使用
        ${"kpi_" . strtolower($st)}['num'] += $num;
        ${"kpi_" . strtolower($st)}['denom'] += $denom;
        ${"kpi_" . strtolower($st)}['output'] += $num; // KPI Output = 淨產出 (分子)
    }
 
    // ==========================================
    // 4~6. OQC 邏輯與數據擷取
    // ==========================================
    
    // 4. OQC Input / Output = ASM_( 1.2 - 2.1.1 - 2.1.2 + 2.2.3 + 3.3 )
    $v['OQC']['4.1'] = $v['ASM']['1.2'] - $v['ASM']['2.1.1'] - $v['ASM']['2.1.2'] + $v['ASM']['2.2.3'] + $v['ASM']['3.3'];
    $v['OQC']['4.2'] = $v['OQC']['4.1'];

    // In/Off Line 判定條件
    $in_asm_condition = "(EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = 'Z1PMASM001' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end') OR EXISTS (SELECT 1 FROM defect_logs d2 WHERE TRIM(UPPER(d2.steel_id)) = TRIM(UPPER(d.steel_id)) AND d2.station_type = 'ASM' AND d2.final_rejudge = 'Un-hold' AND d2.created_at >= '$day_start' AND d2.created_at <= '$day_end'))";
    $not_in_asm_condition = "(NOT EXISTS (SELECT 1 FROM inspenction_report i WHERE TRIM(UPPER(i.Steel_ID)) = TRIM(UPPER(d.steel_id)) AND i.EQP_ID = 'Z1PMASM001' AND i.Status02 = 'Steel' AND i.Create_Time >= '$day_start' AND i.Create_Time <= '$day_end') AND NOT EXISTS (SELECT 1 FROM defect_logs d2 WHERE TRIM(UPPER(d2.steel_id)) = TRIM(UPPER(d.steel_id)) AND d2.station_type = 'ASM' AND d2.final_rejudge = 'Un-hold' AND d2.created_at >= '$day_start' AND d2.created_at <= '$day_end'))";

    // 5. In-Line Issue
    $v['OQC']['5.1'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = 'OQC' AND d.steel_id NOT LIKE '%TT%' AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = '')) AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND $in_asm_condition");
    $v['OQC']['5.2'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = 'OQC' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND $in_asm_condition");
    $v['OQC']['5.3'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = 'OQC' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND $in_asm_condition");

    // 6. Off-Line Issue
    $v['OQC']['6.1'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = 'OQC' AND d.steel_id NOT LIKE '%TT%' AND ((d.action_type IS NULL OR TRIM(d.action_type) = '') OR (d.final_rejudge IS NULL OR TRIM(d.final_rejudge) = '')) AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND $not_in_asm_condition");
    $v['OQC']['6.2'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = 'OQC' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Scrap' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND $not_in_asm_condition");
    $v['OQC']['6.3'] = get_metric_count($conn, "SELECT COUNT(DISTINCT TRIM(UPPER(d.steel_id))) as cnt FROM defect_logs d WHERE d.station_type = 'OQC' AND d.steel_id NOT LIKE '%TT%' AND d.final_rejudge = 'Un-hold' AND d.created_at >= '$day_start' AND d.created_at <= '$day_end' AND $not_in_asm_condition");

// -- OQC Yield: ( 4.2 - 5.1 - 5.2 + 6.3 ) / ( 4.1 + 6.1 + 6.2 + 6.3 ) --
    $oqc_num = $v['OQC']['4.2'] - $v['OQC']['5.1'] - $v['OQC']['5.2'] + $v['OQC']['6.3'];
    $oqc_denom = $v['OQC']['4.1'] + $v['OQC']['6.1'] + $v['OQC']['6.2'] + $v['OQC']['6.3'];
    
    $v['OQC']['Yield'] = ($oqc_denom > 0) ? round(($oqc_num / $oqc_denom) * 100, 2) : 0;

    // 累計供上方 KPI 使用
    $kpi_oqc['input'] += $oqc_denom;
    $kpi_oqc['output'] += $oqc_num;

    // ==========================================
    // 7. 最終總良率 (Final Yield)
    // ==========================================
    $v['Final']['7.1'] = $v['CLH']['1.1'];
    $v['Final']['7.2'] = $oqc_num; // ( 4.2 - 5.1 - 5.2 + 6.3 )
    $v['Final']['Yield'] = ($v['Final']['7.1'] > 0) ? round(($v['Final']['7.2'] / $v['Final']['7.1']) * 100, 2) : 0;

    // 累計供上方 KPI 使用
    $kpi_tot['input'] += $v['Final']['7.1'];
    $kpi_tot['output'] += $v['Final']['7.2'];


    // ==========================================
    // 寫入 $table_data 與統計
    // ==========================================
    $row_data = [
        'date' => $date,
        'clh_m'  => $v['CLH']['1.1'],   'clh_p'  => $v['CLH']['1.2'],
        'clh_3a' => $v['CLH']['2.1.1'], 'clh_4a' => $v['CLH']['2.1.2'], 'clh_7c' => $v['CLH']['2.1.3'],
        'clh_3b' => $v['CLH']['2.2.1'], 'clh_4b' => $v['CLH']['2.2.2'], 'clh_7a' => $v['CLH']['2.2.3'],
        'clh_op' => $v['CLH']['3.1'],   'clh_os' => $v['CLH']['3.2'],   'clh_ou' => $v['CLH']['3.3'],
        'clh_y'  => $v['CLH']['Yield'],

        'asm_m'  => $v['ASM']['1.1'],   'asm_p'  => $v['ASM']['1.2'],
        'asm_3a' => $v['ASM']['2.1.1'], 'asm_4a' => $v['ASM']['2.1.2'], 'asm_7c' => $v['ASM']['2.1.3'],
        'asm_3b' => $v['ASM']['2.2.1'], 'asm_4b' => $v['ASM']['2.2.2'], 'asm_7a' => $v['ASM']['2.2.3'],
        'asm_op' => $v['ASM']['3.1'],   'asm_os' => $v['ASM']['3.2'],   'asm_ou' => $v['ASM']['3.3'],
        'asm_y'  => $v['ASM']['Yield'],

        'oqc_i'         => $v['OQC']['4.1'], 'oqc_o'         => $v['OQC']['4.2'],
        'oqc_d_in'      => $v['OQC']['5.1'], 'oqc_scrap_in'  => $v['OQC']['5.2'], 'oqc_uh_in'  => $v['OQC']['5.3'],
        'oqc_d_off'     => $v['OQC']['6.1'], 'oqc_scrap_off' => $v['OQC']['6.2'], 'oqc_uh_off' => $v['OQC']['6.3'],
        'oqc_y'         => $v['OQC']['Yield'],

        'tot_y_i' => $v['Final']['7.1'],
        'tot_y_o' => $v['Final']['7.2'],
        'tot_y'   => $v['Final']['Yield']
    ];

    $table_data[] = $row_data;

    // 計算表格加總
    foreach ($table_totals as $key => $value) {
        if (isset($row_data[$key])) {
            $table_totals[$key] += $row_data[$key];
        }
    }

    // 圖表數據寫入
    $chart_labels[] = $date;
    $data_clh[] = $v['CLH']['1.2'];
    $data_asm[] = $v['ASM']['1.2'];
    $yield_clh[] = $v['CLH']['Yield'];
    $yield_asm[] = $v['ASM']['Yield'];
    $yield_total[] = $v['Final']['Yield'];
}

// 3. 結算選定期間的 KPI 總良率
$net_clh_output = $kpi_clh['output'];
$net_asm_output = $kpi_asm['output'];
$avg_clh_yield = ($kpi_clh['denom'] > 0) ? round(($kpi_clh['num'] / $kpi_clh['denom']) * 100, 2) : 0;
$avg_asm_yield = ($kpi_asm['denom'] > 0) ? round(($kpi_asm['num'] / $kpi_asm['denom']) * 100, 2) : 0;
$avg_oqc_yield = ($kpi_oqc['input'] > 0) ? round(($kpi_oqc['output'] / $kpi_oqc['input']) * 100, 2) : 0;
$avg_total_yield = ($kpi_tot['input'] > 0) ? round(($kpi_tot['output'] / $kpi_tot['input']) * 100, 2) : 0;

// CSV 匯出邏輯 (包含總計列)
if ($is_export) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=production_summary_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Header
    fputcsv($output, [
        'Date', 
        'CLH Move In', 'CLH Output', 'CLH 產出內待判', 'CLH 僅移入待判', 'CLH 產出內報廢', 'CLH 僅移入報廢', 'CLH 產出內解Hold', 'CLH 僅移入解Hold', 'CLH 離線待判', 'CLH 離線報廢', 'CLH 離線解Hold', 'CLH Yield(%)',
        'ASM Move In', 'ASM Output', 'ASM 產出內待判', 'ASM 僅移入待判', 'ASM 產出內報廢', 'ASM 僅移入報廢', 'ASM 產出內解Hold', 'ASM 僅移入解Hold', 'ASM 離線待判', 'ASM 離線報廢', 'ASM 離線解Hold', 'ASM Yield(%)',
        'OQC Input', 'OQC Output', 'OQC In-Line待判', 'OQC In-Line報廢', 'OQC In-Line解Hold', 'OQC Off-Line待判', 'OQC Off-Line報廢', 'OQC Off-Line解Hold', 'OQC Yield(%)', 
        'Total Input', 'Total Output', 'Total Yield(%)'
    ]);

    // Data Rows
    foreach ($table_data as $row) {
        fputcsv($output, [
            $row['date'],
            $row['clh_m'], $row['clh_p'], $row['clh_3a'], $row['clh_3b'], $row['clh_4a'], $row['clh_4b'], $row['clh_7c'], $row['clh_7a'], $row['clh_op'], $row['clh_os'], $row['clh_ou'], $row['clh_y'],
            $row['asm_m'], $row['asm_p'], $row['asm_3a'], $row['asm_3b'], $row['asm_4a'], $row['asm_4b'], $row['asm_7c'], $row['asm_7a'], $row['asm_op'], $row['asm_os'], $row['asm_ou'], $row['asm_y'],
            $row['oqc_i'], $row['oqc_o'], $row['oqc_d_in'], $row['oqc_scrap_in'], $row['oqc_uh_in'], $row['oqc_d_off'], $row['oqc_scrap_off'], $row['oqc_uh_off'], $row['oqc_y'],
            $row['tot_y_i'], $row['tot_y_o'], $row['tot_y']
        ]);
    }

    // Total Row for CSV
    fputcsv($output, [
        'Total',
        $table_totals['clh_m'], $table_totals['clh_p'], $table_totals['clh_3a'], $table_totals['clh_3b'], $table_totals['clh_4a'], $table_totals['clh_4b'], $table_totals['clh_7c'], $table_totals['clh_7a'], $table_totals['clh_op'], $table_totals['clh_os'], $table_totals['clh_ou'], $avg_clh_yield,
        $table_totals['asm_m'], $table_totals['asm_p'], $table_totals['asm_3a'], $table_totals['asm_3b'], $table_totals['asm_4a'], $table_totals['asm_4b'], $table_totals['asm_7c'], $table_totals['asm_7a'], $table_totals['asm_op'], $table_totals['asm_os'], $table_totals['asm_ou'], $avg_asm_yield,
        $table_totals['oqc_i'], $table_totals['oqc_o'], $table_totals['oqc_d_in'], $table_totals['oqc_scrap_in'], $table_totals['oqc_uh_in'], $table_totals['oqc_d_off'], $table_totals['oqc_scrap_off'], $table_totals['oqc_uh_off'], $avg_oqc_yield,
        $table_totals['tot_y_i'], $table_totals['tot_y_o'], $avg_total_yield
    ]);

    fclose($output);
    exit;
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>Production Summary Dashboard</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <script src="../js/chart.js"></script>
    <style>
        .sticky-col { position: sticky; left: 0; z-index: 20; background-color: #f3f4f6; }
    </style>
</head>
<body class="bg-gray-50 text-gray-800">

<div class="w-full px-6 py-8">
    <div class="flex justify-between items-center mb-6 border-b pb-4">
        <h1 class="text-3xl font-extrabold text-gray-900">📊 生產總結與良率監控看板</h1>
        <form method="get" class="flex items-center space-x-3 bg-white p-3 rounded-lg shadow-sm border border-gray-200">
            <select name="mode" class="border rounded px-3 py-2 bg-gray-50 font-medium" onchange="window.location.href='?mode=' + this.value;">
                <option value="daily" <?php echo $mode == 'daily' ? 'selected' : ''; ?>>日視角 (Daily)</option>
                <option value="monthly" <?php echo $mode == 'monthly' ? 'selected' : ''; ?>>月視角 (Monthly)</option>
            </select>
            
            <input type="<?php echo $input_type; ?>" name="start" value="<?php echo $input_start; ?>" class="border rounded px-3 py-2">
            <span class="text-gray-500">-</span>
            <input type="<?php echo $input_type; ?>" name="end" value="<?php echo $input_end; ?>" class="border rounded px-3 py-2">
            
            <button type="submit" class="bg-indigo-600 text-white px-5 py-2 rounded-md font-bold hover:bg-indigo-700 transition">查詢</button>
            <button type="submit" name="export" value="1" class="bg-green-600 text-white px-5 py-2 rounded-md font-bold hover:bg-green-700 transition">匯出 CSV</button>
        </form>
    </div>
    
    <div class="mb-6 p-4 bg-blue-50 border-l-4 border-blue-500 text-blue-700 rounded-r-md shadow-sm flex items-start">
        <svg class="w-5 h-5 mr-3 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
        </svg>
        <div class="text-sm">
            <p class="font-bold mb-1">💡 數據計算邏輯說明：</p>
            <p><strong>月視角 (Monthly)</strong> 顯示為單月內不重複之「實際淨產出批數」。若同一批料發生跨日處理或重工，在 <strong>日視角 (Daily)</strong> 中會被每日重複計算，因此「日視角之各日加總」通常會大於或等於「月視角之總數」，此為正常現象。</p>
        </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-8 items-stretch">
        
        <div class="bg-white rounded-2xl p-4 shadow-sm border border-gray-100 relative overflow-hidden group hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex flex-col justify-between">
            <div class="absolute -right-8 -top-8 w-24 h-24 bg-purple-50 rounded-full opacity-80 group-hover:scale-125 transition-transform duration-500"></div>
            <div class="relative z-10 mb-4">
                <div class="flex items-center gap-2 mb-2">
                    <div class="w-1.5 h-3.5 bg-purple-500 rounded-full"></div>
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wide">Total CLH Output</p>
                </div>
                <div class="flex items-baseline gap-1 mt-1">
                    <h3 class="text-3xl font-black text-gray-800"><?php echo number_format($net_clh_output); ?></h3>
                    <span class="text-xs font-semibold text-gray-400">pcs</span>
                </div>
            </div>
            <div class="relative z-10 bg-gray-50 rounded-lg p-2.5 border border-gray-100/80 mt-auto">
                <p class="text-[10px] text-gray-500 leading-relaxed font-medium">
                    1.2 - 2.1.1 - 2.1.2<br>+ 2.2.3 + 3.3
                </p>
            </div>
        </div>
        
        <div class="bg-white rounded-2xl p-4 shadow-sm border border-gray-100 relative overflow-hidden group hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex flex-col justify-between">
            <div class="absolute -right-8 -top-8 w-24 h-24 bg-indigo-50 rounded-full opacity-80 group-hover:scale-125 transition-transform duration-500"></div>
            <div class="relative z-10 mb-4">
                <div class="flex items-center gap-2 mb-2">
                    <div class="w-1.5 h-3.5 bg-indigo-500 rounded-full"></div>
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wide">Avg CLH Yield</p>
                </div>
                <div class="flex items-baseline gap-1 mt-1">
                    <h3 class="text-3xl font-black text-gray-800"><?php echo number_format($avg_clh_yield, 2); ?></h3>
                    <span class="text-sm font-bold text-indigo-500">%</span>
                </div>
            </div>
            <div class="relative z-10 bg-gray-50 rounded-lg p-2.5 border border-gray-100/80 mt-auto">
                <p class="text-[10px] text-gray-500 leading-relaxed font-medium">
                    Total CLH Output / <br>( 1.1 + 3.1 + 3.2 + 3.3 )
                </p>
            </div>
        </div>

        <div class="bg-white rounded-2xl p-4 shadow-sm border border-gray-100 relative overflow-hidden group hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex flex-col justify-between">
            <div class="absolute -right-8 -top-8 w-24 h-24 bg-blue-50 rounded-full opacity-80 group-hover:scale-125 transition-transform duration-500"></div>
            <div class="relative z-10 mb-4">
                <div class="flex items-center gap-2 mb-2">
                    <div class="w-1.5 h-3.5 bg-blue-500 rounded-full"></div>
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wide">Total ASM Output</p>
                </div>
                <div class="flex items-baseline gap-1 mt-1">
                    <h3 class="text-3xl font-black text-gray-800"><?php echo number_format($net_asm_output); ?></h3>
                    <span class="text-xs font-semibold text-gray-400">pcs</span>
                </div>
            </div>
            <div class="relative z-10 bg-gray-50 rounded-lg p-2.5 border border-gray-100/80 mt-auto">
                <p class="text-[10px] text-gray-500 leading-relaxed font-medium">
                    1.2 - 2.1.1 - 2.1.2<br>+ 2.2.3 + 3.3
                </p>
            </div>
        </div>

        <div class="bg-white rounded-2xl p-4 shadow-sm border border-gray-100 relative overflow-hidden group hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex flex-col justify-between">
            <div class="absolute -right-8 -top-8 w-24 h-24 bg-sky-50 rounded-full opacity-80 group-hover:scale-125 transition-transform duration-500"></div>
            <div class="relative z-10 mb-4">
                <div class="flex items-center gap-2 mb-2">
                    <div class="w-1.5 h-3.5 bg-sky-500 rounded-full"></div>
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wide">Avg ASM Yield</p>
                </div>
                <div class="flex items-baseline gap-1 mt-1">
                    <h3 class="text-3xl font-black text-gray-800"><?php echo number_format($avg_asm_yield, 2); ?></h3>
                    <span class="text-sm font-bold text-sky-500">%</span>
                </div>
            </div>
            <div class="relative z-10 bg-gray-50 rounded-lg p-2.5 border border-gray-100/80 mt-auto">
                <p class="text-[10px] text-gray-500 leading-relaxed font-medium">
                    Total ASM Output / <br>( 1.1 + 3.1 + 3.2 + 3.3 )
                </p>
            </div>
        </div>

        <div class="bg-emerald-50/40 rounded-2xl p-4 shadow-sm border border-emerald-100 relative overflow-hidden group hover:shadow-md hover:border-emerald-300 transition-all duration-300 flex flex-col justify-between">
            <div class="absolute -right-8 -top-8 w-24 h-24 bg-emerald-100/50 rounded-full opacity-50 group-hover:scale-125 transition-transform duration-500"></div>
            <div class="relative z-10 mb-4">
                <div class="flex items-center gap-2 mb-2">
                    <div class="w-1.5 h-3.5 bg-emerald-500 rounded-full shadow-sm"></div>
                    <p class="text-xs font-extrabold text-emerald-800 uppercase tracking-wider">Final Yield</p>
                </div>
                <div class="flex items-baseline gap-1 mt-1">
                    <h3 class="text-3xl font-black text-gray-900"><?php echo number_format($avg_oqc_yield, 2); ?></h3>
                    <span class="text-xl font-bold text-emerald-600">%</span>
                </div>
            </div>
            <div class="relative z-10 bg-white/70 rounded-lg p-2.5 border border-emerald-100/80 mt-auto">
                <p class="text-[10px] text-emerald-700 leading-relaxed font-semibold">
                    ( 1.2 - 2.1 - 2.2 + 3.3 ) <br>/ ( 1.1 + 3.1 + 3.2 + 3.3 )
                </p>
            </div>
        </div> 

        <div class="bg-gradient-to-br from-blue-600 to-indigo-800 rounded-2xl p-4 shadow-md border border-blue-500 relative overflow-hidden group hover:shadow-xl hover:-translate-y-1 transition-all duration-300 flex flex-col justify-between">
            <div class="absolute -right-8 -top-8 w-32 h-32 bg-white/10 rounded-full opacity-50 group-hover:scale-125 transition-transform duration-500"></div>
            <div class="absolute -bottom-8 -left-8 w-24 h-24 bg-black/10 rounded-full opacity-50"></div>
            <div class="relative z-10 mb-4">
                <div class="flex items-center gap-2 mb-2">
                    <div class="w-1.5 h-3.5 bg-blue-300 rounded-full shadow-[0_0_8px_rgba(147,197,253,0.8)]"></div>
                    <p class="text-xs font-extrabold text-blue-50 uppercase tracking-wider drop-shadow-sm">Total Yield</p>
                </div>
                <div class="flex items-baseline gap-1 mt-1">
                    <h3 class="text-3xl font-black text-white drop-shadow-md"><?php echo number_format($avg_total_yield, 2); ?></h3>
                    <span class="text-xl font-bold text-blue-200">%</span>
                </div>
            </div>
            <div class="relative z-10 bg-black/15 rounded-lg p-2.5 border border-white/10 mt-auto backdrop-blur-sm">
                <p class="text-[10px] text-blue-100 leading-relaxed font-medium">
                    ( 1.2 - 2.1 - 2.2 + 3.3 ) <br>/ 7.1 (CLH_1.1)
                </p>
            </div>
        </div>
        
    </div>
        
</div> 

    <div class="bg-white rounded-xl shadow p-6 mb-8 border border-gray-100">
        <h3 class="text-lg font-bold mb-4 text-gray-700 border-l-4 border-indigo-500 pl-3">產出與良率趨勢 (Trend Analysis)</h3>
        <div class="relative h-80">
            <canvas id="trendChart"></canvas>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow overflow-hidden border border-gray-200 mb-8">
        <h3 class="text-lg font-bold p-3 bg-gray-50 text-gray-700 border-b border-gray-200 pl-4 border-l-4 border-l-blue-500">1-A. CLH 機台生產與 Issue 明細</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm text-center border-collapse">
                <thead class="bg-gray-100 text-gray-700 font-bold border-b border-gray-300">
                    <tr>
                        <th rowspan="4" class="px-3 py-3 align-middle border-r border-b sticky-col border-gray-300">日期<br>(Date)</th>
                        <th colspan="12" class="px-3 py-2 bg-blue-100 border-r border-b border-gray-300 text-blue-800 text-base">CLH Station</th>
                    </tr>
                    <tr>
                        <th colspan="2" class="px-2 py-1 bg-blue-50 border-r border-b border-blue-200 text-blue-800 text-sm">1. 生產 (Production)</th>
                        <th colspan="6" class="px-2 py-1 bg-red-50 border-r border-b border-red-200 text-red-800 text-sm">2. In-Line Issue</th>
                        <th colspan="3" class="px-2 py-1 bg-orange-50 border-r border-b border-orange-200 text-orange-800 text-sm">3. Off-Line Issue</th>
                        <th rowspan="3" class="px-2 py-2 bg-blue-200 border-r border-b border-gray-300 text-blue-900 align-middle">YIELD</th>
                    </tr>
                    <tr>
                        <th rowspan="2" class="px-2 py-1 bg-blue-50/50 border-r border-b border-gray-200 font-medium text-xs align-middle">1.1 移入</th>
                        <th rowspan="2" class="px-2 py-1 bg-blue-50/50 border-r border-b border-gray-200 font-bold text-xs text-blue-700 align-middle">1.2 產出</th>
                        <th colspan="3" class="px-2 py-1 bg-red-50/40 border-r border-b border-red-200 font-bold text-xs text-red-700">2.1 產出內 (Production)</th>
                        <th colspan="3" class="px-2 py-1 bg-orange-50/50 border-r border-b border-orange-200 font-bold text-xs text-orange-700">2.2 僅移入 (Move In)</th>
                        <th rowspan="2" class="px-2 py-1 bg-orange-50/30 border-r border-b border-gray-200 font-medium text-xs text-orange-600 align-middle">3.1 待判</th>
                        <th rowspan="2" class="px-2 py-1 bg-orange-50/30 border-r border-b border-gray-200 font-medium text-xs text-pink-600 align-middle">3.2 報廢</th>
                        <th rowspan="2" class="px-2 py-1 bg-orange-50/30 border-r border-b border-gray-200 font-medium text-xs text-teal-600 align-middle">3.3 解Hold</th>
                    </tr>
                    <tr>
                        <th class="px-1 py-1 bg-red-50/20 border-r border-b border-gray-200 font-medium text-xs text-red-600">2.1.1 待判</th>
                        <th class="px-1 py-1 bg-red-50/20 border-r border-b border-gray-200 font-medium text-xs text-purple-600">2.1.2 報廢</th>
                        <th class="px-1 py-1 bg-red-50/20 border-r border-b border-gray-200 font-medium text-xs text-green-600">2.1.3 解Hold</th>
                        <th class="px-1 py-1 bg-orange-50/20 border-r border-b border-gray-200 font-medium text-xs text-red-500">2.2.1 待判</th>
                        <th class="px-1 py-1 bg-orange-50/20 border-r border-b border-gray-200 font-medium text-xs text-purple-500">2.2.2 報廢</th>
                        <th class="px-1 py-1 bg-orange-50/20 border-r border-b border-gray-200 font-medium text-xs text-green-500">2.2.3 解Hold</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($table_data as $r): ?>
                    <tr class="hover:bg-yellow-50 transition">
                        <td class="px-3 py-2 border-r border-gray-300 font-bold text-gray-700 sticky-col shadow-sm"><?php echo $r['date']; ?></td>
                        <td class="px-2 py-2 border-r"><?php echo $r['clh_m']; ?></td>
                        <td class="px-2 py-2 border-r font-bold text-blue-700 bg-blue-50/30"><?php echo $r['clh_p']; ?></td>
                        <td class="px-2 py-2 border-r text-red-600 bg-red-50/10"><?php echo $r['clh_3a']; ?></td>
                        <td class="px-2 py-2 border-r text-purple-600 bg-red-50/10"><?php echo $r['clh_4a']; ?></td>
                        <td class="px-2 py-2 border-r text-green-600 font-medium bg-red-50/10"><?php echo $r['clh_7c']; ?></td> 
                        <td class="px-2 py-2 border-r text-red-400 bg-orange-50/10"><?php echo $r['clh_3b']; ?></td>
                        <td class="px-2 py-2 border-r text-purple-400 bg-orange-50/10"><?php echo $r['clh_4b']; ?></td>
                        <td class="px-2 py-2 border-r text-green-500 bg-orange-50/10"><?php echo $r['clh_7a']; ?></td> 
                        <td class="px-2 py-2 border-r text-orange-500 bg-gray-50/30"><?php echo $r['clh_op']; ?></td> 
                        <td class="px-2 py-2 border-r text-pink-500 bg-gray-50/30"><?php echo $r['clh_os']; ?></td>   
                        <td class="px-2 py-2 border-r text-teal-500 bg-gray-50/30"><?php echo $r['clh_ou']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-300 font-bold text-blue-800 bg-blue-50"><?php echo $r['clh_y']; ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                    <tr class="bg-gray-200 font-extrabold text-gray-900 border-t-2 border-gray-400">
                        <td class="px-3 py-3 border-r border-gray-400 sticky-col shadow-sm text-center">總計 (Total)</td>
                        <td class="px-2 py-2 border-r border-gray-400 text-blue-900"><?php echo $table_totals['clh_m']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 font-black text-blue-900 bg-blue-100/50"><?php echo $table_totals['clh_p']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-red-800"><?php echo $table_totals['clh_3a']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-purple-800"><?php echo $table_totals['clh_4a']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-green-800"><?php echo $table_totals['clh_7c']; ?></td> 
                        <td class="px-2 py-2 border-r border-gray-400 text-red-600"><?php echo $table_totals['clh_3b']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-purple-600"><?php echo $table_totals['clh_4b']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-green-600"><?php echo $table_totals['clh_7a']; ?></td> 
                        <td class="px-2 py-2 border-r border-gray-400 text-orange-600"><?php echo $table_totals['clh_op']; ?></td> 
                        <td class="px-2 py-2 border-r border-gray-400 text-pink-600"><?php echo $table_totals['clh_os']; ?></td>   
                        <td class="px-2 py-2 border-r border-gray-400 text-teal-600"><?php echo $table_totals['clh_ou']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 font-black text-blue-900 bg-blue-100"><?php echo number_format($avg_clh_yield, 2); ?>%</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow overflow-hidden border border-gray-200 mb-8">
        <h3 class="text-lg font-bold p-3 bg-gray-50 text-gray-700 border-b border-gray-200 pl-4 border-l-4 border-l-red-500">1-B. ASM 機台生產與 Issue 明細</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm text-center border-collapse">
                <thead class="bg-gray-100 text-gray-700 font-bold border-b border-gray-300">
                    <tr>
                        <th rowspan="4" class="px-3 py-3 align-middle border-r border-b sticky-col border-gray-300">日期<br>(Date)</th>
                        <th colspan="12" class="px-3 py-2 bg-red-100 border-r border-b border-gray-300 text-red-800 text-base">ASM Station</th>
                    </tr>
                    <tr>
                        <th colspan="2" class="px-2 py-1 bg-red-50 border-r border-b border-red-200 text-red-800 text-sm">1. 生產 (Production)</th>
                        <th colspan="6" class="px-2 py-1 bg-red-50 border-r border-b border-red-200 text-red-800 text-sm">2. In-Line Issue</th>
                        <th colspan="3" class="px-2 py-1 bg-orange-50 border-r border-b border-orange-200 text-orange-800 text-sm">3. Off-Line Issue</th>
                        <th rowspan="3" class="px-2 py-2 bg-red-200 border-r border-b border-gray-300 text-red-900 align-middle">YIELD</th>
                    </tr>
                    <tr>
                        <th rowspan="2" class="px-2 py-1 bg-red-50/50 border-r border-b border-gray-200 font-medium text-xs align-middle">1.1 移入</th>
                        <th rowspan="2" class="px-2 py-1 bg-red-50/50 border-r border-b border-gray-200 font-bold text-xs text-red-700 align-middle">1.2 產出</th>
                        <th colspan="3" class="px-2 py-1 bg-red-50/40 border-r border-b border-red-200 font-bold text-xs text-red-700">2.1 產出內 (Production)</th>
                        <th colspan="3" class="px-2 py-1 bg-orange-50/50 border-r border-b border-orange-200 font-bold text-xs text-orange-700">2.2 僅移入 (Move In)</th>
                        <th rowspan="2" class="px-2 py-1 bg-orange-50/30 border-r border-b border-gray-200 font-medium text-xs text-orange-600 align-middle">3.1 待判</th>
                        <th rowspan="2" class="px-2 py-1 bg-orange-50/30 border-r border-b border-gray-200 font-medium text-xs text-pink-600 align-middle">3.2 報廢</th>
                        <th rowspan="2" class="px-2 py-1 bg-orange-50/30 border-r border-b border-gray-200 font-medium text-xs text-teal-600 align-middle">3.3 解Hold</th>
                    </tr>
                    <tr>
                        <th class="px-1 py-1 bg-red-50/20 border-r border-b border-gray-200 font-medium text-xs text-red-600">2.1.1 待判</th>
                        <th class="px-1 py-1 bg-red-50/20 border-r border-b border-gray-200 font-medium text-xs text-purple-600">2.1.2 報廢</th>
                        <th class="px-1 py-1 bg-red-50/20 border-r border-b border-gray-200 font-medium text-xs text-green-600">2.1.3 解Hold</th>
                        <th class="px-1 py-1 bg-orange-50/20 border-r border-b border-gray-200 font-medium text-xs text-red-500">2.2.1 待判</th>
                        <th class="px-1 py-1 bg-orange-50/20 border-r border-b border-gray-200 font-medium text-xs text-purple-500">2.2.2 報廢</th>
                        <th class="px-1 py-1 bg-orange-50/20 border-r border-b border-gray-200 font-medium text-xs text-green-500">2.2.3 解Hold</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($table_data as $r): ?>
                    <tr class="hover:bg-yellow-50 transition">
                        <td class="px-3 py-2 border-r border-gray-300 font-bold text-gray-700 sticky-col shadow-sm"><?php echo $r['date']; ?></td>
                        <td class="px-2 py-2 border-r"><?php echo $r['asm_m']; ?></td>
                        <td class="px-2 py-2 border-r font-bold text-red-700 bg-red-50/30"><?php echo $r['asm_p']; ?></td>
                        <td class="px-2 py-2 border-r text-red-600 bg-red-50/10"><?php echo $r['asm_3a']; ?></td>
                        <td class="px-2 py-2 border-r text-purple-600 bg-red-50/10"><?php echo $r['asm_4a']; ?></td>
                        <td class="px-2 py-2 border-r text-green-600 font-medium bg-red-50/10"><?php echo $r['asm_7c']; ?></td> 
                        <td class="px-2 py-2 border-r text-red-400 bg-orange-50/10"><?php echo $r['asm_3b']; ?></td>
                        <td class="px-2 py-2 border-r text-purple-400 bg-orange-50/10"><?php echo $r['asm_4b']; ?></td>
                        <td class="px-2 py-2 border-r text-green-500 bg-orange-50/10"><?php echo $r['asm_7a']; ?></td> 
                        <td class="px-2 py-2 border-r text-orange-500 bg-gray-50/30"><?php echo $r['asm_op']; ?></td> 
                        <td class="px-2 py-2 border-r text-pink-500 bg-gray-50/30"><?php echo $r['asm_os']; ?></td>   
                        <td class="px-2 py-2 border-r text-teal-500 bg-gray-50/30"><?php echo $r['asm_ou']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-300 font-bold text-red-800 bg-red-50"><?php echo $r['asm_y']; ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                    <tr class="bg-gray-200 font-extrabold text-gray-900 border-t-2 border-gray-400">
                        <td class="px-3 py-3 border-r border-gray-400 sticky-col shadow-sm text-center">總計 (Total)</td>
                        <td class="px-2 py-2 border-r border-gray-400 text-red-900"><?php echo $table_totals['asm_m']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 font-black text-red-900 bg-red-100/50"><?php echo $table_totals['asm_p']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-red-800"><?php echo $table_totals['asm_3a']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-purple-800"><?php echo $table_totals['asm_4a']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-green-800"><?php echo $table_totals['asm_7c']; ?></td> 
                        <td class="px-2 py-2 border-r border-gray-400 text-red-600"><?php echo $table_totals['asm_3b']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-purple-600"><?php echo $table_totals['asm_4b']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 text-green-600"><?php echo $table_totals['asm_7a']; ?></td> 
                        <td class="px-2 py-2 border-r border-gray-400 text-orange-600"><?php echo $table_totals['asm_op']; ?></td> 
                        <td class="px-2 py-2 border-r border-gray-400 text-pink-600"><?php echo $table_totals['asm_os']; ?></td>   
                        <td class="px-2 py-2 border-r border-gray-400 text-teal-600"><?php echo $table_totals['asm_ou']; ?></td>
                        <td class="px-2 py-2 border-r border-gray-400 font-black text-red-900 bg-red-100"><?php echo number_format($avg_asm_yield, 2); ?>%</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow overflow-hidden border border-gray-200 mb-8">
        <h3 class="text-lg font-bold p-3 bg-gray-50 text-gray-700 border-b border-gray-200 pl-4 border-l-4 border-l-teal-500">2. OQC 處理與最終總良率 (Final & Total Yield)</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-center border-collapse">
            <thead class="bg-gray-100 text-gray-700 font-bold border-b border-gray-300">
                <tr>
                    <th rowspan="3" class="px-4 py-3 align-middle border-r border-b sticky-col border-gray-300 min-w-[120px]">日期<br>(Date)</th>
                    <th colspan="9" class="px-3 py-2 bg-teal-100 border-r border-b border-gray-300 text-teal-800 text-base">Final Yield (OQC Processing)</th>
                    <th colspan="3" class="px-4 py-2 align-middle bg-indigo-100 text-indigo-800 border-l border-b border-gray-300 text-base">TOTAL YIELD</th>
                </tr>
                
                <tr>
                    <th colspan="2" class="px-2 py-1 bg-teal-50 border-r border-b border-teal-200 text-teal-800 text-sm">1. 生產 (Production)</th>
                    <th colspan="3" class="px-2 py-1 bg-red-50 border-r border-b border-red-200 text-red-800 text-sm">2. In-Line Issue</th>
                    <th colspan="3" class="px-2 py-1 bg-orange-50 border-r border-b border-orange-200 text-orange-800 text-sm">3. Off-Line Issue</th>
                    <th rowspan="2" class="px-2 py-2 bg-teal-200 border-r border-b border-gray-300 text-teal-900 align-middle w-24">YIELD</th>
                    
                    <th rowspan="2" class="px-2 py-2 bg-indigo-50 border-l border-r border-b border-indigo-200 text-indigo-800 align-middle w-16">Input</th>
                    <th rowspan="2" class="px-2 py-2 bg-indigo-50 border-r border-b border-indigo-200 text-indigo-800 align-middle w-16">Output</th>
                    <th rowspan="2" class="px-2 py-2 bg-indigo-200 border-r border-b border-gray-300 text-indigo-900 align-middle w-24">YIELD</th>
                </tr>

                <tr>
                    <th class="px-2 py-1 bg-teal-50/50 border-r border-b border-gray-200 font-medium text-xs align-middle">1.1 Input</th>
                    <th class="px-2 py-1 bg-teal-50/50 border-r border-b border-gray-200 font-bold text-xs text-teal-700 align-middle">1.2 Output</th>
                    
                    <th class="px-2 py-1 bg-red-50/30 border-r border-b border-gray-200 font-medium text-xs text-red-600 align-middle">2.1 待判</th>
                    <th class="px-2 py-1 bg-red-50/30 border-r border-b border-gray-200 font-medium text-xs text-purple-600 align-middle">2.2 報廢</th>
                    <th class="px-2 py-1 bg-red-50/30 border-r border-b border-gray-200 font-medium text-xs text-green-600 align-middle">2.3 解Hold</th>

                    <th class="px-2 py-1 bg-orange-50/30 border-r border-b border-gray-200 font-medium text-xs text-red-500 align-middle">3.1 待判</th>
                    <th class="px-2 py-1 bg-orange-50/30 border-r border-b border-gray-200 font-medium text-xs text-purple-500 align-middle">3.2 報廢</th>
                    <th class="px-2 py-1 bg-orange-50/30 border-r border-b border-gray-200 font-medium text-xs text-green-500 align-middle">3.3 解Hold</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($table_data as $r): ?>
                <tr class="hover:bg-yellow-50 transition">
                    <td class="px-3 py-2 border-r border-gray-300 font-bold text-gray-700 sticky-col shadow-sm"><?php echo $r['date']; ?></td>
                    
                    <td class="px-2 py-2 border-r"><?php echo $r['oqc_i']; ?></td>
                    <td class="px-2 py-2 border-r font-bold text-teal-700 bg-teal-50/30"><?php echo $r['oqc_o']; ?></td>
                    
                    <td class="px-2 py-2 border-r text-red-600 bg-red-50/10"><?php echo $r['oqc_d_in']; ?></td>
                    <td class="px-2 py-2 border-r text-purple-600 bg-red-50/10"><?php echo $r['oqc_scrap_in']; ?></td>
                    <td class="px-2 py-2 border-r text-green-600 bg-red-50/10"><?php echo $r['oqc_uh_in']; ?></td>
                    
                    <td class="px-2 py-2 border-r text-red-400 bg-orange-50/10"><?php echo $r['oqc_d_off']; ?></td>
                    <td class="px-2 py-2 border-r text-purple-400 bg-orange-50/10"><?php echo $r['oqc_scrap_off']; ?></td>
                    <td class="px-2 py-2 border-r text-green-500 bg-orange-50/10"><?php echo $r['oqc_uh_off']; ?></td>
                    
                    <td class="px-2 py-2 border-r border-gray-300 font-bold text-teal-800 bg-teal-50"><?php echo $r['oqc_y']; ?>%</td>
                    
                    <td class="px-2 py-2 border-l border-r border-gray-300 font-bold text-indigo-700 bg-indigo-50/10"><?php echo $r['tot_y_i']; ?></td>
                    <td class="px-2 py-2 border-r border-gray-300 font-bold text-indigo-700 bg-indigo-50/10"><?php echo $r['tot_y_o']; ?></td>
                    <td class="px-3 py-2 border-r border-gray-300 font-black text-indigo-800 bg-indigo-50 text-lg"><?php echo $r['tot_y']; ?>%</td>
                </tr>
                <?php endforeach; ?>

                <tr class="bg-gray-200 font-extrabold text-gray-900 border-t-2 border-gray-400">
                    <td class="px-3 py-3 border-r border-gray-400 sticky-col shadow-sm text-center">總計 (Total)</td>
                    
                    <td class="px-2 py-2 border-r border-gray-400 text-teal-900"><?php echo $table_totals['oqc_i']; ?></td>
                    <td class="px-2 py-2 border-r border-gray-400 font-black text-teal-900 bg-teal-100/50"><?php echo $table_totals['oqc_o']; ?></td>
                    
                    <td class="px-2 py-2 border-r border-gray-400 text-red-800"><?php echo $table_totals['oqc_d_in']; ?></td>
                    <td class="px-2 py-2 border-r border-gray-400 text-purple-800"><?php echo $table_totals['oqc_scrap_in']; ?></td>
                    <td class="px-2 py-2 border-r border-gray-400 text-green-800"><?php echo $table_totals['oqc_uh_in']; ?></td>
                    
                    <td class="px-2 py-2 border-r border-gray-400 text-red-600"><?php echo $table_totals['oqc_d_off']; ?></td>
                    <td class="px-2 py-2 border-r border-gray-400 text-purple-600"><?php echo $table_totals['oqc_scrap_off']; ?></td>
                    <td class="px-2 py-2 border-r border-gray-400 text-green-600"><?php echo $table_totals['oqc_uh_off']; ?></td>
                    
                    <td class="px-2 py-2 border-r border-gray-400 font-black text-teal-900 bg-teal-100"><?php echo number_format($avg_oqc_yield, 2); ?>%</td>
                    
                    <td class="px-2 py-2 border-l border-r border-gray-400 text-indigo-900 bg-indigo-100/30"><?php echo $table_totals['tot_y_i']; ?></td>
                    <td class="px-2 py-2 border-r border-gray-400 text-indigo-900 bg-indigo-100/30"><?php echo $table_totals['tot_y_o']; ?></td>
                    <td class="px-3 py-2 border-r border-gray-400 font-black text-indigo-900 bg-indigo-200 text-lg"><?php echo number_format($avg_total_yield, 2); ?>%</td>
                </tr>
            </tbody>
        </table>
    </div>

<script>
    const ctx = document.getElementById('trendChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($chart_labels); ?>,
            datasets: [
                { label: 'CLH Output', data: <?php echo json_encode($data_clh); ?>, type: 'bar', backgroundColor: 'rgba(59, 130, 246, 0.4)', yAxisID: 'y' },
                { label: 'ASM Output', data: <?php echo json_encode($data_asm); ?>, type: 'bar', backgroundColor: 'rgba(239, 68, 68, 0.4)', yAxisID: 'y' },
                { label: 'CLH Yield', data: <?php echo json_encode($yield_clh); ?>, type: 'line', borderColor: '#3b82f6', yAxisID: 'y1', tension: 0.3, pointBackgroundColor: '#fff' },
                { label: 'ASM Yield', data: <?php echo json_encode($yield_asm); ?>, type: 'line', borderColor: '#ef4444', yAxisID: 'y1', tension: 0.3, pointBackgroundColor: '#fff' },
                { label: 'TOTAL Yield', data: <?php echo json_encode($yield_total); ?>, type: 'line', borderColor: '#4338ca', yAxisID: 'y1', tension: 0.3, borderDash: [5, 5], borderWidth: 3 }
            ]
        },
        options: { 
            responsive: true, 
            maintainAspectRatio: false, 
            interaction: { mode: 'index', intersect: false },
            scales: { 
                y: { position: 'left', title: { display: true, text: 'Output Count' }, grid: { color: '#f3f4f6' } }, 
                y1: { position: 'right', min: 70, max: 100, title: { display: true, text: 'Yield (%)' }, grid: { drawOnChartArea: false } } 
            },
            plugins: {
                tooltip: { backgroundColor: 'rgba(17, 24, 39, 0.9)' }
            }
        }
    });
</script>
</body>
</html>