<?php
/**
 * ETL Summary Generator for TS-855X QTS
 * Environment: PHP 8.2.27 / MariaDB 5.5.68
 * Version: Production 2.3 (Enhanced: Full COA & Logistics Data Extraction from glass_info_f)
 */

// 1. 資料庫連線 | Database Connection
include '../batchapp/db.php';
set_time_limit(600); 

// 2. 初始化/檢查目標資料表
$createTableSql = "
CREATE TABLE IF NOT EXISTS `module_summary_etl` (
  `module_id` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '模組 ID',
  `steel_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '浪板 ID (STEEL_ID)',
  `project_name` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '工程名稱',
  `engineering_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '工程號碼',
  `po_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'PO 號碼',
  `order_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '工單號碼',
  `el_result` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'EL 檢測結果',
  `riveting_result` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '卯合檢測結果',
  `location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '位置資訊',
  `sn_9g` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'SN 9G',
  `material_info` text COLLATE utf8mb4_unicode_ci COMMENT '用料資訊 (JSON)',
  `packing_list_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '裝箱單號',
  `shipment_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '裝車出貨單號',
  `time_clh` datetime DEFAULT NULL COMMENT 'Z1PMCLH001 過站時間',
  `time_asm` datetime DEFAULT NULL COMMENT 'Z1PMASM001 過站時間',
  `defect_info` text COLLATE utf8mb4_unicode_ci COMMENT '缺陷與判定狀態(JSON)',
  `coa_info` text COLLATE utf8mb4_unicode_ci COMMENT '原始電性資料(JSON)',
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`module_id`),
  KEY `idx_steel` (`steel_id`),
  KEY `idx_project` (`engineering_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";
if (!$conn->query($createTableSql)) die("Table creation failed: " . $conn->error);

// 自動檢查並補齊新擴充的欄位
$new_cols = [
    'sn_9g' => "varchar(100) DEFAULT NULL",
    'packing_list_no' => "varchar(50) DEFAULT NULL",
    'shipment_no' => "varchar(50) DEFAULT NULL",
    'time_clh' => "datetime DEFAULT NULL",
    'time_asm' => "datetime DEFAULT NULL",
    'defect_info' => "text DEFAULT NULL",
    'coa_info' => "text DEFAULT NULL"
];
foreach ($new_cols as $col => $def) {
    $chk = $conn->query("SHOW COLUMNS FROM `module_summary_etl` LIKE '$col'");
    if ($chk && $chk->num_rows == 0) {
        $conn->query("ALTER TABLE `module_summary_etl` ADD COLUMN `$col` $def");
    }
}

function normalize_id($id) { return strtoupper(trim((string)$id)); }

// =========================================================
// 3. ETL 邏輯處理
// =========================================================
$messages = [];
$startTime = microtime(true);

try {
    // 【A. 提取主資料 (Inspenction Report)】
    $sql_ir = "SELECT Module_ID, STEEL_ID as Steel_ID, EQP_ID, Status01, Status02, 
                Inspenction_Reasult, Inspenction_Reasult_Module_No, Inspenction_Reasult_Point_No
               FROM inspenction_report 
               WHERE ((Module_ID IS NOT NULL AND Module_ID != '') OR (STEEL_ID IS NOT NULL AND STEEL_ID != ''))
               AND Create_Time >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) 
               AND Status01 = 'EL02' "; 

    $result_ir = $conn->query($sql_ir);
    $modules = []; $steel_map = []; $steel_ids_list = []; 

    if ($result_ir) {
        while ($row = $result_ir->fetch_assoc()) {
            $mid = normalize_id($row['Module_ID']);
            $sid = normalize_id($row['Steel_ID']); 
            $eqp = normalize_id($row['EQP_ID']);
            $status01 = normalize_id($row['Status01']); 
            $status02 = normalize_id($row['Status02']);
            $res = $row['Inspenction_Reasult'];
            
            if (!empty($mid)) {
                if (!isset($modules[$mid])) {
                    $modules[$mid] = [
                        'module_id' => $mid, 'steel_id' => $sid,
                        'el_result' => 'N/A', 'riveting_result' => 'N/A',
                        'location' => $row['Inspenction_Reasult_Module_No'] . '-' . $row['Inspenction_Reasult_Point_No']
                    ];
                } elseif (!empty($sid) && empty($modules[$mid]['steel_id'])) {
                    $modules[$mid]['steel_id'] = $sid;
                }
                if ($eqp === 'Z1PMASM001' && ($status01 === 'EL02' || $status02 === 'EL02')) {
                    $modules[$mid]['el_result'] = $res;
                }
            }

            if (!empty($sid)) {
                $steel_ids_list[$sid] = true;
                if ($eqp === 'Z1PMCLH001') {
                    if (($status01 === 'STEEL' || $status02 === 'STEEL') && !empty($res)) {
                        $steel_map[$sid]['riveting'] = $res;
                    }
                }
            }
        }
        $result_ir->free();
    }

    foreach ($modules as &$m) {
        $s = $m['steel_id'];
        if ($s && isset($steel_map[$s]['riveting'])) $m['riveting_result'] = $steel_map[$s]['riveting'];
    }
    unset($m);

    $sids_arr = array_keys($steel_ids_list);
    $chunks_sids = array_chunk($sids_arr, 1000);

    // 【B. 提取擴充資訊 (Project, Material, Logistics, Defects)】
    $project_data = []; $material_data = []; $logistics_data = []; $defect_data = [];
    foreach ($chunks_sids as $chunk) {
        $sids_escaped = array_map(function($val) use ($conn) { return "'" . $conn->real_escape_string($val) . "'"; }, $chunk);
        $sids_str = implode(',', $sids_escaped);
        if (empty($sids_str)) continue;

        $res_proj = $conn->query("SELECT si.steel_id_no, p.project_name, p.engineering_no, p.po_number, wo.order_no FROM steel_ids si JOIN work_orders wo ON si.work_order_id = wo.id JOIN projects p ON wo.project_id = p.id WHERE si.steel_id_no IN ($sids_str)");
        if ($res_proj) { while ($row = $res_proj->fetch_assoc()) $project_data[normalize_id($row['steel_id_no'])] = $row; $res_proj->free(); }

        $res_mat = $conn->query("SELECT steel_id_no, material_type, material_name, material_barcode FROM steel_material_usage WHERE steel_id_no IN ($sids_str)");
        if ($res_mat) {
            while ($row = $res_mat->fetch_assoc()) {
                $db_sid = normalize_id($row['steel_id_no']);
                if (!isset($material_data[$db_sid])) $material_data[$db_sid] = [];
                $material_data[$db_sid][] = ['name' => $row['material_name'], 'barcode' => $row['material_barcode']];
            }
            $res_mat->free();
        }

        $sql_logistics = "SELECT pld.steel_id_no, pl.packing_list_no, s.shipment_no 
                          FROM packing_list_details pld 
                          JOIN packing_lists pl ON pld.packing_list_id = pl.id 
                          LEFT JOIN shipment_details sd ON pl.packing_list_no = sd.packing_list_no 
                          LEFT JOIN shipments s ON sd.shipment_id = s.id 
                          WHERE pld.steel_id_no IN ($sids_str)";
        $res_log = $conn->query($sql_logistics);
        if ($res_log) {
            while ($row = $res_log->fetch_assoc()) {
                $logistics_data[normalize_id($row['steel_id_no'])] = ['pl' => $row['packing_list_no'], 'shp' => $row['shipment_no']];
            }
            $res_log->free();
        }

        $res_def = $conn->query("SELECT steel_id, defect_code, action_type, final_rejudge FROM defect_logs WHERE steel_id IN ($sids_str) ORDER BY created_at ASC");
        if ($res_def) {
            while ($row = $res_def->fetch_assoc()) {
                $db_sid = normalize_id($row['steel_id']);
                if (!isset($defect_data[$db_sid])) $defect_data[$db_sid] = [];
                $defect_data[$db_sid][] = ['code' => $row['defect_code'], 'action' => $row['action_type'] ?: 'Pending', 'rejudge' => $row['final_rejudge'] ?: 'Pending'];
            }
            $res_def->free();
        }
    }

    // 【C. 提取 SN 9G 與 全量 COA 電性資料】
    $sn9g_map = []; $coa_data = [];
    if (!empty($modules)) {
        $chunks_mids = array_chunk(array_keys($modules), 1000);
        foreach ($chunks_mids as $chunk) {
            $mids_escaped = array_map(function($val) use ($conn) { return "'" . $conn->real_escape_string($val) . "'"; }, $chunk);
            $mids_str = implode(',', $mids_escaped);
            
            // 1. 抓取 sn_9g
            $res_sn = $conn->query("SELECT sn_9b, sn_9g FROM el_report_data WHERE sn_9b IN ($mids_str) AND sn_9g IS NOT NULL AND sn_9g != ''");
            if ($res_sn) {
                while ($row = $res_sn->fetch_assoc()) $sn9g_map[normalize_id($row['sn_9b'])] = $row['sn_9g'];
                $res_sn->free();
            }

            // 2. 抓取全量 COA (使用 sn_9b / Module_ID 查詢，並提取所有指定欄位)
            $sql_coa = "SELECT 
                            `shipping no` as sn, 
                            `actual watt`, `VMP`, `IMP`, `VOC`, `ICS`, `FF`, `RS`, `RSH`, `TEMPERATURE`, `PMAX_VALUE`,
                            `carton no`, `shipping pallet no`, `part no`, `brand`, 
                            `container_no`, `bill_of_loading_no`, `inv_no`
                        FROM glass_info_f 
                        WHERE `shipping no` IN ($mids_str)";
            
            $res_coa = $conn->query($sql_coa);
            if ($res_coa) {
                while ($row = $res_coa->fetch_assoc()) {
                    $coa_data[normalize_id($row['sn'])] = $row;
                }
                $res_coa->free();
            }
        }
    }

    // 【D. 嚴格提取過站時間 (從 move_report 表提取 Move_In 狀態)】
    $move_times = [];
    $all_ids = array_unique(array_merge(array_keys($modules), array_keys($steel_ids_list)));
    foreach (array_chunk($all_ids, 1000) as $chunk) {
        $ids_escaped = array_map(function($val) use ($conn) { return "'" . $conn->real_escape_string($val) . "'"; }, $chunk);
        $ids_str = implode(',', $ids_escaped);
        if (empty($ids_str)) continue;
        
        $sql_move = "SELECT WIP_ID, EQP_ID, MAX(Create_Time) as last_time 
                     FROM move_report 
                     WHERE Report_Type01 = 'EQP_Movement' AND Report_Status01 = 'Move_In' 
                     AND EQP_ID IN ('Z1PMCLH001', 'Z1PMASM001') AND WIP_ID IN ($ids_str)
                     GROUP BY WIP_ID, EQP_ID";
        $res_move = $conn->query($sql_move);
        if ($res_move) {
            while ($row = $res_move->fetch_assoc()) {
                $wip = normalize_id($row['WIP_ID']);
                $eqp = normalize_id($row['EQP_ID']);
                $move_times[$wip][$eqp] = $row['last_time'];
            }
            $res_move->free();
        }
    }

// =========================================================
    // 4. 資料載入 (Load / Upsert) 與 Firebase 同步
    // =========================================================
    $conn->begin_transaction();
    
    $stmt = $conn->prepare("
        INSERT INTO module_summary_etl 
        (module_id, steel_id, project_name, engineering_no, po_number, order_no, el_result, riveting_result, 
         location, sn_9g, material_info, packing_list_no, shipment_no, time_clh, time_asm, defect_info, coa_info) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
            steel_id=VALUES(steel_id), project_name=VALUES(project_name), engineering_no=VALUES(engineering_no),
            po_number=VALUES(po_number), order_no=VALUES(order_no), el_result=VALUES(el_result),
            riveting_result=VALUES(riveting_result), location=VALUES(location), sn_9g=VALUES(sn_9g),
            material_info=VALUES(material_info), packing_list_no=VALUES(packing_list_no), shipment_no=VALUES(shipment_no),
            time_clh=VALUES(time_clh), time_asm=VALUES(time_asm), defect_info=VALUES(defect_info), coa_info=VALUES(coa_info),
            updated_at = NOW()
    ");

    $b_mid = $b_sid = $b_pname = $b_eng = $b_po = $b_ord = $b_el = $b_riv = $b_loc = null;
    $b_sn9g = $b_mat = $b_pl = $b_shp = $b_t_clh = $b_t_asm = $b_def = $b_coa = null;

    $stmt->bind_param("sssssssssssssssss", 
        $b_mid, $b_sid, $b_pname, $b_eng, $b_po, $b_ord, $b_el, $b_riv, $b_loc, 
        $b_sn9g, $b_mat, $b_pl, $b_shp, $b_t_clh, $b_t_asm, $b_def, $b_coa
    );

    $count = 0;
    $raw_firebase_data = []; // 新增：用於收集準備送到 Firebase 的資料

    foreach ($modules as $mod) {
        $mid = $mod['module_id'];
        $sid = $mod['steel_id'];
        
        $b_mid = $mid; $b_sid = $sid; $b_el = $mod['el_result']; $b_riv = $mod['riveting_result']; $b_loc = $mod['location'];
        
        $b_pname = $project_data[$sid]['project_name'] ?? null;
        $b_eng   = $project_data[$sid]['engineering_no'] ?? null;
        $b_po    = $project_data[$sid]['po_number'] ?? null;
        $b_ord   = $project_data[$sid]['order_no'] ?? null;

        $b_mat = ($sid && isset($material_data[$sid])) ? json_encode($material_data[$sid], JSON_UNESCAPED_UNICODE) : null;
        $b_sn9g = $sn9g_map[$mid] ?? null;

        $b_pl = $logistics_data[$sid]['pl'] ?? null;
        $b_shp = $logistics_data[$sid]['shp'] ?? null;
        $b_def = ($sid && isset($defect_data[$sid])) ? json_encode($defect_data[$sid], JSON_UNESCAPED_UNICODE) : null;
        
        // 將完整 COA JSON 寫入 MySQL
        $b_coa = ($mid && isset($coa_data[$mid])) ? json_encode($coa_data[$mid], JSON_UNESCAPED_UNICODE) : null;

        $b_t_clh = $move_times[$sid]['Z1PMCLH001'] ?? ($move_times[$mid]['Z1PMCLH001'] ?? null);
        $b_t_asm = $move_times[$mid]['Z1PMASM001'] ?? ($move_times[$sid]['Z1PMASM001'] ?? null);

        $stmt->execute();
        $count++;

        // --- 新增：收集單筆 Firebase 樹狀資料 ---
        $primary_key = !empty($mid) ? $mid : $sid;
        if (!empty($primary_key)) {
            // Firebase 的節點名稱不能有特殊字元，預先過濾
            $safe_node_key = str_replace(['.', '$', '#', '[', ']', '/'], '_', $primary_key);
            
            // 注意：這裡我們直接塞入 PHP 陣列，讓 Firebase 能長出漂亮的節點，而不是純文字
            $raw_firebase_data[$safe_node_key] = [
                'module_id' => $b_mid,
                'steel_id' => $b_sid,
                'project_name' => $b_pname,
                'engineering_no' => $b_eng,
                'po_number' => $b_po,
                'order_no' => $b_ord,
                'el_result' => $b_el,
                'riveting_result' => $b_riv,
                'location' => $b_loc,
                'sn_9g' => $b_sn9g,
                'material_info' => ($sid && isset($material_data[$sid])) ? $material_data[$sid] : null,
                'packing_list_no' => $b_pl,
                'shipment_no' => $b_shp,
                'time_clh' => $b_t_clh,
                'time_asm' => $b_t_asm,
                'defect_info' => ($sid && isset($defect_data[$sid])) ? $defect_data[$sid] : null,
                'coa_info' => ($mid && isset($coa_data[$mid])) ? $coa_data[$mid] : null,
                'updated_at' => date('Y-m-d H:i:s')
            ];
        }
    }
    
    $conn->commit();
    $stmt->close();
    
    $duration = round(microtime(true) - $startTime, 2);
    $messages[] = "✅ MySQL 本地更新完成：共處理 {$count} 筆紀錄。";

    // =========================================================
    // 5. 批次發送資料至 Firebase Realtime Database
    // =========================================================
    if (!empty($raw_firebase_data)) {
        // 沿用 daily_report 的安全過濾機制，確保 COA 等陣列的 Key 也不會報錯
        if (!function_exists('sanitize_firebase_keys')) {
            function sanitize_firebase_keys($data) {
                if (!is_array($data)) return $data;
                $result = [];
                foreach ($data as $key => $value) {
                    $safe_key = str_replace(['.', '$', '#', '[', ']', '/'], '_', $key);
                    if (trim((string)$safe_key) === '') $safe_key = 'unknown_key';
                    $result[$safe_key] = sanitize_firebase_keys($value);
                }
                return $result;
            }
        }

        $firebase_payload = sanitize_firebase_keys($raw_firebase_data);
        $firebase_secret = 'CwIzntJy6wjMAHNqQ4VBpiDSGDVzYqeMDc4bnj1l';
        
        // 建立一個全新的節點 module_summary_etl 專門存放詳細履歷
        $firebase_url = "https://idodb-4b254-default-rtdb.asia-southeast1.firebasedatabase.app/module_summary_etl.json?auth={$firebase_secret}";

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $firebase_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        // ⭐ 使用 PATCH 請求！這樣只會合併/更新變動的資料，不會刪除 Firebase 上的歷史資料
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "PATCH"); 
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($firebase_payload, JSON_UNESCAPED_UNICODE));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

        $firebase_response = curl_exec($ch);
        $firebase_http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($firebase_http_code == 200) {
            $messages[] = "🔥 Firebase 雲端同步成功！(成功刷新 " . count($firebase_payload) . " 筆模組履歷)";
        } else {
            $messages[] = "❌ Firebase 同步失敗 (HTTP $firebase_http_code): $firebase_response " . ($curl_error ? "[cURL Error: $curl_error]" : "");
        }
    } else {
        $messages[] = "⚠️ 本次無有效資料需要同步至 Firebase。";
    }
} catch (Exception $e) {
    $conn->rollback();
    $messages[] = "❌ Error: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ETL Summary Report v2.3</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <style>
        .status-ok { @apply text-green-600 font-bold bg-green-100 px-2 py-1 rounded; }
        .status-ng { @apply text-red-600 font-bold bg-red-100 px-2 py-1 rounded; }
        .status-na { @apply text-gray-400 italic; }
    </style>
</head>
<body class="bg-gray-100 text-gray-800 font-sans">
    <div class="container mx-auto px-4 py-8 max-w-full">
        
        <div class="bg-white shadow-md rounded-lg p-6 mb-6">
            <h1 class="text-2xl font-bold mb-2">📊 Data Summary ETL / 全局資料彙整批次作業</h1>
            <p class="text-gray-600 text-sm">Integrations: Inspection, Logistics, Move Report, Defect Management, Full COA</p>
            
            <div class="mt-4 p-4 bg-blue-50 border-l-4 border-blue-500 text-blue-700">
                <ul class="list-disc list-inside">
                    <?php foreach($messages as $msg): ?> <li><?php echo htmlspecialchars($msg); ?></li> <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="bg-white shadow-md rounded-lg overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
                <h2 class="text-xl font-semibold">Summary Data Preview (Top 50)</h2>
                <span class="text-xs text-gray-500">Sorted by Last Updated</span>
            </div>
            
            <div class="overflow-x-auto">
                <table class="min-w-full table-auto">
                    <thead class="bg-gray-200 text-gray-600 uppercase text-xs leading-normal">
                        <tr>
                            <th class="py-3 px-4 text-left">Module / 9G</th>
                            <th class="py-3 px-4 text-left">Steel / Loc</th>
                            <th class="py-3 px-4 text-left">Logistics & Time</th>
                            <th class="py-3 px-4 text-center">QA Result</th>
                            <th class="py-3 px-4 text-left">Defect Check</th>
                            <th class="py-3 px-4 text-left">COA Data</th>
                            <th class="py-3 px-4 text-left">Material Info</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-600 text-sm font-light">
                        <?php
                        $query_display = "SELECT * FROM module_summary_etl ORDER BY updated_at DESC LIMIT 50";
                        $result_display = $conn->query($query_display);

                        if ($result_display && $result_display->num_rows > 0):
                            while($row = $result_display->fetch_assoc()):
                                $el_class = strpos(strtoupper($row['el_result']), 'OK') !== false ? 'status-ok' : (strpos(strtoupper($row['el_result']), 'NG') !== false ? 'status-ng' : 'status-na');
                                $riv_class = strpos(strtoupper($row['riveting_result']), 'OK') !== false ? 'status-ok' : (strpos(strtoupper($row['riveting_result']), 'NG') !== false ? 'status-ng' : 'status-na');
                                
                                $materials = json_decode($row['material_info'], true);
                                $defects = json_decode($row['defect_info'], true);
                                $coa = json_decode($row['coa_info'], true);
                        ?>
                        <tr class="border-b border-gray-200 hover:bg-gray-100">
                            <td class="py-3 px-4">
                                <span class="font-bold text-gray-800 block"><?php echo htmlspecialchars($row['module_id']); ?></span>
                                <span class="text-xs font-mono text-blue-600 block"><?php echo htmlspecialchars($row['sn_9g'] ?: 'No 9G'); ?></span>
                            </td>
                            
                            <td class="py-3 px-4">
                                <span class="font-bold text-gray-700 block"><?php echo htmlspecialchars($row['steel_id'] ?: 'N/A'); ?></span>
                                <span class="text-xs text-gray-500 block">Loc: <?php echo htmlspecialchars($row['location']); ?></span>
                            </td>

                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="mb-1 text-xs">
                                    <span class="text-purple-700 font-bold">📦 <?php echo htmlspecialchars($row['packing_list_no'] ?: 'Unpacked'); ?></span><br>
                                    <span class="text-green-700 font-bold">🚚 <?php echo htmlspecialchars($row['shipment_no'] ?: 'Unshipped'); ?></span>
                                </div>
                                <div class="text-[10px] text-gray-500 font-mono bg-gray-50 p-1 rounded">
                                    CLH: <?php echo htmlspecialchars($row['time_clh'] ? date('m-d H:i', strtotime($row['time_clh'])) : '-'); ?><br>
                                    ASM: <?php echo htmlspecialchars($row['time_asm'] ? date('m-d H:i', strtotime($row['time_asm'])) : '-'); ?>
                                </div>
                            </td>

                            <td class="py-3 px-4 text-center">
                                <div class="mb-2"><span class="<?php echo $el_class; ?> text-xs">EL: <?php echo htmlspecialchars($row['el_result'] ?: 'N/A'); ?></span></div>
                                <div><span class="<?php echo $riv_class; ?> text-xs">Riv: <?php echo htmlspecialchars($row['riveting_result'] ?: 'N/A'); ?></span></div>
                            </td>

                            <td class="py-3 px-4 text-xs">
                                <?php if ($defects): ?>
                                    <div class="max-h-24 overflow-y-auto">
                                    <?php foreach ($defects as $d): ?>
                                        <div class="mb-1 bg-red-50 p-1 border border-red-100 rounded">
                                            <strong class="text-red-600"><?php echo htmlspecialchars($d['code']); ?></strong> 
                                            ➔ <span class="text-gray-500"><?php echo htmlspecialchars($d['action']); ?> / <?php echo htmlspecialchars($d['rejudge']); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-green-600 font-bold bg-green-50 px-2 py-1 rounded">Normal</span>
                                <?php endif; ?>
                            </td>

                            <td class="py-3 px-4 min-w-[150px]">
                                <?php if ($coa): ?>
                                    <div class="grid grid-cols-2 gap-x-2 gap-y-1 text-[10px] text-gray-600 font-mono bg-gray-50 p-1.5 rounded border border-gray-200">
                                        <span>Pm: <b class="text-blue-600"><?php echo htmlspecialchars($coa['actual watt'] ?? $coa['PMAX_VALUE'] ?? '-'); ?></b></span>
                                        <span>Vm: <b><?php echo htmlspecialchars($coa['VMP'] ?? '-'); ?></b></span>
                                        <span>Im: <b><?php echo htmlspecialchars($coa['IMP'] ?? '-'); ?></b></span>
                                        <span>Vo: <b><?php echo htmlspecialchars($coa['VOC'] ?? '-'); ?></b></span>
                                        <span>Isc: <b><?php echo htmlspecialchars($coa['ICS'] ?? '-'); ?></b></span>
                                        <span>FF: <b><?php echo htmlspecialchars($coa['FF'] ?? '-'); ?></b></span>
                                    </div>
                                    <div class="mt-1 text-[9px] text-gray-500 font-mono leading-tight">
                                        📦 <?php echo htmlspecialchars($coa['carton no'] ?? '-'); ?><br>
                                        🔖 <?php echo htmlspecialchars($coa['brand'] ?? '-'); ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-gray-400 text-xs italic">No COA Data</span>
                                <?php endif; ?>
                            </td>

                            <td class="py-3 px-4 text-xs">
                                <?php if ($materials): ?>
                                    <div class="max-h-20 overflow-y-auto">
                                        <?php foreach ($materials as $mat): ?>
                                            <div class="mb-1 border-b border-gray-100 pb-1">
                                                <span class="font-semibold text-gray-700"><?php echo htmlspecialchars($mat['name']); ?></span>
                                                <span class="text-gray-400 block"><?php echo htmlspecialchars($mat['barcode']); ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-gray-400">No Data</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php 
                            endwhile; 
                        else:
                        ?>
                        <tr><td colspan="7" class="py-4 text-center">No data found in summary table.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <div class="mt-6 text-center">
            <button onclick="location.reload()" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-8 rounded-lg shadow-lg transition duration-200">
                🚀 Re-run ETL Process / 重新執行
            </button>
        </div>
    </div>
</body>
</html>
<?php $conn->close(); ?>