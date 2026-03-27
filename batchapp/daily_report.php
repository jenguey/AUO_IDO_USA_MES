<?php
// -------------------------------------------------------------------------
// 每日生產報表系統 V7.2 (6細項產出 對應 6細項良率)
// -------------------------------------------------------------------------

// --- 開啟錯誤顯示 ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// ------------------

// 1. 引入 PHPMailer
require '../../PHPMailer/src/Exception.php';
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

// 2. 資料庫連線
if (file_exists('db.php')) {
    include 'db.php';
} elseif (file_exists('../batchapp/db.php')) {
    include '../batchapp/db.php';
} else {
    @include '/share/CACHEDEV1_DATA/Web/USA/batchapp/db.php';
}

if (!isset($conn) || $conn->connect_error) {
    die("資料庫連線失敗: " . (isset($conn) ? $conn->connect_error : "未定義"));
}
$conn->set_charset("utf8mb4");

  $today = date('Y-m-d'); 
  //$today = '2026-03-16'; // 測試用日期

// =========================================================================
// Part A: 今日生產專案與工單
// =========================================================================
$project_summary = [];

$sql_proj = "
    SELECT DISTINCT p.project_name, wo.order_no
    FROM inspenction_report ir
    JOIN steel_ids si ON ir.STEEL_ID COLLATE utf8mb4_unicode_ci = si.steel_id_no COLLATE utf8mb4_unicode_ci
    JOIN work_orders wo ON si.work_order_id = wo.id
    JOIN projects p ON wo.project_id = p.id
    WHERE DATE(ir.Create_Time) = '$today'
";

try {
    $result_proj = $conn->query($sql_proj);
    if ($result_proj) {
        while ($row = $result_proj->fetch_assoc()) {
            $project_summary[] = $row;
        }
    }
} catch (\Throwable $e) { 
    error_log("Project Query Error: " . $e->getMessage());
    $project_summary[] = ['project_name' => '查詢錯誤', 'order_no' => '編碼不符'];
}

// =========================================================================
// Part B: 站點 MOVE 數量統計 (依 6 個細項狀態)
// =========================================================================
$move_counts = [
    'Z1PMCLH001'          => 0,
    'Z1PMCLH001_Clinch01' => 0,
    'Z1PMCLH002_Clinch01' => 0, 
    'Z1PMASM001'          => 0,
    'Z1PMASM001_EL01'     => 0,
    'Z1PMASM001_EL02'     => 0
];

$sql_move = "
    SELECT 
        EQP_ID, Status01, Status02, COUNT(*) as cnt
    FROM inspenction_report
    WHERE DATE(Create_Time) = '$today'
      AND EQP_ID IN ('Z1PMCLH001', 'Z1PMASM001')
    GROUP BY EQP_ID, Status01, Status02
";

try {
    $result_move = $conn->query($sql_move);
    if ($result_move) {
        while ($row = $result_move->fetch_assoc()) {
            $eqp = trim($row['EQP_ID']);
            $st1 = trim((string)$row['Status01']); 
            $st2 = trim((string)$row['Status02']);
            $cnt = intval($row['cnt']);

            if ($eqp === 'Z1PMCLH001') {
                if ($st2 === 'Steel') $move_counts['Z1PMCLH001'] += $cnt;
                if ($st1 === 'Clinch_01') $move_counts['Z1PMCLH001_Clinch01'] += $cnt;
                if ($st1 === 'Clinch_02') $move_counts['Z1PMCLH002_Clinch01'] += $cnt; 
            }

            if ($eqp === 'Z1PMASM001') {
                if ($st2 === 'Steel') $move_counts['Z1PMASM001'] += $cnt;
                if ($st1 === 'EL01' && $st2 === 'Module') $move_counts['Z1PMASM001_EL01'] += $cnt;
                if ($st1 === 'EL02' && $st2 === 'Module') $move_counts['Z1PMASM001_EL02'] += $cnt;
            }
        }
    }
} catch (\Throwable $e) {
    error_log("Move Query Error: " . $e->getMessage());
}

