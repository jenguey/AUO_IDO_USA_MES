<?php
// 檔案: USA/wo/production_dashboard.php
// 功能: 生產狀況總覽 (已更新：獨立查詢 el_report_data，並修復 Tailwind 顏色缺漏問題)

include '../batchapp/db.php';

// 設定時區
date_default_timezone_set('Asia/Taipei');

// 1. 取得所有狀態為 "In Progress" 的工單
$sql_wo = "SELECT w.*, p.project_name, p.engineering_no 
           FROM work_orders w 
           LEFT JOIN projects p ON w.project_id = p.id 
           WHERE w.status = 'In Progress' 
           ORDER BY w.id DESC";
$res_wo = $conn->query($sql_wo);
$work_orders = [];
$wo_ids = [];

if ($res_wo) {
    while ($row = $res_wo->fetch_assoc()) {
        $work_orders[$row['id']] = $row;
        $work_orders[$row['id']]['stats'] = [
            'target' => (int)$row['quantity'],
            'printed' => 0,
            'clinched' => 0,
            'assembled' => 0,
            'el2' => 0,
            'packed' => 0,
            'shipped' => 0,
            'hold' => 0
        ];
        $work_orders[$row['id']]['items'] = []; 
        $wo_ids[] = $row['id'];
    }
}

if (empty($wo_ids)) {
    $wo_ids_str = "0";
} else {
    $wo_ids_str = implode(',', $wo_ids);
}

// =========================================================
// 2. 批次查詢所有相關數據
// =========================================================

$sql_steel = "SELECT id, work_order_id, steel_id_no, print_time FROM steel_ids WHERE work_order_id IN ($wo_ids_str)";
$res_steel = $conn->query($sql_steel);

$all_steel_ids = []; 
$steel_details = []; 

if ($res_steel) {
    while ($row = $res_steel->fetch_assoc()) {
        $sid = $row['steel_id_no'];
        $wid = $row['work_order_id'];
        
        $all_steel_ids[$sid] = $wid;
        
        $steel_details[$sid] = [
            'id' => $sid,
            'wo_id' => $wid,
            'printed' => true, 
            'clinched' => false,
            'assembled' => false,
            'el2' => false,
            'packed' => false,
            'shipped' => false,
            'hold' => false,
            'hold_reason' => ''
        ];

        if (isset($work_orders[$wid])) {
            $work_orders[$wid]['stats']['printed']++;
            $work_orders[$wid]['items'][$sid] = &$steel_details[$sid];
        }
    }
}

