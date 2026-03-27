<?php
// 文件路徑: USA/wo/tracking_query.php
// 版本: v3.6.3 (Update: 同步 Dashboard 邏輯，加入 defect_logs 的 Un-hold 數量計算)
// 修正: 於物流明細表中加入 'scan_sequence' (位置/序號) 欄位顯示，並更新進度條文字。

include '../batchapp/db.php';

$message = '';
$results = [];
$summary_data = null; 
$logistics_data = []; 
$search_query = $_GET['q'] ?? '';
$search_query = trim($search_query);

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($search_query)) {
    try {
        $search_param = "%{$search_query}%";

        // =========================================================
        // 【PART 0】 物流大表查詢 (Logistics Table)
        // =========================================================
        $is_logistics_search = false;
        
        // 判斷是否為物流搜尋 (含 BOX, PL, SH, STACK 等關鍵字)
        if (strpos(strtoupper($search_query), 'SH-') !== false || 
            strpos(strtoupper($search_query), 'PL-') !== false ||
            strpos(strtoupper($search_query), 'BOX') !== false ||
            preg_match('/[A-Z]{2,}-\d{3,}/', $search_query) || 
            strpos(strtoupper($search_query), 'STACK') !== false) {
            
            $is_logistics_search = true;
            
            // SQL 已經包含 pld.scan_sequence，不需要修改 SQL
            $sql_logistics = "
                SELECT 
                    s.shipment_no,
                    s.vehicle_no,
                    s.created_at AS ship_date,
                    sd.stack_id,
                    sd.stack_seq,
                    pl.packing_list_no,
                    pld.scan_sequence,
                    sid.steel_id_no,
                    sid.print_time,
                    w.order_no,
                    w.plate_type,
                    p.project_name
                FROM packing_lists pl
                LEFT JOIN packing_list_details pld ON pl.id = pld.packing_list_id
                LEFT JOIN shipment_details sd ON pl.packing_list_no = sd.packing_list_no
                LEFT JOIN shipments s ON sd.shipment_id = s.id
                LEFT JOIN steel_ids sid ON pld.steel_id_no = sid.steel_id_no
                LEFT JOIN work_orders w ON pl.work_order_id = w.id
                LEFT JOIN projects p ON w.project_id = p.id
                WHERE 
                    pl.packing_list_no LIKE ? OR 
                    s.shipment_no LIKE ? OR 
                    s.vehicle_no LIKE ?
                ORDER BY 
                    s.shipment_no DESC,      
                    pl.packing_list_no ASC,  
                    pld.scan_sequence ASC    
            ";
            
            $stmt_log = $conn->prepare($sql_logistics);
            $stmt_log->bind_param('sss', $search_param, $search_param, $search_param);
            $stmt_log->execute();
            $res_log = $stmt_log->get_result();
            while ($row = $res_log->fetch_assoc()) {
                // 簡易 QA 查詢
                $sub_sql = "SELECT Status01, Inspenction_Reasult FROM inspenction_report WHERE Steel_ID = ? AND Status01 = 'EL02' AND Status02 = 'Steel' ORDER BY Create_Time DESC LIMIT 1";
                $sub_stmt = $conn->prepare($sub_sql);
                $sub_stmt->bind_param('s', $row['steel_id_no']);
                $sub_stmt->execute();
                $sub_res = $sub_stmt->get_result();
                if ($sub_row = $sub_res->fetch_assoc()) {
                    $row['qa_result'] = $sub_row['Inspenction_Reasult'];
                } else {
                    $row['qa_result'] = '-';
                }
                $sub_stmt->close();
                
                $logistics_data[] = $row;
            }
            $stmt_log->close();
        }

        // =========================================================
        // 【PART 1】 精準單筆搜尋 (Summary)
        // =========================================================
        $sql_summary = "
            SELECT 
                ir.Module_ID, ir.Steel_ID, ir.EQP_ID, ir.Status01, 
                ir.Inspenction_Reasult AS result_val, ir.Inspenction_Reasult_Module_No, ir.Inspenction_Reasult_Point_No,
                ir.Create_Time, el.sn_9g, p.project_name, p.engineering_no, wo.order_no
            FROM inspenction_report ir
            LEFT JOIN el_report_data el ON ir.Module_ID COLLATE utf8mb4_unicode_ci = el.sn_9b COLLATE utf8mb4_unicode_ci
            LEFT JOIN steel_ids si ON ir.Steel_ID COLLATE utf8mb4_unicode_ci = si.steel_id_no COLLATE utf8mb4_unicode_ci
            LEFT JOIN work_orders wo ON si.work_order_id = wo.id
            LEFT JOIN projects p ON wo.project_id = p.id
            WHERE ir.Module_ID LIKE ? OR ir.Steel_ID LIKE ? OR el.sn_9g LIKE ?
            ORDER BY ir.Create_Time DESC LIMIT 20 
        ";
        $stmt_sum = $conn->prepare($sql_summary);
        if ($stmt_sum) {
            $stmt_sum->bind_param('sss', $search_param, $search_param, $search_param);
            $stmt_sum->execute();
            $res_sum = $stmt_sum->get_result();
            $temp_summary = [];
            while ($row = $res_sum->fetch_assoc()) {
                $key = !empty($row['Module_ID']) ? $row['Module_ID'] : $row['Steel_ID'];
                if (empty($key)) continue;
                if (!isset($temp_summary[$key])) {
                    $temp_summary[$key] = [
                        'module_id' => $row['Module_ID'],
                        'steel_id' => $row['Steel_ID'],
                        'sn_9g' => $row['sn_9g'],
                        'project_name' => $row['project_name'],
                        'engineering_no' => $row['engineering_no'],
                        'order_no' => $row['order_no'],
                        'el_result' => 'N/A',
                        'riveting_result' => 'N/A',
                        'location' => $row['Inspenction_Reasult_Module_No'] . '-' . $row['Inspenction_Reasult_Point_No'],
                        'last_updated' => $row['Create_Time']
                    ];
                }
                $eqp = strtoupper(trim((string)$row['EQP_ID']));
                $status = strtoupper(trim((string)$row['Status01']));
                $res = $row['result_val'];
                if ($eqp === 'Z1PMASM001' && $status === 'EL02') $temp_summary[$key]['el_result'] = $res;
                if ($eqp === 'Z1PMCLH001' && $status === 'STEEL') $temp_summary[$key]['riveting_result'] = $res;
            }
            $stmt_sum->close();
            
            // 資料補全
            if (!empty($temp_summary)) {
                $summary_data = reset($temp_summary);
                // 1. Riveting
                if (!empty($summary_data['steel_id']) && $summary_data['riveting_result'] === 'N/A') {
                    $sql_fix_riv = "SELECT Inspenction_Reasult FROM inspenction_report WHERE Steel_ID = ? AND Status01 = 'STEEL' ORDER BY Create_Time DESC LIMIT 1";
                    $stmt_fix = $conn->prepare($sql_fix_riv);
                    if ($stmt_fix) {
                        $stmt_fix->bind_param('s', $summary_data['steel_id']);
                        $stmt_fix->execute();
                        $stmt_fix->bind_result($found_riveting);
                        if ($stmt_fix->fetch()) $summary_data['riveting_result'] = $found_riveting;
                        $stmt_fix->close();
                    }
                }
                // 2. EL
                if (!empty($summary_data['module_id']) && $summary_data['el_result'] === 'N/A') {
                    $sql_fix_el = "SELECT Inspenction_Reasult FROM inspenction_report WHERE Module_ID = ? AND Status01 = 'EL02' ORDER BY Create_Time DESC LIMIT 1";
                    $stmt_fix_el = $conn->prepare($sql_fix_el);
                    if ($stmt_fix_el) {
                        $stmt_fix_el->bind_param('s', $summary_data['module_id']);
                        $stmt_fix_el->execute();
                        $stmt_fix_el->bind_result($found_el);
                        if ($stmt_fix_el->fetch()) $summary_data['el_result'] = $found_el;
                        $stmt_fix_el->close();
                    }
                }
                // 3. Usage
                if (!empty($summary_data['steel_id'])) {
                    $sql_mat_usage = "SELECT material_barcode, material_name FROM steel_material_usage WHERE steel_id_no = ?";
                    $stmt_mu = $conn->prepare($sql_mat_usage);
                    $stmt_mu->bind_param('s', $summary_data['steel_id']);
                    $stmt_mu->execute();
                    $mu_res = $stmt_mu->get_result();
                    $summary_data['materials'] = $mu_res->fetch_all(MYSQLI_ASSOC);
                    $stmt_mu->close();
                }
            }
        }

        // =========================================================
        // 【PART 2】 工單與關聯搜尋 (Search Logic)
        // =========================================================
        $related_order_ids = [];
        $source_info = [];

        $sql = "
            (SELECT id, order_no, 'workorder' AS source_type FROM work_orders WHERE order_no LIKE ?)
            UNION ALL
            (SELECT t1.id, t1.order_no, 'steel_id' AS source_type FROM work_orders t1
             JOIN steel_ids t2 ON t1.id = t2.work_order_id WHERE t2.steel_id_no LIKE ?)
            UNION ALL
            (SELECT t1.id, t1.order_no, 'material' AS source_type FROM work_orders t1
             JOIN material_bindings t2 ON t1.id = t2.work_order_id WHERE t2.material_barcode LIKE ?)
            UNION ALL
            (SELECT t1.id, t1.order_no, 'project' AS source_type FROM work_orders t1
             JOIN projects p ON t1.project_id = p.id 
             WHERE p.engineering_no LIKE ? OR p.project_name LIKE ?)
            UNION ALL
            (SELECT t3.work_order_id AS id, wo.order_no, 'module_id' AS source_type 
             FROM inspenction_report ir
             JOIN steel_ids t3 ON ir.Steel_ID COLLATE utf8mb4_unicode_ci = t3.steel_id_no COLLATE utf8mb4_unicode_ci
             JOIN work_orders wo ON t3.work_order_id = wo.id
             WHERE ir.Module_ID LIKE ?)
            UNION ALL
            (SELECT t3.work_order_id AS id, wo.order_no, 'sn_9g' AS source_type
             FROM el_report_data el
             JOIN inspenction_report ir ON el.sn_9b COLLATE utf8mb4_unicode_ci = ir.Module_ID COLLATE utf8mb4_unicode_ci
             JOIN steel_ids t3 ON ir.Steel_ID COLLATE utf8mb4_unicode_ci = t3.steel_id_no COLLATE utf8mb4_unicode_ci
             JOIN work_orders wo ON t3.work_order_id = wo.id
             WHERE el.sn_9g LIKE ?)
            UNION ALL
            (SELECT pl.work_order_id AS id, wo.order_no, 'packing_list' AS source_type
             FROM packing_lists pl
             JOIN work_orders wo ON pl.work_order_id = wo.id
             WHERE pl.packing_list_no LIKE ?)
            UNION ALL
            (SELECT pl.work_order_id AS id, wo.order_no, 'shipment' AS source_type
             FROM shipments s
             JOIN shipment_details sd ON s.id = sd.shipment_id
             JOIN packing_lists pl ON sd.packing_list_no = pl.packing_list_no
             JOIN work_orders wo ON pl.work_order_id = wo.id
             WHERE s.shipment_no LIKE ? OR s.vehicle_no LIKE ?)
        ";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ssssssssss', 
            $search_param, $search_param, $search_param, 
            $search_param, $search_param, $search_param, $search_param, 
            $search_param, $search_param, $search_param
        );
        $stmt->execute();
        $union_result = $stmt->get_result();

        if ($union_result) {
            while ($row = $union_result->fetch_assoc()) {
                $order_id = (int)$row['id'];
                $related_order_ids[] = $order_id;
                if (!isset($source_info[$order_id])) $source_info[$order_id] = [];
                $source_info[$order_id][] = $row['source_type'];
            }
        }
        $stmt->close();
        $related_order_ids = array_unique($related_order_ids);

        if (!empty($related_order_ids)) {
            $id_count = count($related_order_ids);
            $id_placeholders = implode(',', array_fill(0, $id_count, '?'));
            $id_types = str_repeat('i', $id_count);
            $id_params = array_values($related_order_ids);

            $data = [];
            // 1. WO
            $sql_wo = "SELECT w.*, p.engineering_no, p.project_name, p.po_number FROM work_orders w LEFT JOIN projects p ON w.project_id = p.id WHERE w.id IN ({$id_placeholders}) ORDER BY w.id DESC";
            $stmt_wo = $conn->prepare($sql_wo);
            $bind_params_wo = array_merge([$id_types], $id_params);
            $refs = []; foreach ($bind_params_wo as $k => $v) $refs[$k] = &$bind_params_wo[$k];
            call_user_func_array([$stmt_wo, 'bind_param'], $refs);
            $stmt_wo->execute();
            $wo_result = $stmt_wo->get_result();
            while ($row = $wo_result->fetch_assoc()) {
                $row['source'] = array_unique($source_info[$row['id']] ?? []);
                $row['steel_ids'] = []; $row['materials'] = []; $row['packing_lists'] = []; 
                $data[$row['id']] = $row;
            }
            $stmt_wo->close();

            // 2. Steel Info
            $sql_steel = "
                SELECT s.work_order_id, s.steel_id_no, s.print_time, pl.packing_list_no, shp.shipment_no
                FROM steel_ids s
                LEFT JOIN packing_list_details pld ON s.steel_id_no = pld.steel_id_no
                LEFT JOIN packing_lists pl ON pld.packing_list_id = pl.id
                LEFT JOIN shipment_details sd ON pl.packing_list_no = sd.packing_list_no
                LEFT JOIN shipments shp ON sd.shipment_id = shp.id
                WHERE s.work_order_id IN ({$id_placeholders}) ORDER BY s.print_time DESC
            ";
            $stmt_steel = $conn->prepare($sql_steel);
            $bind_params_steel = array_merge([$id_types], $id_params);
            $refs_steel = []; foreach ($bind_params_steel as $k => $v) $refs_steel[$k] = &$bind_params_steel[$k];
            call_user_func_array([$stmt_steel, 'bind_param'], $refs_steel);
            $stmt_steel->execute();
            $steel_result = $stmt_steel->get_result();
            $all_steel_id_nos = [];
            while ($row = $steel_result->fetch_assoc()) {
                if (isset($data[$row['work_order_id']])) {
                    $row['usage'] = []; $row['module_info'] = []; $row['is_riveted'] = false; $row['is_assembled'] = false;
                    $data[$row['work_order_id']]['steel_ids'][$row['steel_id_no']] = $row; 
                    $all_steel_id_nos[] = $row['steel_id_no'];
                }
            }
            $stmt_steel->close();

            // 3. Process Status
            if (!empty($all_steel_id_nos)) {
                $s_count = count($all_steel_id_nos);
                $s_placeholders = implode(',', array_fill(0, $s_count, '?'));
                $s_types = str_repeat('s', $s_count); 
                $bind_params_common = array_merge([$s_types], $all_steel_id_nos);

                // 3.1 Steel Material Usage
                $sql_usage = "SELECT steel_id_no, material_barcode, material_name FROM steel_material_usage WHERE steel_id_no IN ({$s_placeholders})";
                $stmt_usage = $conn->prepare($sql_usage);
                $refs_usage = []; foreach ($bind_params_common as $k => $v) $refs_usage[$k] = &$bind_params_common[$k];
                call_user_func_array([$stmt_usage, 'bind_param'], $refs_usage);
                $stmt_usage->execute();
                $u_res = $stmt_usage->get_result();
                while ($u = $u_res->fetch_assoc()) {
                    foreach ($data as &$d) if(isset($d['steel_ids'][$u['steel_id_no']])) $d['steel_ids'][$u['steel_id_no']]['usage'][] = $u;
                }
                $stmt_usage->close();

                // 3.2 Production Progress
                $sql_prog = "SELECT Steel_ID, EQP_ID FROM inspenction_report 
                             WHERE Steel_ID COLLATE utf8mb4_unicode_ci IN ({$s_placeholders}) 
                             AND EQP_ID IN ('Z1PMCLH001', 'Z1PMASM001') AND Status02 = 'Steel' GROUP BY Steel_ID, EQP_ID"; 
                $stmt_prog = $conn->prepare($sql_prog);
                $refs_prog = []; foreach ($bind_params_common as $k => $v) $refs_prog[$k] = &$bind_params_common[$k];
                call_user_func_array([$stmt_prog, 'bind_param'], $refs_prog);
                $stmt_prog->execute();
                $prog_res = $stmt_prog->get_result();
                while ($p = $prog_res->fetch_assoc()) {
                    $report_sid = trim((string)$p['Steel_ID']);
                    $eqp_id = strtoupper(trim((string)$p['EQP_ID']));
                    foreach ($data as &$d) {
                        if (isset($d['steel_ids'][$report_sid])) {
                            if ($eqp_id === 'Z1PMCLH001') $d['steel_ids'][$report_sid]['is_riveted'] = true;
                            if ($eqp_id === 'Z1PMASM001') $d['steel_ids'][$report_sid]['is_assembled'] = true;
                        } else {
                            foreach ($d['steel_ids'] as $stored_sid => $val) {
                                if (strcasecmp($stored_sid, $report_sid) === 0) {
                                    if ($eqp_id === 'Z1PMCLH001') $d['steel_ids'][$stored_sid]['is_riveted'] = true;
                                    if ($eqp_id === 'Z1PMASM001') $d['steel_ids'][$stored_sid]['is_assembled'] = true;
                                    break; 
                                }
                            }
                        }
                    }
                }
                $stmt_prog->close();
                
                // 3.2.1 Defect Progress (補齊 Repair & Un-hold 的數量)
                $sql_defect_prog = "SELECT steel_id, station_type 
                                    FROM defect_logs 
                                    WHERE steel_id IN ({$s_placeholders}) 
                                    AND station_type IN ('CLH', 'ASM') 
                                    AND action_type = 'Repair' 
                                    AND final_rejudge = 'Un-hold'";
                $stmt_defect = $conn->prepare($sql_defect_prog);
                $refs_defect = []; foreach ($bind_params_common as $k => $v) $refs_defect[$k] = &$bind_params_common[$k];
                call_user_func_array([$stmt_defect, 'bind_param'], $refs_defect);
                $stmt_defect->execute();
                $defect_res = $stmt_defect->get_result();
                while ($d_row = $defect_res->fetch_assoc()) {
                    $report_sid = trim((string)$d_row['steel_id']);
                    $station = strtoupper(trim((string)$d_row['station_type']));
                    foreach ($data as &$d) {
                        if (isset($d['steel_ids'][$report_sid])) {
                            // 若尚未標記為完成，則設定為 Un-hold
                            if ($station === 'CLH' && empty($d['steel_ids'][$report_sid]['is_riveted'])) {
                                $d['steel_ids'][$report_sid]['is_riveted'] = 'Un-hold';
                            }
                            if ($station === 'ASM' && empty($d['steel_ids'][$report_sid]['is_assembled'])) {
                                $d['steel_ids'][$report_sid]['is_assembled'] = 'Un-hold';
                            }
                        } else {
                            // 迴避大小寫不一致的狀況
                            foreach ($d['steel_ids'] as $stored_sid => $val) {
                                if (strcasecmp($stored_sid, $report_sid) === 0) {
                                    if ($station === 'CLH' && empty($d['steel_ids'][$stored_sid]['is_riveted'])) {
                                        $d['steel_ids'][$stored_sid]['is_riveted'] = 'Un-hold';
                                    }
                                    if ($station === 'ASM' && empty($d['steel_ids'][$stored_sid]['is_assembled'])) {
                                        $d['steel_ids'][$stored_sid]['is_assembled'] = 'Un-hold';
                                    }
                                    break; 
                                }
                            }
                        }
                    }
                }
                $stmt_defect->close();
                
                // 3.3 Module Info (MOD/9G)
                $sql_mod = "SELECT ir.Steel_ID, ir.Module_ID, el.sn_9g FROM inspenction_report ir 
                            LEFT JOIN el_report_data el ON ir.Module_ID COLLATE utf8mb4_unicode_ci = el.sn_9b COLLATE utf8mb4_unicode_ci
                            WHERE ir.Steel_ID IN ({$s_placeholders}) AND ir.Module_ID != ''";
                $stmt_mod = $conn->prepare($sql_mod);
                $refs_mod = []; foreach ($bind_params_common as $k => $v) $refs_mod[$k] = &$bind_params_common[$k];
                call_user_func_array([$stmt_mod, 'bind_param'], $refs_mod);
                $stmt_mod->execute();
                $m_res = $stmt_mod->get_result();
                while ($m = $m_res->fetch_assoc()) {
                    foreach ($data as &$d) if(isset($d['steel_ids'][$m['Steel_ID']])) $d['steel_ids'][$m['Steel_ID']]['module_info'][] = $m;
                }
                $stmt_mod->close();
            }

            // 4. Packing & Shipment Summary
            $sql_pl = "SELECT pl.id, pl.work_order_id, pl.packing_list_no, pl.total_steel_count, pl.created_at, s.shipment_no, s.vehicle_no, sd.stack_id, sd.stack_seq
                       FROM packing_lists pl LEFT JOIN shipment_details sd ON pl.packing_list_no = sd.packing_list_no LEFT JOIN shipments s ON sd.shipment_id = s.id
                       WHERE pl.work_order_id IN ({$id_placeholders}) ORDER BY pl.created_at DESC";
            $stmt_pl = $conn->prepare($sql_pl);
            $bind_params_pl = array_merge([$id_types], $id_params);
            $refs_pl = []; foreach ($bind_params_pl as $k => $v) $refs_pl[$k] = &$bind_params_pl[$k];
            call_user_func_array([$stmt_pl, 'bind_param'], $refs_pl);
            $stmt_pl->execute();
            $pl_res = $stmt_pl->get_result();
            while ($pl = $pl_res->fetch_assoc()) {
                if (isset($data[$pl['work_order_id']])) $data[$pl['work_order_id']]['packing_lists'][] = $pl;
            }
            $stmt_pl->close();

            // 5. WO Materials
            $sql_mat = "SELECT work_order_id, material_barcode, material_name, bind_time FROM material_bindings WHERE work_order_id IN ({$id_placeholders})";
            $stmt_mat = $conn->prepare($sql_mat);
            $bind_params_mat = array_merge([$id_types], $id_params);
            $refs_mat = []; foreach ($bind_params_mat as $k => $v) $refs_mat[$k] = &$bind_params_mat[$k];
            call_user_func_array([$stmt_mat, 'bind_param'], $refs_mat);
            $stmt_mat->execute();
            $mat_res = $stmt_mat->get_result();
            while ($r = $mat_res->fetch_assoc()) {
                if(isset($data[$r['work_order_id']])) $data[$r['work_order_id']]['materials'][] = $r;
            }
            $stmt_mat->close();

            $results = array_values($data);
        }

        if (empty($logistics_data) && empty($results) && empty($summary_data)) {
            $message = "⚠️ No records found.";
        } else {
            $message = "✅ Query Completed.";
        }

    } catch (Exception $e) {
        $message = "❌ Error: " . $e->getMessage();
    }
}

