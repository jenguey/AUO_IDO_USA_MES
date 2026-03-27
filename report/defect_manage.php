<?php
// ==========================================
// PHP 8.2 & MariaDB 5.5 - Insert & Update Logic
// ==========================================

require_once '../batchapp/db.php';

$message = '';
$msg_type = '';

// 初始化表單變數 (確保所有欄位都有預設值)
$form_data = [
    'id' => '',
    'steel_id' => '',
    'station_type' => 'Production',
    'module_id' => '',
    'bracket_br' => '',
    'defect_code' => '',
    'discovery_station' => '',
    'occurrence_station' => '',
    'action_type' => '',
    'final_rejudge' => '',
    'note' => ''
];
$is_edit_mode = false;

// ------------------------------------------
// 1. 處理 GET 請求 (載入要修改的資料)
// ------------------------------------------
if (isset($_GET['edit_id'])) {
    $edit_id = intval($_GET['edit_id']);
    $stmt = $conn->prepare("SELECT * FROM defect_logs WHERE id = ?");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $form_data = $row;
        $is_edit_mode = true;
    }
    $stmt->close();
}

// ------------------------------------------
// 2. 處理 POST 請求 (新增或更新)
// ------------------------------------------
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_defect'])) {
    
    // 接收資料
    $id = $_POST['id'] ?? ''; 
    $steel_id = trim($_POST['steel_id'] ?? '');
    $station_type = $_POST['station_type'] ?? '';
    $module_id = trim($_POST['module_id'] ?? '');
    $bracket_br = trim($_POST['bracket_br'] ?? '');
    $defect_code = trim($_POST['defect_code'] ?? '');
    $discovery_station = trim($_POST['discovery_station'] ?? '');
    $occurrence_station = trim($_POST['occurrence_station'] ?? '');
    
    $action_type = $_POST['action_type'] ?? '';
    $final_rejudge = $_POST['final_rejudge'] ?? '';
    $note = trim($_POST['note'] ?? '');

    if (empty($steel_id) || empty($defect_code)) {
        $message = "Error: Steel ID and Defect Code are required. (鋼捲編號與缺陷代碼為必填)";
        $msg_type = 'error';
    } else {
        try {
            if (!empty($id)) {
                // === UPDATE 模式 ===
                $sql = "UPDATE defect_logs SET 
                        steel_id=?, station_type=?, module_id=?, bracket_br=?, defect_code=?, 
                        discovery_station=?, occurrence_station=?, action_type=?, final_rejudge=?, note=? 
                        WHERE id=?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ssssssssssi", 
                    $steel_id, $station_type, $module_id, $bracket_br, $defect_code, 
                    $discovery_station, $occurrence_station, $action_type, $final_rejudge, $note, $id
                );
                $action_msg = "updated (已更新)";
            } else {
                // === INSERT 模式 ===
                $sql = "INSERT INTO defect_logs 
                        (steel_id, station_type, module_id, bracket_br, defect_code, discovery_station, occurrence_station, action_type, final_rejudge, note) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ssssssssss", 
                    $steel_id, $station_type, $module_id, $bracket_br, $defect_code, 
                    $discovery_station, $occurrence_station, $action_type, $final_rejudge, $note
                );
                $action_msg = "added (已新增)";
            }

            if ($stmt->execute()) {
                $message = "Record $action_msg successfully!";
                $msg_type = 'success';
                
                if (!empty($id)) {
                    echo "<script>window.location.href = '" . $_SERVER['PHP_SELF'] . "';</script>";
                    exit;
                }
            } else {
                throw new Exception($stmt->error);
            }
            $stmt->close();

        } catch (Exception $e) {
            $message = "System Error: " . $e->getMessage();
            $msg_type = 'error';
        }
    }
}

// ------------------------------------------
// 3. 資料查詢 (搜尋過濾與統計)
// ------------------------------------------