if (!empty($all_steel_ids)) {
    $sids_escaped = array_map(function($id) use ($conn) { return "'" . $conn->real_escape_string($id) . "'"; }, array_keys($all_steel_ids));
    $sids_in_sql = implode(',', $sids_escaped);

    // =========================================================
    // B. 查詢生產進度 (Clinching & Assembly)
    // =========================================================
    $sql_prog = "SELECT Steel_ID, EQP_ID 
                 FROM inspenction_report 
                 WHERE Steel_ID IN ($sids_in_sql) 
                 AND EQP_ID IN ('Z1PMCLH001', 'Z1PMASM001')
                 AND Status02 = 'Steel'
                 GROUP BY Steel_ID, EQP_ID"; 
    
    $res_prog = $conn->query($sql_prog);
    if ($res_prog) {
        while ($row = $res_prog->fetch_assoc()) {
            $sid = trim($row['Steel_ID']);
            $eqp = strtoupper(trim($row['EQP_ID']));
            
            if (isset($steel_details[$sid])) {
                if ($eqp === 'Z1PMCLH001') {
                    if (!$steel_details[$sid]['clinched']) {
                        $steel_details[$sid]['clinched'] = true;
                        $work_orders[$steel_details[$sid]['wo_id']]['stats']['clinched']++;
                    }
                }
                if ($eqp === 'Z1PMASM001') {
                    if (!$steel_details[$sid]['assembled']) {
                        $steel_details[$sid]['assembled'] = true;
                        $work_orders[$steel_details[$sid]['wo_id']]['stats']['assembled']++;
                    }
                }
            }
        }
    }

    // B-2. 追加查詢：從 defect_logs 抓取 Repair & Un-hold 的紀錄作為站點完成依據
    $sql_defect_prog = "SELECT steel_id, station_type 
                        FROM defect_logs 
                        WHERE steel_id IN ($sids_in_sql) 
                        AND station_type IN ('CLH', 'ASM') 
                        AND action_type = 'Repair' 
                        AND final_rejudge = 'Un-hold'";
                        
    $res_defect_prog = $conn->query($sql_defect_prog);
    if ($res_defect_prog) {
        while ($row = $res_defect_prog->fetch_assoc()) {
            $sid = trim($row['steel_id']);
            $station = strtoupper(trim($row['station_type']));
            
            if (isset($steel_details[$sid])) {
                if ($station === 'CLH') {
                    // 只有在「未完成 (false)」的狀態下，才補上 Un-hold 與加總數量
                    // 如果原本已經是 true，則直接略過，維持正常 YES 狀態
                    if ($steel_details[$sid]['clinched'] === false) {
                        $steel_details[$sid]['clinched'] = 'Un-hold';
                        $work_orders[$steel_details[$sid]['wo_id']]['stats']['clinched']++;
                    } 
                }
                
                if ($station === 'ASM') {
                    // 同理，只針對尚未報工的項目進行處理
                    if ($steel_details[$sid]['assembled'] === false) {
                        $steel_details[$sid]['assembled'] = 'Un-hold';
                        $work_orders[$steel_details[$sid]['wo_id']]['stats']['assembled']++;
                    } 
                }
            }
        }
    }

    // C. 獨立查詢 EL2 狀態 (來自 el_report_data，使用 metal_sheet_id)
    try {
        $sql_el = "SELECT metal_sheet_id FROM el_report_data WHERE metal_sheet_id IN ($sids_in_sql)";
        $res_el = $conn->query($sql_el);
        
        if ($res_el) {
            while ($row = $res_el->fetch_assoc()) {
                $sid = trim($row['metal_sheet_id']); 
                
                if (isset($steel_details[$sid])) {
                    if (!$steel_details[$sid]['el2']) {
                        $steel_details[$sid]['el2'] = true;
                        $work_orders[$steel_details[$sid]['wo_id']]['stats']['el2']++;
                    }
                }
            }
        }
    } catch (Exception $e) {
        // 忽略錯誤或自行記錄
    }

    // D. 查詢 HOLD 狀態
    $sql_defect = "SELECT steel_id, defect_code, action_type, final_rejudge 
                   FROM defect_logs 
                   WHERE steel_id IN ($sids_in_sql) 
                   ORDER BY id ASC";
    
    $res_defect = $conn->query($sql_defect);
    $temp_defect_status = [];
    
    if ($res_defect) {
        while ($row = $res_defect->fetch_assoc()) {
            $temp_defect_status[$row['steel_id']] = $row;
        }
    }

    foreach ($temp_defect_status as $sid => $log) {
        if (isset($steel_details[$sid])) {
            if ($log['final_rejudge'] !== 'Un-hold') {
                $steel_details[$sid]['hold'] = true;
                $status_str = $log['final_rejudge'] ?: ($log['action_type'] ?: 'Pending');
                $steel_details[$sid]['hold_reason'] = $log['defect_code'] . " ($status_str)";
                $work_orders[$steel_details[$sid]['wo_id']]['stats']['hold']++;
            }
        }
    }

    // E. 查詢打包狀態
    $sql_packed = "SELECT steel_id_no FROM packing_list_details WHERE steel_id_no IN ($sids_in_sql)";
    $res_packed = $conn->query($sql_packed);
    if ($res_packed) {
        while ($row = $res_packed->fetch_assoc()) {
            $sid = $row['steel_id_no'];
            if (isset($steel_details[$sid])) {
                $steel_details[$sid]['packed'] = true;
                $work_orders[$steel_details[$sid]['wo_id']]['stats']['packed']++;
            }
        }
    }

    // F. 查詢出貨狀態
    $sql_shipped = "SELECT pld.steel_id_no 
                    FROM packing_list_details pld
                    JOIN packing_lists pl ON pld.packing_list_id = pl.id
                    JOIN shipment_details sd ON pl.packing_list_no = sd.packing_list_no
                    WHERE pld.steel_id_no IN ($sids_in_sql)";
    
    $res_shipped = $conn->query($sql_shipped);
    if ($res_shipped) {
        while ($row = $res_shipped->fetch_assoc()) {
            $sid = $row['steel_id_no'];
            if (isset($steel_details[$sid])) {
                $steel_details[$sid]['shipped'] = true;
                $work_orders[$steel_details[$sid]['wo_id']]['stats']['shipped']++;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Production Status Dashboard</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <style>
        .progress-bar-bg { background-color: #e5e7eb; border-radius: 9999px; height: 8px; overflow: hidden; }
        .progress-bar-fill { height: 100%; transition: width 0.5s ease-in-out; }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        
        /* 🟢 強制定義 EL2 的顏色，破解 Tailwind CSS 沒編譯到的問題 */
        .color-el2-bg { background-color: #14b8a6 !important; } /* 進度條藍綠色 */
        .color-el2-text { color: #0d9488 !important; }       /* 標題與 OK 字樣 */
        .color-el2-num { color: #0f766e !important; }        /* 大數字顏色 */
        .hover-el2-bg:hover { background-color: #f0fdfa !important; } /* 滑鼠移過去的背景色 */
    </style>
    <script>
        function toggleDetails(woId) {
            const row = document.getElementById('details-' + woId);
            const btn = document.getElementById('btn-' + woId);
            if (row.classList.contains('hidden')) {
                row.classList.remove('hidden');
                btn.innerText = 'Collapse -';
                btn.classList.add('bg-gray-200');
            } else {
                row.classList.add('hidden');
                btn.innerText = 'Details +';
                btn.classList.remove('bg-gray-200');
            }
        }

        function filterTable(woId, status) {
            const detailsRow = document.getElementById('details-' + woId);
            const toggleBtn = document.getElementById('btn-' + woId);
            
            if (detailsRow.classList.contains('hidden')) {
                detailsRow.classList.remove('hidden');
                toggleBtn.innerText = 'Collapse -';
                toggleBtn.classList.add('bg-gray-200');
            }

            const tableId = 'table-' + woId;
            const rows = document.querySelectorAll(`#${tableId} tbody tr`);
            let visibleCount = 0;
            
            rows.forEach(row => {
                if (status === 'all') {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    if (row.classList.contains('status-' + status)) {
                        row.style.display = '';
                        visibleCount++;
                    } else {
                        row.style.display = 'none';
                    }
                }
            });

            const titleEl = document.getElementById('list-title-' + woId);
            let statusText = status === 'all' ? 'All Items' : status.toUpperCase();
            titleEl.innerText = `${statusText} List (${visibleCount})`;
        }
    </script>
</head>
<body class="bg-gray-100 p-4 md:p-8 font-sans">
    
    <div class="max-w-[1600px] mx-auto">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-3xl font-bold text-gray-800 flex items-center">
                <span class="bg-indigo-600 text-white p-2 rounded mr-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                </span>
                Production Dashboard / 生產進度看板
            </h1>
            <div class="mt-3 inline-flex items-center bg-white border border-gray-300 rounded px-3 py-1 text-sm shadow-sm">
                    <span class="text-gray-600">最後更新：</span>
                    <span class="font-bold text-blue-600 ml-1"><?php echo date('H:i:s'); ?></span>
                    <span class="mx-3 text-gray-300">|</span>
                    <span class="text-gray-600">下次更新：</span>
                    <span id="countdown" class="font-bold text-red-500 mx-1">60</span>
                    <span class="text-gray-600">秒</span>
            </div>
            <div class="space-x-2">
                <a href="workorder_list.php" class="text-gray-600 hover:text-gray-900 font-medium">Work Orders</a>
                <span class="text-gray-300">|</span>
                <a href="tracking_query.php" class="text-gray-600 hover:text-gray-900 font-medium">Query Tool</a>
                <span class="text-gray-300">|</span>
                <a href="../report/defect_manage.php" class="text-gray-600 hover:text-gray-900 font-medium">Defects</a>
            </div>
        </div>

        <?php if (empty($work_orders)): ?>
            <div class="bg-white p-8 rounded-lg shadow-lg text-center">
                <p class="text-gray-500 text-lg">No Work Orders currently "In Progress".</p>
                <a href="workorder_list.php" class="mt-4 inline-block text-indigo-600 hover:underline">Go to Work Order List</a>
            </div>
        <?php else: ?>

            <div class="space-y-6">
                <?php foreach ($work_orders as $wo_id => $wo): 
                    $s = $wo['stats'];
                    $target = $s['target'] > 0 ? $s['target'] : 1; 
                    
                    $pct_printed = min(100, round(($s['printed'] / $target) * 100));
                    $pct_clinched = min(100, round(($s['clinched'] / $target) * 100));
                    $pct_assembled = min(100, round(($s['assembled'] / $target) * 100));
                    $pct_el2 = min(100, round(($s['el2'] / $target) * 100)); 
                    $pct_packed = min(100, round(($s['packed'] / $target) * 100));
                    $pct_shipped = min(100, round(($s['shipped'] / $target) * 100));
                ?>
                
                <div class="bg-white rounded-lg shadow-md border border-gray-200 overflow-hidden">
                    
                    <div class="p-4 bg-gray-50 border-b border-gray-200 flex flex-wrap justify-between items-center gap-4">
                        <div class="flex items-center gap-4">
                            <div>
                                <div class="text-xs text-gray-500 uppercase font-bold tracking-wider">Order No</div>
                                <div class="text-xl font-extrabold text-indigo-700"><?php echo htmlspecialchars($wo['order_no']); ?></div>
                            </div>
                            <div class="hidden md:block h-8 border-l border-gray-300"></div>
                            <div>
                                <div class="text-xs text-gray-500 uppercase font-bold tracking-wider">Project</div>
                                <div class="font-medium text-gray-800">
                                    <?php echo htmlspecialchars($wo['project_name'] ?: '-'); ?>
                                    <span class="text-xs text-gray-500 ml-1 font-mono"><?php echo htmlspecialchars($wo['engineering_no'] ?: ''); ?></span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-6">
                            <div class="text-right">
                                <div class="text-xs text-gray-500 uppercase font-bold">Target Qty</div>
                                <div class="text-lg font-bold text-gray-900"><?php echo number_format($wo['quantity']); ?></div>
                            </div>
                            <button id="btn-<?php echo $wo_id; ?>" onclick="toggleDetails(<?php echo $wo_id; ?>)" class="px-4 py-2 border border-indigo-500 text-indigo-600 rounded hover:bg-indigo-50 font-bold transition">
                                Details +
                            </button>
                        </div>
                    </div>

                    <div class="p-6 grid grid-cols-2 md:grid-cols-3 lg:grid-cols-7 gap-6 text-center divide-x divide-gray-100">
                        
                        <div class="px-2 cursor-pointer hover:bg-gray-100 rounded transition duration-200 p-2 group" onclick="filterTable(<?php echo $wo_id; ?>, 'printed')">
                            <div class="text-xs font-bold text-gray-500 uppercase mb-1 group-hover:text-gray-700">1. Printed</div>
                            <div class="text-2xl font-bold text-gray-800 mb-1 group-hover:scale-110 transform transition"><?php echo $s['printed']; ?></div>
                            <div class="progress-bar-bg"><div class="progress-bar-fill bg-gray-500" style="width: <?php echo $pct_printed; ?>%"></div></div>
                            <div class="text-xs text-gray-400 mt-1"><?php echo $pct_printed; ?>%</div>
                        </div>

                        <div class="px-2 cursor-pointer hover:bg-blue-50 rounded transition duration-200 p-2 group" onclick="filterTable(<?php echo $wo_id; ?>, 'clinched')">
                            <div class="text-xs font-bold text-blue-600 uppercase mb-1 group-hover:text-blue-800">2. Clinching</div>
                            <div class="text-2xl font-bold text-blue-700 mb-1 group-hover:scale-110 transform transition"><?php echo $s['clinched']; ?></div>
                            <div class="progress-bar-bg"><div class="progress-bar-fill bg-blue-500" style="width: <?php echo $pct_clinched; ?>%"></div></div>
                            <div class="text-xs text-gray-400 mt-1"><?php echo $pct_clinched; ?>%</div>
                        </div>

                        <div class="px-2 cursor-pointer hover:bg-green-50 rounded transition duration-200 p-2 group" onclick="filterTable(<?php echo $wo_id; ?>, 'assembled')">
                            <div class="text-xs font-bold text-green-600 uppercase mb-1 group-hover:text-green-800">3. Assembly</div>
                            <div class="text-2xl font-bold text-green-700 mb-1 group-hover:scale-110 transform transition"><?php echo $s['assembled']; ?></div>
                            <div class="progress-bar-bg"><div class="progress-bar-fill bg-green-500" style="width: <?php echo $pct_assembled; ?>%"></div></div>
                            <div class="text-xs text-gray-400 mt-1"><?php echo $pct_assembled; ?>%</div>
                        </div>

                        <div class="px-2 cursor-pointer hover-el2-bg rounded transition duration-200 p-2 group" onclick="filterTable(<?php echo $wo_id; ?>, 'el2')">
                            <div class="text-xs font-bold color-el2-text uppercase mb-1">4. EL2</div>
                            <div class="text-2xl font-bold color-el2-num mb-1 group-hover:scale-110 transform transition"><?php echo $s['el2']; ?></div>
                            <div class="progress-bar-bg"><div class="progress-bar-fill color-el2-bg" style="width: <?php echo $pct_el2; ?>%"></div></div>
                            <div class="text-xs text-gray-400 mt-1"><?php echo $pct_el2; ?>%</div>
                        </div>

                        <div class="px-2 cursor-pointer hover:bg-purple-50 rounded transition duration-200 p-2 group" onclick="filterTable(<?php echo $wo_id; ?>, 'packed')">
                            <div class="text-xs font-bold text-purple-600 uppercase mb-1 group-hover:text-purple-800">5. Packed</div>
                            <div class="text-2xl font-bold text-purple-700 mb-1 group-hover:scale-110 transform transition"><?php echo $s['packed']; ?></div>
                            <div class="progress-bar-bg"><div class="progress-bar-fill bg-purple-500" style="width: <?php echo $pct_packed; ?>%"></div></div>
                            <div class="text-xs text-gray-400 mt-1"><?php echo $pct_packed; ?>%</div>
                        </div>

                        <div class="px-2 cursor-pointer hover:bg-gray-100 rounded transition duration-200 p-2 group" onclick="filterTable(<?php echo $wo_id; ?>, 'shipped')">
                            <div class="text-xs font-bold text-gray-800 uppercase mb-1">6. Shipped</div>
                            <div class="text-2xl font-bold text-gray-900 mb-1 group-hover:scale-110 transform transition"><?php echo $s['shipped']; ?></div>
                            <div class="progress-bar-bg"><div class="progress-bar-fill bg-black" style="width: <?php echo $pct_shipped; ?>%"></div></div>
                            <div class="text-xs text-gray-400 mt-1"><?php echo $pct_shipped; ?>%</div>
                        </div>

                        <div class="px-2 cursor-pointer rounded transition duration-200 p-2 group <?php echo $s['hold'] > 0 ? 'bg-red-50 hover:bg-red-100' : 'hover:bg-gray-50'; ?>" onclick="filterTable(<?php echo $wo_id; ?>, 'hold')">
                            <div class="text-xs font-bold text-red-600 uppercase mb-1">⚠️ HOLD</div>
                            <div class="text-2xl font-bold text-red-600 mb-1 group-hover:scale-110 transform transition"><?php echo $s['hold']; ?></div>
                            <?php if ($s['hold'] > 0): ?>
                                <span class="inline-block px-2 py-0.5 bg-red-100 text-red-800 text-xs rounded-full animate-pulse">Action Req.</span>
                            <?php else: ?>
                                <span class="text-gray-300 text-xs">-- Clean --</span>
                            <?php endif; ?>
                        </div>

                    </div>

                    <div id="details-<?php echo $wo_id; ?>" class="hidden border-t border-gray-200 bg-gray-50 p-4 transition-all duration-300">
                        <div class="flex justify-between items-center mb-3">
                            <h3 class="text-sm font-bold text-gray-700 flex items-center">
                                <span class="mr-2 text-indigo-600">▼</span>
                                <span id="list-title-<?php echo $wo_id; ?>">All Items (<?php echo count($wo['items']); ?>)</span>
                            </h3>
                            <button onclick="filterTable(<?php echo $wo_id; ?>, 'all')" class="text-xs bg-white border border-gray-300 px-3 py-1 rounded hover:bg-gray-100 text-gray-600">
                                ↺ Reset / Show All
                            </button>
                        </div>
                        
                        <div class="overflow-x-auto bg-white rounded shadow-sm border border-gray-200 max-h-[500px] overflow-y-auto">
                            <table id="table-<?php echo $wo_id; ?>" class="min-w-full text-xs md:text-sm">
                                <thead class="bg-gray-100 text-gray-600 uppercase leading-normal sticky top-0 z-10 shadow-sm">
                                    <tr>
                                        <th class="py-2 px-4 text-left bg-gray-100">Steel ID</th>
                                        <th class="py-2 px-4 text-center bg-gray-100">Printed</th>
                                        <th class="py-2 px-4 text-center bg-gray-100">Clinching</th>
                                        <th class="py-2 px-4 text-center bg-gray-100">Assembly</th>
                                        <th class="py-2 px-4 text-center bg-gray-100">EL2</th> 
                                        <th class="py-2 px-4 text-center bg-gray-100">Packed</th>
                                        <th class="py-2 px-4 text-center bg-gray-100">Shipped</th>
                                        <th class="py-2 px-4 text-left bg-gray-100">HOLD Status</th>
                                    </tr>
                                </thead>
                                <tbody class="text-gray-600">
                                    <?php foreach ($wo['items'] as $item): 
                                        $filter_classes = [];
                                        if ($item['printed']) $filter_classes[] = 'status-printed';
                                        if ($item['clinched']) $filter_classes[] = 'status-clinched';
                                        if ($item['assembled']) $filter_classes[] = 'status-assembled';
                                        if ($item['el2']) $filter_classes[] = 'status-el2'; 
                                        if ($item['packed']) $filter_classes[] = 'status-packed';
                                        if ($item['shipped']) $filter_classes[] = 'status-shipped';
                                        if ($item['hold']) $filter_classes[] = 'status-hold';
                                        $filter_class_str = implode(' ', $filter_classes);

                                        $row_bg = $item['hold'] ? 'bg-red-50 hover:bg-red-100' : ($item['shipped'] ? 'bg-gray-50 text-gray-400' : 'hover:bg-blue-50');
                                    ?>
                                    <tr class="border-b border-gray-100 last:border-0 <?php echo $row_bg . ' ' . $filter_class_str; ?>">
                                        <td class="py-2 px-4 font-mono font-bold">
                                            <a href="steel_detail.php?sid=<?php echo urlencode($item['id']); ?>" target="_blank" class="text-blue-600 hover:underline hover:text-blue-800 flex items-center">
                                                <?php echo htmlspecialchars($item['id']); ?>
                                                <svg class="w-3 h-3 ml-1 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                                            </a>
                                        </td>
                                        <td class="py-2 px-4 text-center text-green-500">✔</td>
                                        <td class="py-2 px-4 text-center">
                                             <?php 
                                                   if ($item['clinched'] === 'Un-hold') {
                                                       echo '<span class="text-orange-500 font-bold">Un-Hold</span>'; }
                                                   else {  echo $item['clinched'] ? '<span class="text-blue-600 font-bold">YES</span>' : '<span class="text-gray-300">-</span>'; } ?>
                                        </td>
                                        <td class="py-2 px-4 text-center">
                                             <?php 
                                                   if ($item['assembled'] === 'Un-hold') {
                                                       echo '<span class="text-orange-500 font-bold">Un-Hold</span>'; } 
                                                   else {  echo $item['assembled'] ? '<span class="text-green-600 font-bold">YES</span>' : '<span class="text-gray-300">-</span>'; } ?>
                                        </td>
                                        <td class="py-2 px-4 text-center">
                                            <?php echo $item['el2'] ? '<span class="color-el2-text font-bold">YES</span>' : '<span class="text-gray-300">-</span>'; ?>
                                        </td>
                                        <td class="py-2 px-4 text-center">
                                            <?php echo $item['packed'] ? '<span class="text-purple-600 font-bold">Yes</span>' : '<span class="text-gray-300">-</span>'; ?>
                                        </td>
                                        <td class="py-2 px-4 text-center">
                                            <?php echo $item['shipped'] ? '<span class="text-gray-800 font-bold">Yes</span>' : '<span class="text-gray-300">-</span>'; ?>
                                        </td>
                                        <td class="py-2 px-4 text-left">
                                            <?php if ($item['hold']): ?>
                                                <span class="bg-red-100 text-red-700 px-2 py-0.5 rounded text-xs font-bold border border-red-200">
                                                    <?php echo htmlspecialchars($item['hold_reason']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-green-500 text-xs">Pass</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>
    </div>
    <script>
        let timeLeft = 60;
        const countdownElement = document.getElementById('countdown');

        setInterval(function() {
            timeLeft--;
            if (countdownElement) {
                countdownElement.innerText = timeLeft;
            }
            
            // 當倒數到 0 時，重新整理頁面
            if (timeLeft <= 0) {
                window.location.href = window.location.href;
            }
        }, 1000); 
    </script>
</body>
</html>
<?php if(isset($conn)) $conn->close(); ?>