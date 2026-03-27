<?php
// steel_detail.php — v2.1
// 更新: 加入 Defect History (缺陷紀錄) 查詢功能
// 功能: 完整顯示浪板的用料、檔案、EL、檢測、移動紀錄、物流狀態以及缺陷處置

include '../batchapp/db.php';

// 取得 URL 傳入的 Steel ID
$steel_id = isset($_GET['sid']) ? trim($_GET['sid']) : '';

// 初始化資料陣列
$data = [
    'usage' => [],
    'files' => [],
    'el' => [],
    'inspection' => [],
    'move' => [],
    'packing' => [], // 打包出貨資訊
    'defect' => []   // 新增: 缺陷紀錄
];

$module_ids = []; 
$error = "";
$debug_msgs = []; 

if ($steel_id === "") {
    $error = "未提供 Steel ID / No Steel ID provided.";
} else {

    // =========================================================
    // 【步驟 1】: 找出所有非空的 Module_ID
    // =========================================================
    try {
        $sql_find_module = "SELECT DISTINCT Module_ID FROM inspenction_report WHERE Steel_ID = ?";
        if ($stmt_mod = $conn->prepare($sql_find_module)) {
            $stmt_mod->bind_param("s", $steel_id);
            $stmt_mod->execute();
            $stmt_mod->bind_result($found_module_id);
            while ($stmt_mod->fetch()) {
                $clean_id = trim($found_module_id);
                if (!empty($clean_id)) {
                    $module_ids[] = $clean_id;
                }
            }
            $stmt_mod->close();
        }
    } catch (Exception $e) {
        $debug_msgs[] = "Module ID lookup error: " . $e->getMessage();
    }

    // =========================================================
    // 【步驟 2】: 搜尋檔案 (動態 SQL)
    // =========================================================
    try {
        $sql_files = "SELECT id, filename, move_date, source_path, destination_path
                      FROM file_move_log
                      WHERE filename LIKE ? ";
        $types = "s";
        $params = ["%" . $steel_id . "%"];
        foreach ($module_ids as $mid) {
            $sql_files .= " OR filename LIKE ? ";
            $types .= "s";
            $params[] = "%" . $mid . "%";
        }
        $sql_files .= " ORDER BY move_date DESC";
        if ($stmt = $conn->prepare($sql_files)) {
            $bind_names = [$types];
            for ($i = 0; $i < count($params); $i++) $bind_names[] = &$params[$i];
            call_user_func_array(array($stmt, 'bind_param'), $bind_names);
            $stmt->execute();
            $file_result = $stmt->get_result();
            $temp_files = [];
            while ($row = $file_result->fetch_assoc()) {
                $row['download_url'] = convertToQnapDownloadURL($row['destination_path']);
                $matched_sources = [];
                if (strpos($row['filename'], $steel_id) !== false) $matched_sources[] = 'Steel ID';
                foreach ($module_ids as $mid) {
                    if (strpos($row['filename'], $mid) !== false) {
                        $matched_sources[] = 'Module: ' . $mid;
                        break;
                    }
                }
                $row['match_source'] = implode(', ', $matched_sources);
                if (empty($row['match_source'])) { $row['match_source'] = 'Related'; }
                $temp_files[$row['id']] = $row;
            }
            $data['files'] = array_values($temp_files);
            usort($data['files'], function($a, $b) { return strtotime($b['move_date']) - strtotime($a['move_date']); });
            $stmt->close();
        }
    } catch (Exception $e) {
        $debug_msgs[] = "File query error: " . $e->getMessage();
    }

    // =========================================================
    // 3. 查詢用料資訊
    // =========================================================
    try {
        $sql = "SELECT * FROM steel_material_usage WHERE steel_id_no = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $steel_id);
            $stmt->execute();
            $data['usage'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    } catch (Exception $e) {
        $debug_msgs[] = "Usage query error: " . $e->getMessage();
    }

    // =========================================================
    // 4. 查詢 EL Report
    // =========================================================
    try {
        $sql = "SELECT * FROM el_report_data WHERE metal_sheet_id = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $steel_id);
            $stmt->execute();
            $data['el'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    } catch (Exception $e) {
        $debug_msgs[] = "EL query error: " . $e->getMessage();
    }

    // =========================================================
    // 5. 查詢檢驗報告
    // =========================================================
    try {
        $sql = "SELECT * FROM inspenction_report WHERE Steel_ID = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $steel_id);
            $stmt->execute();
            $data['inspection'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    } catch (Exception $e) {
        $debug_msgs[] = "Inspection query error: " . $e->getMessage();
    }

    // =========================================================
    // 6. 查詢移動報告
    // =========================================================
    try {
        $sql = "SELECT * FROM move_report WHERE wip_id = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $steel_id);
            $stmt->execute();
            $data['move'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    } catch (Exception $e) {
        $debug_msgs[] = "Move query error: " . $e->getMessage();
    }

    // =========================================================
    // 7. 查詢打包與出貨資訊 (Packing & Shipment)
    // =========================================================
    try {
        // 透過 packing_list_details 關聯 packing_lists，再關聯 shipments
        $sql_packing = "
            SELECT 
                pl.packing_list_no,
                pl.created_at AS packed_date,
                pl.total_steel_count,
                pld.scan_sequence,
                s.shipment_no,
                s.vehicle_no,
                s.created_at AS ship_date,
                sd.stack_id,
                sd.stack_seq
            FROM packing_list_details pld
            JOIN packing_lists pl ON pld.packing_list_id = pl.id
            LEFT JOIN shipment_details sd ON pl.packing_list_no = sd.packing_list_no
            LEFT JOIN shipments s ON sd.shipment_id = s.id
            WHERE pld.steel_id_no = ?
            ORDER BY pl.created_at DESC
        ";
        if ($stmt = $conn->prepare($sql_packing)) {
            $stmt->bind_param("s", $steel_id);
            $stmt->execute();
            $data['packing'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    } catch (Exception $e) {
        $debug_msgs[] = "Packing query error: " . $e->getMessage();
    }

    // =========================================================
    // 8. 【新增】查詢缺陷紀錄 (Defect Logs)
    // =========================================================
    try {
        // 依照建立時間倒序排列
        $sql_defect = "SELECT * FROM defect_logs WHERE steel_id = ? ORDER BY created_at DESC";
        if ($stmt = $conn->prepare($sql_defect)) {
            $stmt->bind_param("s", $steel_id);
            $stmt->execute();
            $data['defect'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    } catch (Exception $e) {
        $debug_msgs[] = "Defect query error: " . $e->getMessage();
    }
}

// QNAP 下載連結轉換函數
function convertToQnapDownloadURL($full_path) {
    $ssid_map = [
        'Clinching01' => '675bc882527c4cb092fe01dcaa1ed6b2',
        'Clinching02' => '6098f71c0a0f4735be320a3d903c95b4',
        'EL01'        => 'a2dc978a2b084033ba645d379588ed0c',
        'EL02'        => '9fc995d9967f46da8e8dcdd2e7915fac'
    ];
    $full_path = str_replace("//", "/", $full_path);
    $folder_name = '';
    if (preg_match('#^/share/([^/]+)#', $full_path, $matches)) {
        $folder_name = $matches[1];
    }
    $current_ssid = isset($ssid_map[$folder_name]) ? $ssid_map[$folder_name] : '';
    $relative_path = preg_replace("#^/share/[^/]+#", "", $full_path); 
    $relative_path = ltrim($relative_path, "/");
    $path = dirname($relative_path);
    $filename = basename($relative_path);
    $path_encoded = urlencode($path == "." ? "/" : "/" . $path);
    $filename_encoded = urlencode($filename);
    $ts = time() * 1000; 
    return "http://192.168.1.150:8080/share.cgi?ssid={$current_ssid}"
         . "&openfolder=forcedownload&ep=&_dc={$ts}"
         . "&fid={$current_ssid}"
         . "&filename={$filename_encoded}"
         . "&path={$path_encoded}";
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Steel Detail: <?php echo htmlspecialchars($steel_id); ?></title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <style>
        .tab-btn.active {
            border-bottom: 3px solid #2563EB;
            color: #1E40AF;
            font-weight: bold;
            background-color: #EFF6FF;
        }
        /* 針對缺陷紀錄的 Active 樣式 (紅色系) */
        #btn-defect.active {
            border-bottom: 3px solid #DC2626; /* Red-600 */
            color: #991B1B; /* Red-800 */
            background-color: #FEF2F2; /* Red-50 */
        }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
    </style>
</head>
<body class="bg-gray-100 min-h-screen p-4 md:p-8 font-sans">

    <div class="max-w-7xl mx-auto bg-white shadow-lg rounded-lg overflow-hidden">
        
        <div class="bg-gray-800 text-white p-6 flex justify-between items-center flex-wrap gap-4">
            <div>
                <h1 class="text-2xl font-bold">Steel Detail View</h1>
                <div class="flex flex-col gap-2 mt-2">
                    <p class="text-gray-400">Steel ID: <span class="text-yellow-400 font-mono text-xl"><?php echo htmlspecialchars($steel_id); ?></span></p>
                    
                    <?php if (!empty($module_ids)): ?>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-gray-400 text-sm">Linked Modules (<?php echo count($module_ids); ?>):</span>
                            <?php foreach ($module_ids as $mid): ?>
                                <span class="bg-green-700 text-green-100 px-2 py-1 rounded text-xs font-mono"><?php echo htmlspecialchars($mid); ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <a href="javascript:window.close();" class="text-gray-300 hover:text-white border border-gray-600 px-4 py-2 rounded text-sm hover:bg-gray-700">
                關閉 / Close
            </a>
        </div>

        <?php if ($error): ?>
            <div class="p-6">
                <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4" role="alert">
                    <p class="font-bold">Error</p>
                    <p><?php echo $error; ?></p>
                </div>
            </div>
        <?php else: ?>

            <?php if (!empty($debug_msgs)): ?>
            <div class="bg-orange-50 border-b border-orange-200 text-orange-800 p-2 text-xs">
                <strong>Debug Info:</strong>
                <ul class="list-disc pl-5 inline-block ml-2">
                    <?php foreach ($debug_msgs as $msg) echo "<li>" . htmlspecialchars($msg) . "</li>"; ?>
                </ul>
            </div>
            <?php endif; ?>

            <div class="flex flex-wrap border-b border-gray-200 bg-white">
                <button onclick="switchTab('usage')" id="btn-usage" class="tab-btn active flex-1 py-4 px-6 text-center text-gray-500 hover:text-blue-600 focus:outline-none transition-colors">
                    用料資訊 <br><span class="text-xs text-gray-400">Materials (<?php echo count($data['usage']); ?>)</span>
                </button>
                <button onclick="switchTab('files')" id="btn-files" class="tab-btn flex-1 py-4 px-6 text-center text-gray-500 hover:text-blue-600 focus:outline-none transition-colors">
                    關聯檔案 <br><span class="text-xs text-gray-400">Files (<?php echo count($data['files']); ?>)</span>
                </button>
                <button onclick="switchTab('el')" id="btn-el" class="tab-btn flex-1 py-4 px-6 text-center text-gray-500 hover:text-blue-600 focus:outline-none transition-colors">
                    EL 檢測 <br><span class="text-xs text-gray-400">EL Report (<?php echo count($data['el']); ?>)</span>
                </button>
                <button onclick="switchTab('inspection')" id="btn-inspection" class="tab-btn flex-1 py-4 px-6 text-center text-gray-500 hover:text-blue-600 focus:outline-none transition-colors">
                    檢驗報告 <br><span class="text-xs text-gray-400">Inspection (<?php echo count($data['inspection']); ?>)</span>
                </button>
                <button onclick="switchTab('packing')" id="btn-packing" class="tab-btn flex-1 py-4 px-6 text-center text-gray-500 hover:text-blue-600 focus:outline-none transition-colors">
                    打包出貨 <br><span class="text-xs text-gray-400">Packing (<?php echo count($data['packing']); ?>)</span>
                </button>
                <button onclick="switchTab('defect')" id="btn-defect" class="tab-btn flex-1 py-4 px-6 text-center text-gray-500 hover:text-red-600 focus:outline-none transition-colors">
                    缺陷紀錄 <br><span class="text-xs text-gray-400">Defects (<?php echo count($data['defect']); ?>)</span>
                </button>
                <button onclick="switchTab('move')" id="btn-move" class="tab-btn flex-1 py-4 px-6 text-center text-gray-500 hover:text-blue-600 focus:outline-none transition-colors">
                    移動紀錄 <br><span class="text-xs text-gray-400">Move Log (<?php echo count($data['move']); ?>)</span>
                </button>
            </div>

            <div class="p-6 bg-gray-50 min-h-[500px]">

                <div id="tab-usage" class="tab-content active">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 border-l-4 border-blue-500 pl-3">Steel Material Usage</h2>
                    <?php if (empty($data['usage'])): ?>
                        <p class="text-gray-500 italic">無用料紀錄 / No material usage found.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto bg-white rounded shadow">
                            <table class="min-w-full table-auto">
                                <thead class="bg-gray-100 text-gray-600 uppercase text-xs leading-normal">
                                    <tr>
                                        <th class="py-3 px-6 text-left">Material Barcode</th>
                                        <th class="py-3 px-6 text-left">Name</th>
                                        <th class="py-3 px-6 text-left">Type</th>
                                        <th class="py-3 px-6 text-center">Timestamp</th>
                                    </tr>
                                </thead>
                                <tbody class="text-gray-600 text-sm">
                                    <?php foreach ($data['usage'] as $row): ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="py-3 px-6 text-left font-mono font-bold text-blue-600"><?php echo htmlspecialchars($row['material_barcode']); ?></td>
                                        <td class="py-3 px-6 text-left"><?php echo htmlspecialchars($row['material_name'] ?? '-'); ?></td>
                                        <td class="py-3 px-6 text-left"><?php echo htmlspecialchars($row['material_type'] ?? '-'); ?></td>
                                        <td class="py-3 px-6 text-center"><?php echo htmlspecialchars($row['created_at'] ?? $row['bind_time'] ?? '-'); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="tab-files" class="tab-content">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 border-l-4 border-green-500 pl-3">File Downloads</h2>
                    
                    <div class="bg-green-50 border border-green-200 rounded-lg p-4 mb-4">
                        <div class="flex flex-col sm:flex-row gap-4 sm:items-center">
                            <div class="flex items-center gap-2">
                                <span class="bg-yellow-100 text-yellow-800 text-xs font-bold px-2 py-1 rounded uppercase">Current Steel ID</span>
                                <span class="font-mono font-bold text-gray-700"><?php echo htmlspecialchars($steel_id); ?></span>
                            </div>
                        </div>
                        <?php if (!empty($module_ids)): ?>
                        <div class="mt-2 pt-2 border-t border-green-200">
                             <span class="bg-green-100 text-green-800 text-xs font-bold px-2 py-1 rounded uppercase mr-2">Found Modules</span>
                             <div class="inline-flex flex-wrap gap-2 mt-1">
                                <?php foreach ($module_ids as $mid): ?>
                                    <span class="font-mono text-xs bg-white border border-green-300 text-green-700 px-2 py-0.5 rounded"><?php echo htmlspecialchars($mid); ?></span>
                                <?php endforeach; ?>
                             </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if (empty($data['files'])): ?>
                        <p class="text-gray-500 italic">無相關檔案 / No related files found.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto bg-white rounded shadow">
                            <table class="min-w-full table-auto">
                                <thead class="bg-gray-100 text-gray-600 uppercase text-xs leading-normal">
                                    <tr>
                                        <th class="py-3 px-6 text-left">Match By (來源)</th>
                                        <th class="py-3 px-6 text-left">Filename</th>
                                        <th class="py-3 px-6 text-left">Date</th>
                                        <th class="py-3 px-6 text-left">Folder</th>
                                        <th class="py-3 px-6 text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="text-gray-600 text-sm">
                                    <?php foreach ($data['files'] as $row): ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="py-3 px-6 text-left whitespace-nowrap">
                                            <?php 
                                            // 根據 match_source 顯示不同樣式
                                            $source_str = $row['match_source'] ?? '';
                                            if (strpos($source_str, 'Module') !== false) {
                                                echo '<span class="bg-green-100 text-green-800 py-1 px-2 rounded-full text-xs font-bold border border-green-200 truncate block max-w-[150px]" title="'.htmlspecialchars($source_str).'">'.htmlspecialchars($source_str).'</span>';
                                            } else {
                                                echo '<span class="bg-yellow-100 text-yellow-800 py-1 px-2 rounded-full text-xs font-bold border border-yellow-200">Steel ID</span>';
                                            }
                                            ?>
                                        </td>
                                        <td class="py-3 px-6 text-left font-medium break-all"><?php echo htmlspecialchars($row['filename']); ?></td>
                                        <td class="py-3 px-6 text-left whitespace-nowrap"><?php echo htmlspecialchars($row['move_date']); ?></td>
                                        <td class="py-3 px-6 text-left text-xs truncate max-w-xs" title="<?php echo htmlspecialchars($row['destination_path']); ?>">
                                            <?php echo htmlspecialchars(dirname($row['destination_path'])); ?>
                                        </td>
                                        <td class="py-3 px-6 text-center">
                                            <?php if (!empty($row["download_url"]) && strpos($row["download_url"], 'ssid=') !== false): ?>
                                                <a href="<?php echo $row["download_url"]; ?>" target="_blank" class="bg-green-500 hover:bg-green-600 text-white py-1 px-3 rounded text-xs font-bold transition-colors">Download</a>
                                            <?php else: ?>
                                                <span class="text-gray-400 text-xs">Unavail.</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="tab-el" class="tab-content">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 border-l-4 border-yellow-500 pl-3">EL Report Data</h2>
                    <?php if (empty($data['el'])): ?>
                        <p class="text-gray-500 italic">無 EL 紀錄 / No EL data found.</p>
                    <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <?php foreach ($data['el'] as $index => $row): ?>
                                <?php 
                                    // 判斷 EL_Type 並產生對應的標籤 HTML
                                    $el_type = isset($row['EL_Type']) ? trim($row['EL_Type']) : '';
                                    $badge_html = '';

                                    if ($el_type === 'EL01') {
                                        $badge_html = '<span class="ml-auto bg-blue-100 text-blue-800 text-xs font-bold px-2 py-1 rounded border border-blue-200">EL01</span>';
                                    } elseif ($el_type === 'EL02') {
                                        $badge_html = '<span class="ml-auto bg-purple-100 text-purple-800 text-xs font-bold px-2 py-1 rounded border border-purple-200">EL02</span>';
                                    } elseif (!empty($el_type)) {
                                        $badge_html = '<span class="ml-auto bg-gray-100 text-gray-800 text-xs font-bold px-2 py-1 rounded border border-gray-200">' . htmlspecialchars($el_type) . '</span>';
                                    }
                                ?>
                            <div class="bg-white p-4 rounded shadow border border-gray-200 hover:shadow-md transition-shadow">
                                <h3 class="font-bold text-gray-700 mb-2 border-b pb-1 flex items-center">
                                    Record #<?php echo $index + 1; ?>
                                    <?php echo $badge_html; ?>
                                </h3>
                                <div class="grid grid-cols-2 gap-2 text-sm">
                                    <?php foreach ($row as $key => $val): 
                                        if ($key == 'metal_sheet_id' || $key == 'steel_id_no' || $key == 'EL_Type') continue; 
                                    ?>
                                        <div class="text-gray-500 capitalize"><?php echo str_replace('_', ' ', $key); ?>:</div>
                                        <div class="text-gray-800 font-medium truncate" title="<?php echo htmlspecialchars($val); ?>">
                                            <?php echo htmlspecialchars($val); ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="tab-inspection" class="tab-content">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 border-l-4 border-purple-500 pl-3">Inspection Report</h2>
                    <?php if (empty($data['inspection'])): ?>
                        <p class="text-gray-500 italic">無檢驗紀錄 / No inspection data found.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto bg-white rounded shadow">
                            <table class="min-w-full table-auto">
                                <thead class="bg-gray-100 text-gray-600 uppercase text-xs leading-normal">
                                    <tr>
                                        <?php if(!empty($data['inspection'])): 
                                            $columns = array_keys($data['inspection'][0]);
                                            foreach($columns as $col): ?>
                                                <th class="py-3 px-6 text-left"><?php echo htmlspecialchars($col); ?></th>
                                            <?php endforeach; 
                                        endif; ?>
                                    </tr>
                                </thead>
                                <tbody class="text-gray-600 text-sm">
                                    <?php foreach ($data['inspection'] as $row): ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <?php foreach($row as $val): ?>
                                            <td class="py-3 px-6 text-left font-medium"><?php echo htmlspecialchars($val); ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="tab-packing" class="tab-content">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 border-l-4 border-purple-600 pl-3">Packing & Logistics</h2>
                    <?php if (empty($data['packing'])): ?>
                        <p class="text-gray-500 italic">無打包或出貨紀錄 / No packing/shipment record found.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto bg-white rounded shadow">
                            <table class="min-w-full table-auto">
                                <thead class="bg-gray-100 text-gray-600 uppercase text-xs leading-normal">
                                    <tr>
                                        <th class="py-3 px-6 text-left">Packing List</th>
                                        <th class="py-3 px-6 text-center">Scan Seq</th>
                                        <th class="py-3 px-6 text-left">Packed Date</th>
                                        <th class="py-3 px-6 text-left">Shipment Status</th>
                                        <th class="py-3 px-6 text-left">Vehicle / Date</th>
                                    </tr>
                                </thead>
                                <tbody class="text-gray-600 text-sm">
                                    <?php foreach ($data['packing'] as $row): ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="py-3 px-6 text-left">
                                            <span class="font-mono font-bold text-purple-700"><?php echo htmlspecialchars($row['packing_list_no']); ?></span>
                                            <div class="text-xs text-gray-400 mt-1">Total in Box: <?php echo $row['total_steel_count']; ?></div>
                                        </td>
                                        <td class="py-3 px-6 text-center">
                                            <span class="bg-gray-100 text-gray-800 py-1 px-3 rounded-full font-bold">#<?php echo $row['scan_sequence']; ?></span>
                                        </td>
                                        <td class="py-3 px-6 text-left"><?php echo htmlspecialchars($row['packed_date']); ?></td>
                                        <td class="py-3 px-6 text-left">
                                            <?php if (!empty($row['shipment_no'])): ?>
                                                <div class="font-bold text-green-700 mb-1">🚚 <?php echo htmlspecialchars($row['shipment_no']); ?></div>
                                                <div class="text-xs bg-green-50 text-green-800 px-2 py-0.5 rounded inline-block">
                                                    Stack: <?php echo $row['stack_id']; ?> (Seq: <?php echo $row['stack_seq']; ?>)
                                                </div>
                                            <?php else: ?>
                                                <span class="text-orange-500 font-bold bg-orange-50 px-2 py-1 rounded">⏳ Waiting for Shipment</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 px-6 text-left">
                                            <?php if (!empty($row['vehicle_no'])): ?>
                                                <div class="font-bold text-gray-800"><?php echo htmlspecialchars($row['vehicle_no']); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($row['ship_date']); ?></div>
                                            <?php else: ?>
                                                <span class="text-gray-400">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="tab-defect" class="tab-content">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 border-l-4 border-red-500 pl-3">Defect History & Rejudge</h2>
                    
                    <?php if (empty($data['defect'])): ?>
                        <p class="text-gray-500 italic">無缺陷紀錄 / No defect record found.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto bg-white rounded shadow">
                            <table class="min-w-full table-auto">
                                <thead class="bg-red-50 text-gray-700 uppercase text-xs leading-normal border-b border-red-100">
                                    <tr>
                                        <th class="py-3 px-6 text-left">Code / Time</th>
                                        <th class="py-3 px-6 text-left">Position Info</th>
                                        <th class="py-3 px-6 text-left">Action (初步)</th>
                                        <th class="py-3 px-6 text-left">Final Rejudge (最終)</th>
                                        <th class="py-3 px-6 text-left">Note</th>
                                    </tr>
                                </thead>
                                <tbody class="text-gray-600 text-sm">
                                    <?php foreach ($data['defect'] as $row): ?>
                                    <tr class="border-b border-gray-200 hover:bg-red-50 transition">
                                        
                                        <td class="py-3 px-6 text-left align-top">
                                            <div class="font-bold text-red-600 text-lg"><?php echo htmlspecialchars($row['defect_code']); ?></div>
                                            <div class="text-xs text-gray-400 mt-1"><?php echo htmlspecialchars($row['created_at']); ?></div>
                                        </td>

                                        <td class="py-3 px-6 text-left align-top">
                                            <div class="mb-1">
                                                <span class="bg-gray-100 text-gray-800 text-xs px-2 py-0.5 rounded font-bold">
                                                    <?php echo htmlspecialchars($row['station_type']); ?>
                                                </span>
                                            </div>
                                            <?php if(!empty($row['module_id'])): ?>
                                                <div class="text-xs">Mod: <span class="font-mono text-gray-800"><?php echo htmlspecialchars($row['module_id']); ?></span></div>
                                            <?php endif; ?>
                                            <?php if(!empty($row['bracket_br'])): ?>
                                                <div class="text-xs">Brk: <span class="font-mono text-gray-800"><?php echo htmlspecialchars($row['bracket_br']); ?></span></div>
                                            <?php endif; ?>
                                            
                                            <?php if(!empty($row['discovery_station']) || !empty($row['occurrence_station'])): ?>
                                                <div class="mt-1 text-xs text-gray-500 border-t border-gray-100 pt-1">
                                                    <?php if(!empty($row['discovery_station'])) echo "Found: " . htmlspecialchars($row['discovery_station']) . "<br>"; ?>
                                                    <?php if(!empty($row['occurrence_station'])) echo "Occur: " . htmlspecialchars($row['occurrence_station']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <td class="py-3 px-6 text-left align-top">
                                            <?php if (empty($row['action_type'])): ?>
                                                <span class="bg-yellow-100 text-yellow-800 px-2 py-1 rounded text-xs font-bold animate-pulse">Pending (待定)</span>
                                            <?php else: ?>
                                                <?php 
                                                    // 簡單的顏色邏輯
                                                    $action_class = 'bg-gray-100 text-gray-800';
                                                    if ($row['action_type'] == 'Scrap') $action_class = 'bg-red-100 text-red-800';
                                                    if ($row['action_type'] == 'Repair') $action_class = 'bg-blue-100 text-blue-800';
                                                ?>
                                                <span class="<?php echo $action_class; ?> px-2 py-1 rounded text-xs font-bold">
                                                    <?php echo htmlspecialchars($row['action_type']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="py-3 px-6 text-left align-top">
                                            <?php if (empty($row['final_rejudge'])): ?>
                                                <span class="text-gray-400 text-xs">-</span>
                                            <?php else: ?>
                                                <?php 
                                                    $final_class = 'bg-gray-100 text-gray-800';
                                                    if ($row['final_rejudge'] == 'Scrap') $final_class = 'bg-red-600 text-white'; // 最終報廢用深色強調
                                                    if ($row['final_rejudge'] == 'Un-hold') $final_class = 'bg-green-100 text-green-800';
                                                ?>
                                                <span class="<?php echo $final_class; ?> px-2 py-1 rounded text-xs font-bold shadow-sm">
                                                    <?php echo htmlspecialchars($row['final_rejudge']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="py-3 px-6 text-left align-top text-xs text-gray-500 max-w-xs break-words">
                                            <?php echo nl2br(htmlspecialchars($row['note'])); ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="tab-move" class="tab-content">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 border-l-4 border-indigo-500 pl-3">Move / Transfer Report</h2>
                    <?php if (empty($data['move'])): ?>
                        <p class="text-gray-500 italic">無移動紀錄 / No move report found.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto bg-white rounded shadow">
                            <table class="min-w-full table-auto">
                                <thead class="bg-gray-100 text-gray-600 uppercase text-xs leading-normal">
                                    <tr>
                                        <?php if(!empty($data['move'])): 
                                            $columns = array_keys($data['move'][0]);
                                            foreach($columns as $col): ?>
                                                <th class="py-3 px-6 text-left"><?php echo htmlspecialchars($col); ?></th>
                                            <?php endforeach; 
                                        endif; ?>
                                    </tr>
                                </thead>
                                <tbody class="text-gray-600 text-sm">
                                    <?php foreach ($data['move'] as $row): ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <?php foreach($row as $val): ?>
                                            <td class="py-3 px-6 text-left font-medium"><?php echo htmlspecialchars($val); ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

            </div>

        <?php endif; ?>

    </div>

    <script>
        function switchTab(tabId) {
            const contents = document.querySelectorAll('.tab-content');
            contents.forEach(el => el.classList.remove('active'));
            const buttons = document.querySelectorAll('.tab-btn');
            buttons.forEach(el => el.classList.remove('active'));
            document.getElementById('tab-' + tabId).classList.add('active');
            document.getElementById('btn-' + tabId).classList.add('active');
        }
    </script>
</body>
</html>