function getStatusColor($status) { return match(strtolower($status)) { 'completed' => 'text-green-600 bg-green-100', 'in progress' => 'text-blue-600 bg-blue-100', 'pending' => 'text-yellow-600 bg-yellow-100', 'cancelled' => 'text-red-600 bg-red-100', default => 'text-gray-600 bg-gray-100' }; }
function getResultClass($res) { if (strpos(strtoupper($res), 'OK') !== false) return 'text-green-600 font-bold bg-green-50 px-2 py-0.5 rounded border border-green-200'; if (strpos(strtoupper($res), 'NG') !== false) return 'text-red-600 font-bold bg-red-50 px-2 py-0.5 rounded border border-red-200'; return 'text-gray-400 italic'; }
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracking & Logistics</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <script src="../js/xlsx.full.min.js"></script>
    <style>
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f1f1; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #c1c1c1; border-radius: 3px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #a8a8a8; }
        .logistics-table th, .logistics-table td { white-space: nowrap; }
    </style>
</head>
<body class="bg-gray-100 p-4 md:p-8 font-sans">
    <div class="max-w-7xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        <div class="mb-6 border-b pb-4 flex justify-between items-center">
            <h1 class="text-3xl font-bold text-gray-800 flex items-center">
                <svg class="w-8 h-8 mr-3 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                Tracking & Logistics 
            </h1>
        </div>

        <form method="GET" action="tracking_query.php" class="bg-gray-50 p-6 rounded-lg mb-6 shadow-inner border border-gray-200">
            <div class="flex flex-col md:flex-row gap-4">
                <div class="flex-grow">
                    <input type="text" name="q" value="<?php echo htmlspecialchars($search_query); ?>" required
                           placeholder="🔎 搜尋：車號 (ABC-1234)、出貨單 (SH-...)、裝箱單 (PL-..., BOX...)、工單、浪板 ID..."
                           class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 p-3 border text-lg">
                </div>
                <button type="submit" class="px-8 py-3 border border-transparent text-lg font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700">Search</button>
            </div>
        </form>

        <?php if (!empty($logistics_data)): ?>
        <div class="mb-10 bg-white border border-green-200 rounded-xl shadow-lg overflow-hidden">
            <div class="bg-green-50 px-6 py-4 border-b border-green-200 flex flex-wrap justify-between items-center">
                <div>
                    <h3 class="text-xl font-bold text-green-800 flex items-center">
                        🚚 Logistics Detail View (物流明細表)
                    </h3>
                    <p class="text-sm text-green-600 mt-1">Found <?php echo count($logistics_data); ?> items.</p>
                </div>
                <button onclick="exportToExcel()" class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded inline-flex items-center shadow transition">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                    Export to Excel
                </button>
            </div>
            
            <div class="overflow-x-auto max-h-[500px] custom-scrollbar">
                <table id="logisticsTable" class="min-w-full divide-y divide-gray-200 logistics-table">
                    <thead class="bg-gray-100 sticky top-0 z-10">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-600 uppercase">No.</th>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-600 uppercase">Shipment No</th>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-600 uppercase">Vehicle</th>
                            <th class="px-4 py-3 text-center text-xs font-bold text-gray-600 uppercase">Stack</th>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-600 uppercase">Packing List</th>
                            <th class="px-4 py-3 text-center text-xs font-bold text-gray-600 uppercase">Seq</th>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-600 uppercase">Steel ID</th>
                            <th class="px-4 py-3 text-center text-xs font-bold text-gray-600 uppercase">QA Result</th>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-600 uppercase">Order No</th>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-600 uppercase">Type</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($logistics_data as $index => $row): 
                            $bg_class = ($row['stack_id'] % 2 == 0) ? 'bg-gray-50' : 'bg-white';
                            $shipment_display = !empty($row['shipment_no']) ? $row['shipment_no'] : '-';
                            $vehicle_display = !empty($row['vehicle_no']) ? $row['vehicle_no'] : '-';
                            $stack_display = !empty($row['stack_id']) ? "S{$row['stack_id']}-{$row['stack_seq']}" : '-';
                        ?>
                        <tr class="<?php echo $bg_class; ?> hover:bg-yellow-50 transition">
                            <td class="px-4 py-2 text-sm text-gray-500"><?php echo $index + 1; ?></td>
                            <td class="px-4 py-2 text-sm font-bold text-gray-800"><?php echo htmlspecialchars($shipment_display); ?></td>
                            <td class="px-4 py-2 text-sm text-gray-600"><?php echo htmlspecialchars($vehicle_display); ?></td>
                            <td class="px-4 py-2 text-sm text-center">
                                <span class="bg-blue-100 text-blue-800 py-0.5 px-2 rounded font-bold text-xs"><?php echo htmlspecialchars($stack_display); ?></span>
                            </td>
                            <td class="px-4 py-2 text-sm font-mono font-medium text-purple-700"><?php echo htmlspecialchars($row['packing_list_no']); ?></td>
                            <td class="px-4 py-2 text-sm text-center font-bold text-gray-700">
                                <?php echo htmlspecialchars($row['scan_sequence'] ?? '-'); ?>
                            </td>
                            <td class="px-4 py-2 text-sm font-mono text-blue-600 font-bold"><?php echo htmlspecialchars($row['steel_id_no']); ?></td>
                            <td class="px-4 py-2 text-center">
                                <span class="text-xs font-bold px-2 py-0.5 rounded <?php echo (strpos($row['qa_result'], 'OK') !== false) ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                                    <?php echo htmlspecialchars($row['qa_result']); ?>
                                </span>
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-600"><?php echo htmlspecialchars($row['order_no']); ?></td>
                            <td class="px-4 py-2 text-sm text-gray-600"><?php echo htmlspecialchars($row['plate_type']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($summary_data): ?>
             <div class="mb-8 bg-blue-50 border-l-4 border-blue-500 rounded-lg shadow-md overflow-hidden">
                <div class="bg-blue-100 px-6 py-3 border-b border-blue-200 flex justify-between items-center">
                    <h3 class="text-lg font-bold text-blue-800 flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        Direct Match Summary (精準匹配)
                    </h3>
                    <span class="text-xs text-blue-600 bg-white px-2 py-1 rounded">Match: <?php echo htmlspecialchars($search_query); ?></span>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                        <div class="bg-white p-4 rounded shadow-sm border border-gray-100">
                            <span class="block text-xs text-gray-500 uppercase font-semibold">Module ID</span>
                            <span class="block text-xl font-mono font-bold text-gray-800"><?php echo htmlspecialchars($summary_data['module_id'] ?: '-'); ?></span>
                        </div>
                        <div class="bg-white p-4 rounded shadow-sm border border-gray-100">
                            <span class="block text-xs text-gray-500 uppercase font-semibold">Steel ID</span>
                            <a href="steel_detail.php?sid=<?php echo urlencode($summary_data['steel_id']); ?>" target="_blank" class="block text-xl font-mono font-bold text-blue-600 hover:underline">
                                <?php echo htmlspecialchars($summary_data['steel_id'] ?: '-'); ?>
                            </a>
                        </div>
                        <div class="bg-white p-4 rounded shadow-sm border border-gray-100">
                            <span class="block text-xs text-gray-500 uppercase font-semibold">SN 9G</span>
                            <span class="block text-xl font-mono font-bold text-orange-600"><?php echo htmlspecialchars($summary_data['sn_9g'] ?: '-'); ?></span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="bg-white p-4 rounded shadow-sm border border-gray-100">
                            <h4 class="text-sm font-bold text-gray-700 mb-3 border-b pb-1">Inspection Status / 檢測狀態</h4>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <span class="text-xs text-gray-500 block">EL Result</span>
                                    <span class="<?php echo getResultClass($summary_data['el_result']); ?>">
                                        <?php echo htmlspecialchars($summary_data['el_result']); ?>
                                    </span>
                                </div>
                                <div>
                                    <span class="text-xs text-gray-500 block">Clinching</span>
                                    <span class="<?php echo getResultClass($summary_data['riveting_result']); ?>">
                                        <?php echo htmlspecialchars($summary_data['riveting_result']); ?>
                                    </span>
                                </div>
                                <div class="col-span-2 mt-2">
                                    <span class="text-xs text-gray-500 block">Location</span>
                                    <span class="font-mono text-sm"><?php echo htmlspecialchars($summary_data['location']); ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white p-4 rounded shadow-sm border border-gray-100 flex flex-col">
                            <h4 class="text-sm font-bold text-gray-700 mb-3 border-b pb-1">Project & Materials / 專案與用料</h4>
                            <div class="mb-3">
                                <div class="text-sm font-bold text-gray-800"><?php echo htmlspecialchars($summary_data['project_name']); ?></div>
                                <div class="text-xs text-gray-500">Eng No: <?php echo htmlspecialchars($summary_data['engineering_no']); ?> | Ord No: <?php echo htmlspecialchars($summary_data['order_no']); ?></div>
                            </div>
                            <div class="flex-grow overflow-y-auto max-h-24 custom-scrollbar bg-gray-50 p-2 rounded border border-gray-100">
                                <?php if(!empty($summary_data['materials'])): ?>
                                    <?php foreach($summary_data['materials'] as $mat): ?>
                                        <div class="text-xs text-gray-600 mb-1 border-b border-gray-200 last:border-0 pb-1">
                                            <span class="font-mono font-bold text-gray-800"><?php echo htmlspecialchars($mat['material_barcode']); ?></span>
                                            <span class="ml-1 text-gray-500 truncate"><?php echo htmlspecialchars($mat['material_name']); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="text-xs text-gray-400 italic">No direct material usage found.</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($results)): ?>
            <h2 class="text-xl font-bold text-gray-700 mb-4 border-l-4 border-indigo-500 pl-3">Related Work Orders (關聯工單)</h2>
            <div class="space-y-8">
                <?php foreach ($results as $order): 
                    // 計算邏輯
                    $total_qty = (int)$order['quantity'];
                    $printed_qty = count($order['steel_ids']);
                    $riveted_qty = 0; $assembled_qty = 0;
                    foreach ($order['steel_ids'] as $s) {
                        if($s['is_riveted']) $riveted_qty++;
                        if($s['is_assembled']) $assembled_qty++;
                    }
                    $packed_qty = 0;
                    foreach ($order['packing_lists'] as $p) $packed_qty += $p['total_steel_count'];
                    
                    // 百分比
                    $pct_print = $total_qty > 0 ? min(100, round($printed_qty/$total_qty*100)) : 0;
                    $pct_rivet = $total_qty > 0 ? min(100, round($riveted_qty/$total_qty*100)) : 0;
                    $pct_assem = $total_qty > 0 ? min(100, round($assembled_qty/$total_qty*100)) : 0;
                    $pct_pack  = $total_qty > 0 ? min(100, round($packed_qty/$total_qty*100)) : 0;
                    
                    $status_class = getStatusColor($order['status'] ?? 'Pending');
                ?>
                <div class="border border-gray-200 rounded-xl shadow-lg bg-white overflow-hidden hover:shadow-xl transition-shadow duration-300">
                    <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 flex flex-wrap justify-between items-center gap-4">
                        <div>
                            <div class="text-xs text-gray-500 uppercase tracking-wider mb-1">Work Order</div>
                            <div class="text-2xl font-bold text-indigo-700 flex items-center">
                                <?php echo htmlspecialchars($order['order_no']); ?>
                                <span class="ml-3 px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $status_class; ?>">
                                    <?php echo htmlspecialchars($order['status']); ?>
                                </span>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                             <?php foreach ($order['source'] as $src): ?>
                                <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-gray-200 text-gray-700">From: <?php echo htmlspecialchars($src); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                            <div class="bg-blue-50 p-4 rounded-lg col-span-1 md:col-span-2">
                                <h4 class="text-sm font-bold text-blue-800 uppercase mb-3 border-b border-blue-200 pb-1">Project Info</h4>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div><p class="text-xs text-gray-500">Name</p><p class="font-medium truncate"><?php echo htmlspecialchars($order['project_name'] ?: 'N/A'); ?></p></div>
                                    <div><p class="text-xs text-gray-500">Eng No</p><p class="font-medium font-mono"><?php echo htmlspecialchars($order['engineering_no'] ?: 'N/A'); ?></p></div>
                                </div>
                            </div>
                            
                            <div class="bg-gray-50 p-4 rounded-lg col-span-1 md:col-span-2 border border-gray-200">
                                <h4 class="text-sm font-bold text-gray-800 uppercase mb-3 border-b border-gray-200 pb-1 flex justify-between">
                                    <span>Production Progress</span>
                                    <span class="text-xs text-gray-500">Target: <?php echo number_format($total_qty); ?></span>
                                </h4>
                                
                                <div class="mb-2">
                                    <div class="flex justify-between items-end mb-1">
                                        <span class="text-xs font-bold text-gray-500 uppercase">1. Printed</span>
                                        <span class="text-sm font-bold text-gray-700"><?php echo $printed_qty; ?> <span class="text-xs text-gray-400">/ <?php echo $total_qty; ?></span></span>
                                    </div>
                                    <div class="w-full bg-gray-200 rounded-full h-1.5"><div class="bg-gray-400 h-1.5 rounded-full" style="width: <?php echo $pct_print; ?>%"></div></div>
                                </div>

                                <div class="mb-2">
                                    <div class="flex justify-between items-end mb-1">
                                        <span class="text-xs font-bold text-blue-600 uppercase">2. Clinching</span>
                                        <span class="text-sm font-bold text-blue-700"><?php echo $riveted_qty; ?></span>
                                    </div>
                                    <div class="w-full bg-blue-100 rounded-full h-1.5"><div class="bg-blue-600 h-1.5 rounded-full" style="width: <?php echo $pct_rivet; ?>%"></div></div>
                                </div>

                                <div class="mb-2">
                                    <div class="flex justify-between items-end mb-1">
                                        <span class="text-xs font-bold text-green-600 uppercase">3. Assembly</span>
                                        <span class="text-sm font-bold text-green-700"><?php echo $assembled_qty; ?></span>
                                    </div>
                                    <div class="w-full bg-green-100 rounded-full h-1.5"><div class="bg-green-600 h-1.5 rounded-full" style="width: <?php echo $pct_assem; ?>%"></div></div>
                                </div>

                                <div>
                                    <div class="flex justify-between items-end mb-1">
                                        <span class="text-xs font-bold text-purple-600 uppercase">4. Packed</span>
                                        <span class="text-sm font-bold text-purple-700"><?php echo $packed_qty; ?></span>
                                    </div>
                                    <div class="w-full bg-purple-100 rounded-full h-1.5"><div class="bg-purple-600 h-1.5 rounded-full" style="width: <?php echo $pct_pack; ?>%"></div></div>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div class="border border-gray-200 rounded-lg p-3 h-80 flex flex-col">
                                <div class="font-bold text-sm text-gray-700 mb-2 border-b pb-1">Steel IDs</div>
                                <div class="flex-grow overflow-y-auto custom-scrollbar">
                                    <ul class="space-y-3">
                                        <?php foreach($order['steel_ids'] as $sid): ?>
                                            <li class="text-sm border-b border-gray-100 last:border-0 pb-2">
                                                <div class="flex justify-between items-center mb-1">
                                                    <a href="steel_detail.php?sid=<?php echo urlencode($sid['steel_id_no']); ?>" target="_blank" class="text-blue-700 font-mono font-bold hover:underline">
                                                        <?php echo htmlspecialchars($sid['steel_id_no']); ?>
                                                    </a>
                                                    <span class="text-xs text-gray-400"><?php echo date('m-d H:i', strtotime($sid['print_time'])); ?></span>
                                                </div>
                                                
                                                <div class="flex gap-1 mb-1">
                                                    <?php if(!empty($sid['is_riveted'])): ?>
                                                        <?php if($sid['is_riveted'] === 'Un-hold'): ?>
                                                            <span class="px-1.5 py-0.5 bg-orange-100 text-orange-800 text-[10px] rounded border border-orange-200">Clinched (Un-Hold)</span>
                                                        <?php else: ?>
                                                            <span class="px-1.5 py-0.5 bg-blue-100 text-blue-800 text-[10px] rounded border border-blue-200">Clinched</span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    
                                                    <?php if(!empty($sid['is_assembled'])): ?>
                                                        <?php if($sid['is_assembled'] === 'Un-hold'): ?>
                                                            <span class="px-1.5 py-0.5 bg-orange-100 text-orange-800 text-[10px] rounded border border-orange-200">Assembled (Un-Hold)</span>
                                                        <?php else: ?>
                                                            <span class="px-1.5 py-0.5 bg-green-100 text-green-800 text-[10px] rounded border border-green-200">Assembled</span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </div>

                                                <?php if (!empty($sid['module_info'])): ?>
                                                    <div class="ml-2 pl-2 border-l-2 border-indigo-200 bg-indigo-50 rounded-r p-1 mt-1">
                                                        <?php foreach ($sid['module_info'] as $mod): ?>
                                                            <div class="flex items-center text-xs mb-1 last:mb-0">
                                                                <span class="bg-indigo-100 text-indigo-700 px-1 rounded mr-1">MOD</span>
                                                                <span class="font-mono text-gray-800 mr-2"><?php echo htmlspecialchars($mod['Module_ID']); ?></span>
                                                                <?php if(!empty($mod['sn_9g'])): ?>
                                                                    <span class="bg-orange-100 text-orange-700 px-1 rounded mr-1">9G</span>
                                                                    <span class="font-mono text-gray-600"><?php echo htmlspecialchars($mod['sn_9g']); ?></span>
                                                                <?php endif; ?>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if(!empty($sid['usage'])): ?>
                                                    <?php foreach($sid['usage'] as $u): ?>
                                                        <div class="text-[10px] text-gray-500 truncate mt-0.5">
                                                            🔗 <?php echo $u['material_barcode']; ?>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>

                                                <?php if(!empty($sid['packing_list_no'])): ?>
                                                    <div class="text-[10px] text-purple-700 mt-0.5 font-mono">
                                                        📦 <?php echo $sid['packing_list_no']; ?>
                                                        <?php if(!empty($sid['shipment_no'])): ?>
                                                            <br>🚚 <?php echo $sid['shipment_no']; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>

                            <div class="border border-gray-200 rounded-lg p-3 h-80 flex flex-col">
                                <div class="font-bold text-sm text-gray-700 mb-2 border-b pb-1">Materials</div>
                                <div class="flex-grow overflow-y-auto custom-scrollbar">
                                    <ul class="space-y-1">
                                        <?php foreach($order['materials'] as $m): ?>
                                            <li class="text-sm border-b border-gray-100 last:border-0 pb-1">
                                                <div class="flex justify-between">
                                                    <code class="text-yellow-700 font-mono"><?php echo htmlspecialchars($m['material_barcode']); ?></code>
                                                    <span class="text-xs text-gray-400"><?php echo date('m-d H:i', strtotime($m['bind_time'])); ?></span>
                                                </div>
                                                <div class="text-xs text-gray-500 truncate"><?php echo htmlspecialchars($m['material_name']); ?></div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>

                            <div class="border border-purple-200 rounded-lg p-3 h-80 flex flex-col bg-purple-50">
                                <div class="font-bold text-sm text-purple-800 mb-2 border-b border-purple-200 pb-1">Packing Lists</div>
                                <div class="flex-grow overflow-y-auto custom-scrollbar">
                                    <ul class="space-y-2">
                                        <?php foreach($order['packing_lists'] as $pl): ?>
                                            <li class="text-sm bg-white border border-purple-100 rounded p-2 shadow-sm">
                                                <div class="font-bold text-gray-800"><?php echo $pl['packing_list_no']; ?></div>
                                                <div class="text-xs text-gray-500">Qty: <?php echo $pl['total_steel_count']; ?></div>
                                                <?php if(!empty($pl['shipment_no'])): ?>
                                                    <div class="mt-1 text-xs text-green-700 font-bold bg-green-50 px-1 rounded">
                                                        🚚 <?php echo $pl['shipment_no']; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function exportToExcel() {
            var wb = XLSX.utils.table_to_book(document.getElementById('logisticsTable'), {sheet:"Logistics Detail"});
            var wbout = XLSX.write(wb, {bookType:'xlsx', bookSST:true, type: 'binary'});
            function s2ab(s) {
                var buf = new ArrayBuffer(s.length);
                var view = new Uint8Array(buf);
                for (var i=0; i<s.length; i++) view[i] = s.charCodeAt(i) & 0xFF;
                return buf;
            }
            var blob = new Blob([s2ab(wbout)],{type:"application/octet-stream"});
            var link = document.createElement('a');
            link.href = window.URL.createObjectURL(blob);
            link.download = "Logistics_Report_<?php echo date('Ymd_His'); ?>.xlsx";
            link.click();
        }
    </script>
</body>
</html>