// =========================================================================
// Part C: 站點檢測與良率統計 (全面拆解為 6 個細項對應)
// =========================================================================
$station_names = [
    'Z1PMCLH001' => '鉚合站 (Clinching)',
    'Z1PMASM001' => '組裝站 (Assembling)'
];

$insp_details = [
    'Z1PMCLH001_Steel'    => ['total' => 0, 'ok' => 0, 'yield' => 0],
    'Z1PMCLH001_Clinch01' => ['total' => 0, 'ok' => 0, 'yield' => 0],
    'Z1PMCLH002_Clinch01' => ['total' => 0, 'ok' => 0, 'yield' => 0],
    'Z1PMASM001_Steel'    => ['total' => 0, 'ok' => 0, 'yield' => 0],
    'Z1PMASM001_EL01'     => ['total' => 0, 'ok' => 0, 'yield' => 0],
    'Z1PMASM001_EL02'     => ['total' => 0, 'ok' => 0, 'yield' => 0]
];

$sql_insp = "
        SELECT 
            EQP_ID, Status01, Status02, Inspenction_Reasult as result, COUNT(*) as cnt
        FROM inspenction_report
        WHERE DATE(Create_Time) = '$today'
        AND EQP_ID IN ('Z1PMCLH001', 'Z1PMASM001')
        GROUP BY EQP_ID, Status01, Status02, Inspenction_Reasult
";

try {
    $result_insp = $conn->query($sql_insp);
    if ($result_insp) {
        while ($row = $result_insp->fetch_assoc()) {
            $eqp = trim($row['EQP_ID']);
            $st1 = trim((string)$row['Status01']);
            $st2 = trim((string)$row['Status02']);
            $res = strtoupper(trim((string)$row['result']));
            $cnt = intval($row['cnt']);
            $is_ok = (strpos($res, 'OK') !== false);

            if ($eqp === 'Z1PMCLH001') {
                if ($st2 === 'Steel') {
                    $insp_details['Z1PMCLH001_Steel']['total'] += $cnt;
                    if ($is_ok) $insp_details['Z1PMCLH001_Steel']['ok'] += $cnt;
                }
                if ($st1 === 'Clinch_01') {
                    $insp_details['Z1PMCLH001_Clinch01']['total'] += $cnt;
                    if ($is_ok) $insp_details['Z1PMCLH001_Clinch01']['ok'] += $cnt;
                }
                if ($st1 === 'Clinch_02') {
                    $insp_details['Z1PMCLH002_Clinch01']['total'] += $cnt;
                    if ($is_ok) $insp_details['Z1PMCLH002_Clinch01']['ok'] += $cnt;
                }
            }
            if ($eqp === 'Z1PMASM001') {
                if ($st2 === 'Steel') {
                    $insp_details['Z1PMASM001_Steel']['total'] += $cnt;
                    if ($is_ok) $insp_details['Z1PMASM001_Steel']['ok'] += $cnt;
                }
                if ($st1 === 'EL01' && $st2 === 'Module') {
                    $insp_details['Z1PMASM001_EL01']['total'] += $cnt;
                    if ($is_ok) $insp_details['Z1PMASM001_EL01']['ok'] += $cnt;
                }
                if ($st1 === 'EL02' && $st2 === 'Module') {
                    $insp_details['Z1PMASM001_EL02']['total'] += $cnt;
                    if ($is_ok) $insp_details['Z1PMASM001_EL02']['ok'] += $cnt;
                }
            }
        }
    }
} catch (\Throwable $e) {}

// 計算良率
foreach ($insp_details as $k => $v) {
    if ($v['total'] > 0) {
        $insp_details[$k]['yield'] = round(($v['ok'] / $v['total']) * 100, 1);
    }
}