// 判斷是否「有執行搜尋」 (用來控制圖表是否顯示)
$is_search_executed = isset($_GET['filter_status']) || isset($_GET['filter_station']) || !empty($_GET['start_date']) || !empty($_GET['end_date']);

// 接收搜尋參數 (GET)
$search_start = $_GET['start_date'] ?? '';
$search_end = $_GET['end_date'] ?? '';
$search_status = $_GET['filter_status'] ?? 'Pending'; 
$search_station = $_GET['filter_station'] ?? 'All'; 

// 動態組裝 SQL 條件
$where_clauses = [];
$params = [];

if (!empty($search_start)) {
    $where_clauses[] = "DATE(created_at) >= ?";
    $params[] = $search_start;
}
if (!empty($search_end)) {
    $where_clauses[] = "DATE(created_at) <= ?";
    $params[] = $search_end;
}

if ($search_status === 'Un-hold') {
    $where_clauses[] = "final_rejudge = 'Un-hold'";
} elseif ($search_status === 'Scrap') {
    $where_clauses[] = "final_rejudge = 'Scrap'";
} elseif ($search_status === 'Pending') {
    $where_clauses[] = "((action_type IS NULL OR action_type = '') OR (final_rejudge IS NULL OR final_rejudge = ''))";
}

if ($search_station !== 'All' && !empty($search_station)) {
    $where_clauses[] = "station_type = ?";
    $params[] = $search_station;
}

$where_sql = count($where_clauses) > 0 ? "WHERE " . implode(" AND ", $where_clauses) : "";
$sql = "SELECT * FROM defect_logs $where_sql ORDER BY created_at DESC LIMIT 500"; 

$display_logs = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $stmt->execute($params);
    } else {
        $stmt->execute();
    }
    $res = $stmt->get_result();
    if ($res) {
        $display_logs = $res->fetch_all(MYSQLI_ASSOC);
    }
    $stmt->close();
}

// --------- 圖表資料統計邏輯 (僅在有資料且有搜尋時才需要運算) ---------
$station_labels = '[]'; $station_values = '[]';
$status_labels = '[]'; $status_values = '[]';
$trend_labels_json = '[]'; $trend_ds_json = '{}';

if ($is_search_executed && !empty($display_logs)) {
    $station_data = [];
    $status_data = [];
    $trend_data = [];

    foreach ($display_logs as $log) {
        // 1. 站點與狀態處理 
        $station = !empty($log['station_type']) ? $log['station_type'] : 'Unknown';
        if (empty($log['action_type']) || empty($log['final_rejudge'])) {
            $status_label = 'Pending (待判定)';
            $raw_status = 'Pending';
        } elseif ($log['final_rejudge'] === 'Un-hold') {
            $status_label = 'Un-hold (解HOLD)';
            $raw_status = 'Un-hold';
        } elseif ($log['final_rejudge'] === 'Scrap') {
            $status_label = 'Scrap (報廢)';
            $raw_status = 'Scrap';
        } else {
            $status_label = $log['final_rejudge'];
            $raw_status = 'Other';
        }

        // 圓餅圖統計
        if (!isset($station_data[$station])) $station_data[$station] = 0;
        $station_data[$station]++;
        
        if (!isset($status_data[$status_label])) $status_data[$status_label] = 0;
        $status_data[$status_label]++;

        // 2. 趨勢圖統計 (按日期 -> 站點 -> 狀態)
        $date = substr($log['created_at'], 0, 10);
        if (in_array($station, ['CLH', 'ASM', 'OQC']) && in_array($raw_status, ['Pending', 'Un-hold', 'Scrap'])) {
            if (!isset($trend_data[$date])) {
                $trend_data[$date] = [
                    'CLH' => ['Pending'=>0, 'Un-hold'=>0, 'Scrap'=>0],
                    'ASM' => ['Pending'=>0, 'Un-hold'=>0, 'Scrap'=>0],
                    'OQC' => ['Pending'=>0, 'Un-hold'=>0, 'Scrap'=>0]
                ];
            }
            $trend_data[$date][$station][$raw_status]++;
        }
    }

    ksort($trend_data);
    $trend_dates = array_keys($trend_data);

    $trend_datasets = [
        'CLH_Pending' => [], 'CLH_Unhold' => [], 'CLH_Scrap' => [],
        'ASM_Pending' => [], 'ASM_Unhold' => [], 'ASM_Scrap' => [],
        'OQC_Pending' => [], 'OQC_Unhold' => [], 'OQC_Scrap' => []
    ];

    foreach ($trend_dates as $date) {
        $trend_datasets['CLH_Pending'][] = $trend_data[$date]['CLH']['Pending'];
        $trend_datasets['CLH_Unhold'][]  = $trend_data[$date]['CLH']['Un-hold'];
        $trend_datasets['CLH_Scrap'][]   = $trend_data[$date]['CLH']['Scrap'];
        
        $trend_datasets['ASM_Pending'][] = $trend_data[$date]['ASM']['Pending'];
        $trend_datasets['ASM_Unhold'][]  = $trend_data[$date]['ASM']['Un-hold'];
        $trend_datasets['ASM_Scrap'][]   = $trend_data[$date]['ASM']['Scrap'];
        
        $trend_datasets['OQC_Pending'][] = $trend_data[$date]['OQC']['Pending'];
        $trend_datasets['OQC_Unhold'][]  = $trend_data[$date]['OQC']['Un-hold'];
        $trend_datasets['OQC_Scrap'][]   = $trend_data[$date]['OQC']['Scrap'];
    }

    // 轉 JSON
    $station_labels = json_encode(array_keys($station_data));
    $station_values = json_encode(array_values($station_data));
    $status_labels = json_encode(array_keys($status_data));
    $status_values = json_encode(array_values($status_data));
    $trend_labels_json = json_encode($trend_dates);
    $trend_ds_json = json_encode($trend_datasets);
}
// ------------------------------------------

// B. 最近已完成
$completed_logs = [];
$res = $conn->query("SELECT * FROM defect_logs WHERE action_type != '' AND final_rejudge != '' ORDER BY created_at DESC LIMIT 5");
if ($res) $completed_logs = $res->fetch_all(MYSQLI_ASSOC);

// C. 統計缺陷排行
$stats_defect = [];
$res = $conn->query("SELECT defect_code, COUNT(*) as cnt FROM defect_logs GROUP BY defect_code ORDER BY cnt DESC LIMIT 5");
if ($res) $stats_defect = $res->fetch_all(MYSQLI_ASSOC);