// =========================================================================
// Part D: 警報統計
// =========================================================================
$alarm_map = []; 
$sql_map = "SELECT alarm_group, alarm_bit, description_zh, description_en FROM alarm_mapping";
try {
    $res_map = $conn->query($sql_map);
    if ($res_map) {
        while ($row = $res_map->fetch_assoc()) {
            $desc = !empty($row['description_zh']) ? $row['description_zh'] : $row['description_en'];
            $alarm_map[$row['alarm_group']][$row['alarm_bit']] = $desc;
        }
    }
} catch (\Throwable $e) {}

$temp_stats = []; 
$data_columns = [];
for ($i = 1; $i <= 16; $i++) $data_columns[] = "Data_" . sprintf('%02d', $i);
$sql_log = "SELECT Report_Type01, " . implode(',', $data_columns) . " FROM alarm_report WHERE DATE(Create_Time) = '$today'";

try {
    $res_log = $conn->query($sql_log);
    if ($res_log) {
        while ($row = $res_log->fetch_assoc()) {
            $type = $row['Report_Type01'];
            for ($i = 1; $i <= 16; $i++) {
                $val = hexdec($row["Data_" . sprintf('%02d', $i)]);
                if ($val == 0) continue;
                for ($j = 0; $j < 16; $j++) {
                    if (($val >> $j) & 1) {
                        $name = $alarm_map[$i][$j+1] ?? "Unknown (G{$i}-B" . ($j+1) . ")";
                        if (!isset($temp_stats[$type][$name])) $temp_stats[$type][$name] = 0;
                        $temp_stats[$type][$name]++;
                    }
                }
            }
        }
    }
} catch (\Throwable $e) {}

// =========================================================================
// 檢查是否有資料，若無資料則不寄送
// =========================================================================
$total_moves = array_sum($move_counts);
$total_insps = 0;
foreach ($insp_details as $stat) {
    $total_insps += $stat['total'];
}

$has_projects = !empty($project_summary);
$has_alarms   = !empty($temp_stats);

if (!$has_projects && $total_moves == 0 && $total_insps == 0 && !$has_alarms) {
    echo "<h3 style='color:gray;'>今日 ($today) 無生產數據、無專案紀錄且無警報。</h3>";
    echo "<p>系統判定不需發送郵件，程式結束。</p>";
    if (isset($conn)) $conn->close();
    exit; 
}

//-
// =========================================================================
// 新增 Part: 儲存至本地 MySQL 與 Firebase
// =========================================================================

// 1. 準備要儲存的 JSON 資料 (確保中文正常顯示)
$projects_json     = json_encode($project_summary, JSON_UNESCAPED_UNICODE);
$move_counts_json  = json_encode($move_counts, JSON_UNESCAPED_UNICODE);
$insp_details_json = json_encode($insp_details, JSON_UNESCAPED_UNICODE);
$alarms_json       = json_encode($temp_stats, JSON_UNESCAPED_UNICODE);

// 2. 寫入本地 MySQL 資料庫 (支援重複執行更新)
$sql_save = "
    INSERT INTO daily_reports_summary 
    (report_date, projects_json, move_counts_json, insp_details_json, alarms_json, created_at) 
    VALUES (?, ?, ?, ?, ?, NOW())
    ON DUPLICATE KEY UPDATE 
    projects_json = VALUES(projects_json),
    move_counts_json = VALUES(move_counts_json),
    insp_details_json = VALUES(insp_details_json),
    alarms_json = VALUES(alarms_json)
";

try {
    $stmt = $conn->prepare($sql_save);
    if ($stmt) {
        $stmt->bind_param("sssss", $today, $projects_json, $move_counts_json, $insp_details_json, $alarms_json);
        $stmt->execute();
        $stmt->close();
        error_log("[$today] 本地資料庫儲存成功");
    } else {
        error_log("本地資料庫 Prepare 失敗: " . $conn->error);
    }
} catch (\Throwable $e) {
    error_log("本地資料庫儲存異常: " . $e->getMessage());
}