?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defect Management System</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0"></script>
</head>
<body class="bg-gray-100 text-gray-800">

    <div class="container mx-auto px-4 py-6 max-w-7xl">
        
        <header class="mb-6 flex justify-between items-center border-b pb-4 border-gray-300">
            <div>
                <h1 class="text-2xl font-bold text-blue-700">Defect Tracking & Rejudge</h1>
                <p class="text-gray-500 text-sm">缺陷追蹤與最終判定系統</p>
            </div>
            <div>
                <a href="<?php echo $_SERVER['PHP_SELF']; ?>" class="bg-gray-500 text-white px-3 py-1 rounded text-sm hover:bg-gray-600 shadow">Reset UI / 重置介面</a>
            </div>
        </header>

        <?php if (!empty($message)): ?>
            <div class="mb-6 p-4 rounded-lg <?php echo $msg_type == 'success' ? 'bg-green-100 text-green-700 border border-green-400' : 'bg-red-100 text-red-700 border border-red-400'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            
            <div class="lg:col-span-4">
                <div class="bg-white p-5 rounded-lg shadow-md sticky top-4">
                    <h2 class="text-lg font-semibold mb-4 border-l-4 <?php echo $is_edit_mode ? 'border-yellow-500 text-yellow-700' : 'border-blue-500 text-blue-700'; ?> pl-3">
                        <?php echo $is_edit_mode ? 'Edit Defect / 修改判定' : 'New Defect / 新增缺陷'; ?>
                    </h2>
                    
                    <form method="POST" action="<?php echo $_SERVER['PHP_SELF']; ?>" class="space-y-3">
                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($form_data['id']); ?>">

                        <div>
                            <label class="text-xs font-bold text-gray-600">Steel ID / 鋼捲編號 *</label>
                            <input type="text" name="steel_id" value="<?php echo htmlspecialchars($form_data['steel_id']); ?>" required class="w-full border-gray-300 rounded border p-2 text-sm focus:ring-2 focus:ring-blue-300">
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="text-xs font-bold text-gray-600">Station / 站點</label>
                                <select name="station_type" class="w-full border-gray-300 rounded border p-2 text-sm">
                                    <option value="CLH" <?php echo $form_data['station_type'] == 'CLH' ? 'selected' : ''; ?>>CLH</option>
                                    <option value="ASM" <?php echo $form_data['station_type'] == 'ASM' ? 'selected' : ''; ?>>ASM</option>
                                    <option value="OQC" <?php echo $form_data['station_type'] == 'OQC' ? 'selected' : ''; ?>>OQC</option>
                                </select>
                            </div>
                            <div>
                                <label class="text-xs font-bold text-gray-600">Module ID</label>
                                <input type="text" name="module_id" value="<?php echo htmlspecialchars($form_data['module_id']); ?>" class="w-full border-gray-300 rounded border p-2 text-sm">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="text-xs font-bold text-gray-600">Bracket / 支架</label>
                                <input type="text" name="bracket_br" value="<?php echo htmlspecialchars($form_data['bracket_br']); ?>" class="w-full border-gray-300 rounded border p-2 text-sm">
                            </div>
                            <div>
                                <label class="text-xs font-bold text-gray-600">Defect Code *</label>
                                <input type="text" name="defect_code" value="<?php echo htmlspecialchars($form_data['defect_code']); ?>" required class="w-full border-gray-300 rounded border p-2 text-sm">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="text-xs font-bold text-gray-600">Discovery St. / 發現站點</label>
                                <input type="text" name="discovery_station" value="<?php echo htmlspecialchars($form_data['discovery_station']); ?>" class="w-full border-gray-300 rounded border p-2 text-sm">
                            </div>
                            <div>
                                <label class="text-xs font-bold text-gray-600">Occurrence St. / 發生站點</label>
                                <input type="text" name="occurrence_station" value="<?php echo htmlspecialchars($form_data['occurrence_station']); ?>" class="w-full border-gray-300 rounded border p-2 text-sm">
                            </div>
                        </div>

                        <div class="bg-yellow-50 p-3 rounded border border-yellow-200 mt-2">
                            <p class="text-xs text-yellow-800 font-bold mb-2">Decision / 判定處置 (可後補)</p>
                            <div class="space-y-2">
                                <div>
                                    <label class="text-xs text-gray-600">Action / 初步處置</label>
                                    <select name="action_type" class="w-full border-gray-300 rounded border p-2 text-sm bg-white">
                                        <option value="">-- Pending (待定) --</option>
                                        <option value="Repair" <?php echo $form_data['action_type'] == 'Repair' ? 'selected' : ''; ?>>Repair (維修)</option>
                                        <option value="Scrap" <?php echo $form_data['action_type'] == 'Scrap' ? 'selected' : ''; ?>>Scrap (報廢)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="text-xs text-gray-600">Final Rejudge / 最終判定</label>
                                    <select name="final_rejudge" class="w-full border-gray-300 rounded border p-2 text-sm bg-white">
                                        <option value="">-- Pending (待定) --</option>
                                        <option value="Un-hold" <?php echo $form_data['final_rejudge'] == 'Un-hold' ? 'selected' : ''; ?>>Un-hold (解HOLD)</option>
                                        <option value="Scrap" <?php echo $form_data['final_rejudge'] == 'Scrap' ? 'selected' : ''; ?>>Scrap (報廢)</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-gray-600">Note / 備註</label>
                            <textarea name="note" rows="2" class="w-full border-gray-300 rounded border p-2 text-sm"><?php echo htmlspecialchars($form_data['note']); ?></textarea>
                        </div>

                        <button type="submit" name="submit_defect" class="w-full py-2 px-4 rounded font-bold text-white transition <?php echo $is_edit_mode ? 'bg-yellow-600 hover:bg-yellow-700' : 'bg-blue-600 hover:bg-blue-700'; ?>">
                            <?php echo $is_edit_mode ? 'Update Record / 更新紀錄' : 'Submit Record / 提交紀錄'; ?>
                        </button>
                    </form>
                </div>
            </div>

            <div class="lg:col-span-8 space-y-6">
                
                <div class="bg-white rounded-lg shadow-md border-t-4 <?php echo $search_status == 'Pending' ? 'border-red-400' : 'border-blue-400'; ?>">
                    
                    <div class="p-4 border-b bg-gray-50 rounded-t-lg">
                        <form method="GET" action="<?php echo $_SERVER['PHP_SELF']; ?>" class="flex flex-wrap items-end gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-600 mb-1">Start Date / 起始日期</label>
                                <input type="date" name="start_date" value="<?php echo htmlspecialchars($search_start); ?>" class="border-gray-300 rounded border p-2 text-sm bg-white focus:ring-2 focus:ring-blue-300">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-600 mb-1">End Date / 結束日期</label>
                                <input type="date" name="end_date" value="<?php echo htmlspecialchars($search_end); ?>" class="border-gray-300 rounded border p-2 text-sm bg-white focus:ring-2 focus:ring-blue-300">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-600 mb-1">Station / 站點篩選</label>
                                <select name="filter_station" class="border-gray-300 rounded border p-2 text-sm bg-white focus:ring-2 focus:ring-blue-300">
                                    <option value="All" <?php echo $search_station == 'All' ? 'selected' : ''; ?>>All (全部)</option>
                                    <option value="CLH" <?php echo $search_station == 'CLH' ? 'selected' : ''; ?>>CLH</option>
                                    <option value="ASM" <?php echo $search_station == 'ASM' ? 'selected' : ''; ?>>ASM</option>
                                    <option value="OQC" <?php echo $search_station == 'OQC' ? 'selected' : ''; ?>>OQC</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-600 mb-1">Status / 狀態篩選</label>
                                <select name="filter_status" class="border-gray-300 rounded border p-2 text-sm bg-white focus:ring-2 focus:ring-blue-300">
                                    <option value="Pending" <?php echo $search_status == 'Pending' ? 'selected' : ''; ?>>Pending (待判定)</option>
                                    <option value="All" <?php echo $search_status == 'All' ? 'selected' : ''; ?>>All (全部)</option>
                                    <option value="Un-hold" <?php echo $search_status == 'Un-hold' ? 'selected' : ''; ?>>Un-hold (解HOLD)</option>
                                    <option value="Scrap" <?php echo $search_status == 'Scrap' ? 'selected' : ''; ?>>Scrap (報廢)</option>
                                </select>
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded text-sm hover:bg-blue-700 font-bold transition shadow">
                                    Search / 搜尋
                                </button>
                                <a href="<?php echo $_SERVER['PHP_SELF']; ?>" class="bg-gray-300 text-gray-700 px-4 py-2 rounded text-sm hover:bg-gray-400 font-bold transition shadow flex items-center">
                                    Clear
                                </a>
                            </div>
                        </form>
                    </div>

                    <div class="p-4 border-b flex justify-between items-center">
                        <h3 class="font-bold text-gray-700 flex items-center">
                            <span class="text-xl mr-2"><?php echo $search_status == 'Pending' ? '⚠️' : '📋'; ?></span> 
                            <?php echo $search_status == 'Pending' ? 'Pending Decisions / 待判定案件' : 'Search Results / 搜尋結果'; ?>
                            <span class="ml-2 <?php echo $search_status == 'Pending' ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800'; ?> text-xs px-2 py-1 rounded-full"><?php echo count($display_logs); ?></span>
                        </h3>
                    </div>

                    <?php if (!empty($display_logs) && $is_search_executed): ?>
                    
                    <div class="p-4 border-b bg-white">
                        <div class="relative w-full" style="height: 350px;">
                            <canvas id="trendChart"></canvas>
                        </div>
                    </div>

                    <div class="p-4 border-b bg-white grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="relative h-56 w-full">
                            <canvas id="stationChart"></canvas>
                        </div>
                        <div class="relative h-56 w-full border-t md:border-t-0 md:border-l pt-4 md:pt-0 pl-0 md:pl-4 border-gray-200">
                            <canvas id="statusChart"></canvas>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-100 text-gray-600 uppercase text-xs">
    <tr>
        <th class="px-4 py-3 min-w-[140px]">Function</th>
        <th class="px-4 py-3">Steel ID</th>
        <th class="px-4 py-3">Station</th> <th class="px-4 py-3">Defect</th>
        <th class="px-4 py-3">Action Status</th>
        <th class="px-4 py-3">Time</th>
    </tr>
</thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php if (empty($display_logs)): ?>
                                        <tr><td colspan="6" class="px-4 py-4 text-center text-gray-400">No records found. (查無資料)</td></tr> 
                                    <?php else: ?>
                                    <?php foreach ($display_logs as $log): ?>
                                        <tr class="hover:bg-blue-50 transition">
                                            <td class="px-4 py-3 flex space-x-2">
                                                <a href="?edit_id=<?php echo $log['id']; ?>" class="bg-blue-500 text-white px-3 py-1 rounded text-xs hover:bg-blue-600 shadow">
                                                    Edit / 判定
                                                </a>
                                                <button type="button" 
                                                        onclick="printDefectLabel('<?php echo htmlspecialchars($log['steel_id']); ?>', '<?php echo htmlspecialchars($log['defect_code']); ?>', '<?php echo htmlspecialchars($log['station_type']); ?>', '<?php echo substr($log['created_at'], 0, 16); ?>', this)" 
                                                        class="bg-gray-600 text-white px-3 py-1 rounded text-xs hover:bg-gray-700 shadow flex items-center">
                                                    Print / 列印
                                                </button>
                                            </td>
                                            <td class="px-4 py-3 font-medium"><?php echo htmlspecialchars($log['steel_id']); ?></td>
<td class="px-4 py-3 text-gray-600 text-xs"><?php echo htmlspecialchars($log['station_type']); ?></td> <td class="px-4 py-3"><?php echo htmlspecialchars($log['defect_code']); ?></td>
                                            <td class="px-4 py-3">
                                                <?php if(empty($log['action_type'])): ?>
                                                    <span class="text-red-500 font-bold text-xs">Wait Action</span>
                                                <?php else: ?>
                                                    <span class="text-green-600 text-xs"><?php echo $log['action_type']; ?></span>
                                                <?php endif; ?>
                                                
                                                <?php if(empty($log['final_rejudge'])): ?>
                                                    <span class="text-orange-500 font-bold text-xs ml-1">Wait Rejudge</span>
                                                <?php else: ?>
                                                    <span class="text-blue-600 font-bold text-xs ml-1">/ <?php echo $log['final_rejudge']; ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-3 text-gray-500 text-xs"><?php echo substr($log['created_at'], 5, 11); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="bg-white p-4 rounded-lg shadow-md">
                        <h3 class="font-bold text-gray-700 mb-2 border-b pb-2">Top Defects / 缺陷排行</h3>
                        <ul class="text-sm space-y-1">
                            <?php foreach ($stats_defect as $row): ?>
                                <li class="flex justify-between">
                                    <span><?php echo htmlspecialchars($row['defect_code']); ?></span>
                                    <span class="font-bold bg-gray-200 px-2 rounded"><?php echo $row['cnt']; ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    
                    <div class="bg-white p-4 rounded-lg shadow-md">
                        <h3 class="font-bold text-green-700 mb-2 border-b pb-2">Recently Completed / 最近已結案</h3>
                        <ul class="text-sm space-y-2">
                            <?php foreach ($completed_logs as $log): ?>
                                <li class="flex justify-between items-center text-gray-600 border-b border-gray-100 last:border-0 pb-1">
                                    <span><?php echo htmlspecialchars($log['steel_id']); ?></span>
                                    <span class="text-xs bg-green-100 text-green-800 px-2 py-0.5 rounded">
                                        <?php echo $log['action_type'] . ' / ' . $log['final_rejudge']; ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script>
        /**
         * 針對 65x40mm 平均分布且放大 1.5 倍的 ZPL 指令 (含發生時間)
         */
        async function printDefectLabel(steelId, defectCode, station, occurTime, btnElement) {
            const originalText = btnElement.innerHTML; 
            btnElement.innerHTML = 'Printing...';
            btnElement.disabled = true;
            btnElement.classList.add('opacity-50', 'cursor-not-allowed');

            try {
                const zplContent = `
^XA
^PW760             
^LL480             
^LH10,10           

^FO10,10^GB740,470,5^FS    
^FO40,30^A0N,80,80^FDDEFECT HOLD^FS 
^BY3,2,100^FO40,120^BCN,100,N,N,N^FD${steelId}^FS 
^FO40,240^A0N,50,50^FDSteel_ID: ${steelId}^FS 
^FO40,300^A0N,50,50^FDDefect: ${defectCode}^FS 
^FO40,360^A0N,50,50^FDStation: ${station}^FS 
^FO40,420^A0N,45,45^FDTime: ${occurTime}^FS 

^XZ`;

                const printSuccess = await sendToPrinterAPI(zplContent);

                if (printSuccess) {
                    alert(`列印成功 (Success)\n鋼捲編號: ${steelId}\n時間: ${occurTime}`);
                } else {
                    alert(`列印失敗 (Failed)\n無法連線至印表機，請檢查網路狀態。`);
                }
            } catch (error) {
                console.error('Print Error:', error);
                alert(`系統錯誤 (Error): ${error.message}`);
            } finally {
                btnElement.innerHTML = originalText;
                btnElement.disabled = false;
                btnElement.classList.remove('opacity-50', 'cursor-not-allowed');
            }
        }

        async function sendToPrinterAPI(zplContent) {
            try {
                const response = await fetch("send_zpl_to_printer.php", {
                    method: "POST",
                    body: zplContent,
                    headers: { "Content-Type": "text/plain" }
                });
                const res = await response.json();
                return res.success;
            } catch (e) {
                console.error("Fetch error:", e);
                return false;
            }
        }

        // ==========================================
        // 繪製所有的 Chart.js 圖表
        // ==========================================
        document.addEventListener('DOMContentLoaded', function() {
            
            Chart.register(ChartDataLabels);

            const doughnutDataLabelConfig = {
                color: '#ffffff',
                font: { weight: 'bold', size: 14 },
                textStrokeColor: 'rgba(0, 0, 0, 0.4)',
                textStrokeWidth: 3,
                formatter: function(value) { return value > 0 ? value : ''; }
            };

            const ds = <?php echo $trend_ds_json ?? '{}'; ?>;

            // 1. 繪製每日分組堆疊長條圖 (Grouped Stacked Bar Chart)
            const canvasTrend = document.getElementById('trendChart');
            if (canvasTrend) {
                new Chart(canvasTrend.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: <?php echo $trend_labels_json ?? '[]'; ?>,
                        datasets: [
                            // === CLH 站點 (Stack ID: CLH) ===
                            { label: 'CLH (Pending)', data: ds.CLH_Pending, backgroundColor: '#1E3A8A', stack: 'CLH' },
                            { label: 'CLH (Un-hold)', data: ds.CLH_Unhold,  backgroundColor: '#3B82F6', stack: 'CLH' },
                            { label: 'CLH (Scrap)',   data: ds.CLH_Scrap,   backgroundColor: '#93C5FD', stack: 'CLH', borderRadius: { topLeft: 4, topRight: 4 } },
                            
                            // === ASM 站點 (Stack ID: ASM) ===
                            { label: 'ASM (Pending)', data: ds.ASM_Pending, backgroundColor: '#064E3B', stack: 'ASM' },
                            { label: 'ASM (Un-hold)', data: ds.ASM_Unhold,  backgroundColor: '#10B981', stack: 'ASM' },
                            { label: 'ASM (Scrap)',   data: ds.ASM_Scrap,   backgroundColor: '#6EE7B7', stack: 'ASM', borderRadius: { topLeft: 4, topRight: 4 } },
                            
                            // === OQC 站點 (Stack ID: OQC) ===
                            { label: 'OQC (Pending)', data: ds.OQC_Pending, backgroundColor: '#78350F', stack: 'OQC' },
                            { label: 'OQC (Un-hold)', data: ds.OQC_Unhold,  backgroundColor: '#F59E0B', stack: 'OQC' },
                            { label: 'OQC (Scrap)',   data: ds.OQC_Scrap,   backgroundColor: '#FCD34D', stack: 'OQC', borderRadius: { topLeft: 4, topRight: 4 } }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { 
                                position: 'right',
                                labels: { boxWidth: 12, font: { size: 11 } }
                            },
                            title: { display: true, text: 'Daily Defect Trend by Station & Status / 每日站點與狀態趨勢' },
                            datalabels: {
                                color: '#ffffff', // 白色數字標籤
                                font: { weight: 'bold', size: 10 },
                                textStrokeColor: 'rgba(0,0,0,0.5)', // 加點黑邊防反白
                                textStrokeWidth: 2,
                                formatter: function(value) {
                                    return value > 0 ? value : ''; // 0的數量隱藏不顯示
                                }
                            }
                        },
                        scales: {
                            x: { stacked: true },
                            y: { 
                                stacked: true, 
                                beginAtZero: true, 
                                ticks: { stepSize: 1 } 
                            }
                        }
                    }
                });
            }

            // 2. 繪製站點分佈圖表 (Station Doughnut)
            const canvasStation = document.getElementById('stationChart');
            if (canvasStation) {
                new Chart(canvasStation.getContext('2d'), {
                    type: 'doughnut',
                    data: {
                        labels: <?php echo $station_labels ?? '[]'; ?>,
                        datasets: [{
                            label: 'Quantity (數量)',
                            data: <?php echo $station_values ?? '[]'; ?>,
                            backgroundColor: ['#3B82F6', '#10B981', '#F59E0B', '#8B5CF6', '#EC4899'],
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'right' },
                            title: { display: true, text: 'Distribution by Station / 站點總數量分佈' },
                            datalabels: doughnutDataLabelConfig 
                        }
                    }
                });
            }

            // 3. 繪製狀態分佈圖表 (Status Doughnut)
            const canvasStatus = document.getElementById('statusChart');
            if (canvasStatus) {
                new Chart(canvasStatus.getContext('2d'), {
                    type: 'doughnut',
                    data: {
                        labels: <?php echo $status_labels ?? '[]'; ?>,
                        datasets: [{
                            label: 'Quantity (數量)',
                            data: <?php echo $status_values ?? '[]'; ?>,
                            backgroundColor: ['#F87171', '#34D399', '#9CA3AF', '#FCD34D'],
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'right' },
                            title: { display: true, text: 'Distribution by Status / 狀態總數量分佈' },
                            datalabels: doughnutDataLabelConfig 
                        }
                    }
                });
            }
        });
    </script>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>