// // 3. 發送資料至 Firebase Realtime Database
// $firebase_secret = 'CwIzntJy6wjMAHNqQ4VBpiDSGDVzYqeMDc4bnj1l';
// $firebase_url = "https://idodb-4b254-default-rtdb.asia-southeast1.firebasedatabase.app/daily_reports/{$today}.json?auth={$firebase_secret}";

// $firebase_data = [
//     'report_date'  => $today,
//     'projects'     => $project_summary,
//     'move_counts'  => $move_counts,
//     'insp_details' => $insp_details,
//     'alarms'       => $temp_stats,
//     'updated_at'   => date('Y-m-d H:i:s')
// ];

// // 使用 cURL 發送 PUT 請求
// $ch = curl_init();
// curl_setopt($ch, CURLOPT_URL, $firebase_url);
// curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
// curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "PUT"); // 使用 PUT 會自動覆蓋當天舊資料，保持最新
// curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($firebase_data, JSON_UNESCAPED_UNICODE));
// curl_setopt($ch, CURLOPT_HTTPHEADER, [
//     'Content-Type: application/json'
// ]);
// // 關閉 SSL 驗證以防本地端報錯
// curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
// curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

// $firebase_response = curl_exec($ch);
// $firebase_http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
// curl_close($ch);

// // if ($firebase_http_code == 200) {
// //     error_log("[$today] Firebase 傳送成功");
// // } else {
// //     error_log("[$today] Firebase 傳送失敗，HTTP Code: $firebase_http_code, Response: $firebase_response");
// // }

// // 將原本隱藏的 log 改為直接輸出在網頁上，方便我們除錯
// if ($firebase_http_code == 200) {
//     echo "<h3 style='color:blue;'>Firebase 傳送成功！</h3>";
// } else {
//     echo "<div style='border: 2px solid red; padding: 15px; margin-bottom: 20px;'>";
//     echo "<h3 style='color:red; margin-top:0;'>Firebase 傳送失敗 ❌</h3>";
//     echo "<p><b>HTTP Code:</b> $firebase_http_code</p>";
//     echo "<p><b>Firebase 回應:</b> $firebase_response</p>";
//     if ($curl_error) {
//         echo "<p><b>cURL 網路錯誤:</b> $curl_error</p>";
//     }
//     echo "</div>";
// }

// 3. 發送資料至 Firebase Realtime Database
$firebase_secret = 'CwIzntJy6wjMAHNqQ4VBpiDSGDVzYqeMDc4bnj1l';
$firebase_url = "https://idodb-4b254-default-rtdb.asia-southeast1.firebasedatabase.app/daily_reports/{$today}.json?auth={$firebase_secret}";

// 原始準備上傳的資料
$raw_firebase_data = [
    'report_date'  => $today,
    'projects'     => $project_summary,
    'move_counts'  => $move_counts,
    'insp_details' => $insp_details,
    'alarms'       => $temp_stats,
    'updated_at'   => date('Y-m-d H:i:s')
];

// 【新增功能】過濾 Firebase 不允許的特殊字元 (.$#[]/)
function sanitize_firebase_keys($data) {
    if (!is_array($data)) return $data;
    $result = [];
    foreach ($data as $key => $value) {
        // 將非法字元替換為底線 '_'
        $safe_key = str_replace(['.', '$', '#', '[', ']', '/'], '_', $key);
        // 避免轉換後變成空字串
        if (trim((string)$safe_key) === '') $safe_key = 'unknown_key';
        
        // 遞迴處理多維陣列
        $result[$safe_key] = sanitize_firebase_keys($value);
    }
    return $result;
}

// 執行過濾
$firebase_data = sanitize_firebase_keys($raw_firebase_data);

// 使用 cURL 發送 PUT 請求
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $firebase_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "PUT"); 
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($firebase_data, JSON_UNESCAPED_UNICODE));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json'
]);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

$firebase_response = curl_exec($ch);
$firebase_http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch); // 確保變數有確實抓取
curl_close($ch);

// 將原本隱藏的 log 改為直接輸出在網頁上
if ($firebase_http_code == 200) {
    echo "<h3 style='color:blue;'>Firebase 傳送成功！🎉</h3>";
} else {
    echo "<div style='border: 2px solid red; padding: 15px; margin-bottom: 20px;'>";
    echo "<h3 style='color:red; margin-top:0;'>Firebase 傳送失敗 ❌</h3>";
    echo "<p><b>HTTP Code:</b> $firebase_http_code</p>";
    echo "<p><b>Firebase 回應:</b> $firebase_response</p>";
    if ($curl_error) {
        echo "<p><b>cURL 網路錯誤:</b> $curl_error</p>";
    }
    echo "</div>";
}


// -------------------------------------------------------------------------
// (原本的 Part E 程式碼接續在下方)


// =========================================================================
// Part E: 產生 Email HTML (完美對齊版)
// =========================================================================
// =========================================================================
// Part E: 產生 Email HTML (橫向對齊 + OK/NG顯示)
// =========================================================================
$mail_content = "
<html>
<head>
<style>
    body { font-family: 'Segoe UI', Arial, sans-serif; line-height: 1.6; color: #333; }
    .container { max-width: 700px; margin: 0 auto; padding: 20px; border: 1px solid #eee; box-shadow: 0 0 10px rgba(0,0,0,0.05); }
    .header { background: #2c3e50; color: #fff; padding: 20px; text-align: center; border-radius: 6px 6px 0 0; }
    .header h2 { margin: 0; font-size: 24px; }
    .header p { margin: 5px 0 0; opacity: 0.8; }
    .card { background: #fff; margin-bottom: 20px; border: 1px solid #ddd; border-radius: 4px; overflow: hidden; }
    .card-header { background: #f8f9fa; padding: 10px 15px; border-bottom: 1px solid #ddd; font-weight: bold; color: #007bff; }
    .card-body { padding: 15px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
    th { background-color: #f1f3f5; color: #495057; font-weight: 600; }
    .yield-high { color: #28a745; }
    .yield-mid  { color: #ffc107; }
    .yield-low  { color: #dc3545; }
    .proj-tag { display: inline-block; background: #e3f2fd; color: #0d47a1; padding: 4px 8px; border-radius: 4px; font-size: 13px; margin-right: 5px; }
    .ok-text { color: #28a745; font-weight: bold; }
    .ng-text { color: #dc3545; font-weight: bold; }
</style>
</head>
<body>
<div class='container'>
    <div class='header'>
        <h2>每日生產概況 (Daily Report)</h2>
        <p>$today</p>
    </div>

    <div class='card'>
        <div class='card-header'>📂 今日執行專案 (Active Projects)</div>
        <div class='card-body'>
";

if (count($project_summary) > 0) {
    foreach ($project_summary as $proj) {
        $pname = $proj['project_name'];
        $ord   = $proj['order_no'];
        $mail_content .= "<div style='margin-bottom:8px;'><span class='proj-tag'>專案</span> <b>$pname</b> <span style='color:#666; margin-left:10px;'>(工單: $ord)</span></div>";
    }
} else {
    $mail_content .= "<p style='color:#888;'>今日無明確專案紀錄 (或尚未建立浪板關聯)。</p>";
}

$mail_content .= "
        </div>
    </div>

    <div class='card'>
        <div class='card-header'>🏭 站點效率統計 (Station Statistics)</div>
        <div class='card-body' style='padding:0;'>
            <table>
                <thead>
                    <tr>
                        <th width='30%'>站點名稱</th>
                        <th width='20%' style='text-align:center'>Total Move<br><span style='font-size:11px;font-weight:normal'>(產出量)</span></th>
                        <th width='25%' style='text-align:center'>OK / NG 數量<br><span style='font-size:11px;font-weight:normal'>(OK / NG)</span></th>
                        <th width='25%' style='text-align:center'>檢測良率<br><span style='font-size:11px;font-weight:normal'>(Yield Rate)</span></th>
                    </tr>
                </thead>
                <tbody>
";

foreach (['Z1PMCLH001', 'Z1PMASM001'] as $eqp) {
    $s_name = $station_names[$eqp];

    if ($eqp === 'Z1PMCLH001') {
        // Move 資料
        $m_steel = number_format($move_counts['Z1PMCLH001']);
        $m_c1    = number_format($move_counts['Z1PMCLH001_Clinch01']);
        $m_c2    = number_format($move_counts['Z1PMCLH002_Clinch01']);
        
        // OK / NG 資料計算與格式化
        $ok_steel = $insp_details['Z1PMCLH001_Steel']['ok'];
        $ng_steel = $insp_details['Z1PMCLH001_Steel']['total'] - $ok_steel;
        $i_steel  = ($insp_details['Z1PMCLH001_Steel']['total'] > 0) ? "<span class='ok-text'>{$ok_steel}</span> / <span class='ng-text'>{$ng_steel}</span>" : "-";

        $ok_c1 = $insp_details['Z1PMCLH001_Clinch01']['ok'];
        $ng_c1 = $insp_details['Z1PMCLH001_Clinch01']['total'] - $ok_c1;
        $i_c1  = ($insp_details['Z1PMCLH001_Clinch01']['total'] > 0) ? "<span class='ok-text'>{$ok_c1}</span> / <span class='ng-text'>{$ng_c1}</span>" : "-";

        $ok_c2 = $insp_details['Z1PMCLH002_Clinch01']['ok'];
        $ng_c2 = $insp_details['Z1PMCLH002_Clinch01']['total'] - $ok_c2;
        $i_c2  = ($insp_details['Z1PMCLH002_Clinch01']['total'] > 0) ? "<span class='ok-text'>{$ok_c2}</span> / <span class='ng-text'>{$ng_c2}</span>" : "-";
        
        // Yield 資料與樣式處理
        $y_steel_val = $insp_details['Z1PMCLH001_Steel']['yield'];
        $y_c1_val    = $insp_details['Z1PMCLH001_Clinch01']['yield'];
        $y_c2_val    = $insp_details['Z1PMCLH002_Clinch01']['yield'];
        
        $c_steel = ($y_steel_val >= 98) ? 'yield-high' : (($y_steel_val >= 90) ? 'yield-mid' : 'yield-low');
        $c_c1    = ($y_c1_val >= 98) ? 'yield-high' : (($y_c1_val >= 90) ? 'yield-mid' : 'yield-low');
        $c_c2    = ($y_c2_val >= 98) ? 'yield-high' : (($y_c2_val >= 90) ? 'yield-mid' : 'yield-low');
        
        $y_steel = ($insp_details['Z1PMCLH001_Steel']['total'] > 0) ? $y_steel_val . "%" : "-";
        $y_c1    = ($insp_details['Z1PMCLH001_Clinch01']['total'] > 0) ? $y_c1_val . "%" : "-";
        $y_c2    = ($insp_details['Z1PMCLH002_Clinch01']['total'] > 0) ? $y_c2_val . "%" : "-";

        $mail_content .= "
            <tr>
                <td rowspan='3' style='vertical-align:middle; border-bottom:2px solid #ddd;'>
                    <b>$s_name</b><div style='font-size:11px;color:#999'>$eqp</div>
                </td>
                <td><span style='color:#666; display:inline-block; width:75px;'>Steel:</span> <b>{$m_steel}</b></td>
                <td style='text-align:center;'>{$i_steel}</td>
                <td style='text-align:center; font-weight:bold;' class='{$c_steel}'>{$y_steel}</td>
            </tr>
            <tr>
                <td><span style='color:#666; display:inline-block; width:75px;'>Clinch_01:</span> <b>{$m_c1}</b></td>
                <td style='text-align:center;'>{$i_c1}</td>
                <td style='text-align:center; font-weight:bold;' class='{$c_c1}'>{$y_c1}</td>
            </tr>
            <tr>
                <td style='border-bottom:2px solid #ddd;'><span style='color:#666; display:inline-block; width:75px;'>Clinch_02:</span> <b>{$m_c2}</b></td>
                <td style='text-align:center; border-bottom:2px solid #ddd;'>{$i_c2}</td>
                <td style='text-align:center; font-weight:bold; border-bottom:2px solid #ddd;' class='{$c_c2}'>{$y_c2}</td>
            </tr>
        ";

    } elseif ($eqp === 'Z1PMASM001') {
        // Move 資料
        $m_steel = number_format($move_counts['Z1PMASM001']);
        $m_el1   = number_format($move_counts['Z1PMASM001_EL01']);
        $m_el2   = number_format($move_counts['Z1PMASM001_EL02']);
        
        // OK / NG 資料計算與格式化
        $ok_steel = $insp_details['Z1PMASM001_Steel']['ok'];
        $ng_steel = $insp_details['Z1PMASM001_Steel']['total'] - $ok_steel;
        $i_steel  = ($insp_details['Z1PMASM001_Steel']['total'] > 0) ? "<span class='ok-text'>{$ok_steel}</span> / <span class='ng-text'>{$ng_steel}</span>" : "-";

        $ok_el1 = $insp_details['Z1PMASM001_EL01']['ok'];
        $ng_el1 = $insp_details['Z1PMASM001_EL01']['total'] - $ok_el1;
        $i_el1  = ($insp_details['Z1PMASM001_EL01']['total'] > 0) ? "<span class='ok-text'>{$ok_el1}</span> / <span class='ng-text'>{$ng_el1}</span>" : "-";

        $ok_el2 = $insp_details['Z1PMASM001_EL02']['ok'];
        $ng_el2 = $insp_details['Z1PMASM001_EL02']['total'] - $ok_el2;
        $i_el2  = ($insp_details['Z1PMASM001_EL02']['total'] > 0) ? "<span class='ok-text'>{$ok_el2}</span> / <span class='ng-text'>{$ng_el2}</span>" : "-";
        
        // Yield 資料與樣式處理
        $y_steel_val = $insp_details['Z1PMASM001_Steel']['yield'];
        $y_el1_val   = $insp_details['Z1PMASM001_EL01']['yield'];
        $y_el2_val   = $insp_details['Z1PMASM001_EL02']['yield'];
        
        $c_steel = ($y_steel_val >= 98) ? 'yield-high' : (($y_steel_val >= 90) ? 'yield-mid' : 'yield-low');
        $c_el1   = ($y_el1_val >= 98) ? 'yield-high' : (($y_el1_val >= 90) ? 'yield-mid' : 'yield-low');
        $c_el2   = ($y_el2_val >= 98) ? 'yield-high' : (($y_el2_val >= 90) ? 'yield-mid' : 'yield-low');
        
        $y_steel = ($insp_details['Z1PMASM001_Steel']['total'] > 0) ? $y_steel_val . "%" : "-";
        $y_el1   = ($insp_details['Z1PMASM001_EL01']['total'] > 0) ? $y_el1_val . "%" : "-";
        $y_el2   = ($insp_details['Z1PMASM001_EL02']['total'] > 0) ? $y_el2_val . "%" : "-";

        $mail_content .= "
            <tr>
                <td rowspan='3' style='vertical-align:middle; border-bottom:2px solid #ddd;'>
                    <b>$s_name</b><div style='font-size:11px;color:#999'>$eqp</div>
                </td>
                <td><span style='color:#666; display:inline-block; width:75px;'>Steel:</span> <b>{$m_steel}</b></td>
                <td style='text-align:center;'>{$i_steel}</td>
                <td style='text-align:center; font-weight:bold;' class='{$c_steel}'>{$y_steel}</td>
            </tr>
            <tr>
                <td><span style='color:#666; display:inline-block; width:75px;'>EL01:</span> <b>{$m_el1}</b></td>
                <td style='text-align:center;'>{$i_el1}</td>
                <td style='text-align:center; font-weight:bold;' class='{$c_el1}'>{$y_el1}</td>
            </tr>
            <tr>
                <td style='border-bottom:2px solid #ddd;'><span style='color:#666; display:inline-block; width:75px;'>EL02:</span> <b>{$m_el2}</b></td>
                <td style='text-align:center; border-bottom:2px solid #ddd;'>{$i_el2}</td>
                <td style='text-align:center; font-weight:bold; border-bottom:2px solid #ddd;' class='{$c_el2}'>{$y_el2}</td>
            </tr>
        ";
    }
}

$mail_content .= "
                </tbody>
            </table>
        </div>
    </div>

    <div class='card'>
        <div class='card-header'>⚠️ 異常警報摘要 (Top Issues)</div>
        <div class='card-body'>
";

if (!empty($temp_stats['Alarm']) || !empty($temp_stats['Warning'])) {
    $mail_content .= "<table style='font-size:13px;'>";
    foreach (['Alarm', 'Warning'] as $type) {
        if (!empty($temp_stats[$type])) {
            arsort($temp_stats[$type]);
            $top3 = array_slice($temp_stats[$type], 0, 3);
            $color = ($type == 'Alarm') ? '#dc3545' : '#ffc107';
            foreach ($top3 as $name => $cnt) {
                $mail_content .= "<tr><td style='border:none; padding:4px;'><span style='color:$color; font-weight:bold;'>[$type]</span> $name</td><td style='border:none; text-align:right; padding:4px;'>$cnt 次</td></tr>";
            }
        }
    }
    $mail_content .= "</table>";
} else {
    $mail_content .= "<p style='color:#28a745;'>✅ 今日設備運行順暢，無異常。</p>";
}

$mail_content .= "
        </div>
    </div>
    <p style='text-align:center; color:#999; font-size:12px;'>Generated by Daily Report System V7.2</p>
</div>
</body>
</html>
";

// =========================================================================
// Part F: 發送
// =========================================================================
$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'auominyisung@gmail.com'; 
    $mail->Password   = 'ysab icct efsc xahw';   
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    $mail->Port       = 465;
    $mail->CharSet    = 'UTF-8';

    $mail->setFrom('auominyisung@gmail.com', 'Production Report');
    $mail->addAddress('auominyisung@gmail.com');
    $mail->addAddress('minyi.sung@auo.com', 'Minyi');
    $mail->addAddress('jenguey.jang@auo.com', 'Jenguey');  
    $mail->addAddress('jerry.chu@auo.com', 'Jerry');  
    $mail->addAddress('chinchuanchang@auo.com', 'chinchuanchang');  
    //$mail->addAddress('tigermjyang@auo.com', 'tigermjyang');  
    $mail->addAddress('ericygfan@auo.com', 'ericygfan');  

    $mail->isHTML(true);
    $mail->Subject = "生產日報表 [{$today}] - 專案與良率概況";
    $mail->Body    = $mail_content;

    $mail->send();
    echo "<h2 style='color:green;'>報表發送成功！</h2>";
    echo "<p>已全面升級為 6 項產出對應 6 項良率排版。</p>";

} catch (\Throwable $e) { 
    echo "發送失敗: {$mail->ErrorInfo} / " . $e->getMessage();
}

if (isset($conn)) $conn->close();
?>