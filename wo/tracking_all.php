<?php
// 文件路徑: USA/wo/tracking_all.php
// 功能: 綜合查詢頁面，包含 "Module Summary (ETL)" 與 "File Move Log" 兩個分頁
// 參考來源: etl_summary.php (查詢 module_summary_etl) 與 file_query.php (查詢 file_move_log)

include '../batchapp/db.php';

// 設定分頁與搜尋參數
$active_tab = $_GET['tab'] ?? 'summary'; // 預設顯示 summary 分頁
$search_query = trim($_GET['q'] ?? '');
$limit = 50; // 限制顯示筆數

$summary_data = [];
$file_data = [];
$message = '';

try {
    // --- 分頁 1: Module Summary ETL 查詢邏輯 ---
    if ($active_tab === 'summary') {
        $sql = "SELECT * FROM module_summary_etl";
        
        // 如果有搜尋關鍵字
        if (!empty($search_query)) {
            $sql .= " WHERE module_id LIKE ? OR steel_id LIKE ? OR order_no LIKE ? OR project_name LIKE ? OR engineering_no LIKE ?";
        }
        
        $sql .= " ORDER BY updated_at DESC LIMIT ?";
        
        $stmt = $conn->prepare($sql);
        
        if (!empty($search_query)) {
            $param = "%{$search_query}%";
            $stmt->bind_param('sssssi', $param, $param, $param, $param, $param, $limit);
        } else {
            $stmt->bind_param('i', $limit);
        }
        
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $summary_data[] = $row;
        }
        $stmt->close();
    }

    // --- 分頁 2: File Query 查詢邏輯 ---
    if ($active_tab === 'files') {
        $sql = "SELECT * FROM file_move_log";
        
        if (!empty($search_query)) {
            $sql .= " WHERE filename LIKE ? OR source_path LIKE ? OR destination_path LIKE ?";
        }
        
        $sql .= " ORDER BY move_date DESC LIMIT ?";
        
        $stmt = $conn->prepare($sql);
        
        if (!empty($search_query)) {
            $param = "%{$search_query}%";
            $stmt->bind_param('sssi', $param, $param, $param, $limit);
        } else {
            $stmt->bind_param('i', $limit);
        }
        
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $file_data[] = $row;
        }
        $stmt->close();
    }

} catch (Exception $e) {
    $message = "❌ Error: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comprehensive Tracking Query / 綜合追蹤查詢</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <style>
        .tab-active {
            border-bottom: 2px solid #2563eb; /* blue-600 */
            color: #2563eb;
        }
        .tab-inactive {
            color: #6b7280; /* gray-500 */
        }
        .tab-inactive:hover {
            color: #374151; /* gray-700 */
        }
    </style>
</head>
<body class="bg-gray-100 p-4 md:p-8 font-sans">
    <div class="max-w-7xl mx-auto bg-white p-6 rounded-lg shadow-xl min-h-screen">
        
        <div class="mb-6 flex justify-between items-center">
            <h1 class="text-2xl font-bold text-gray-800 flex items-center">
                <svg class="w-8 h-8 mr-3 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                Comprehensive Tracking / 綜合追蹤查詢
            </h1>
        </div>

        <div class="flex border-b border-gray-200 mb-6">
            <a href="?tab=summary&q=<?php echo urlencode($search_query); ?>" 
               class="px-6 py-3 font-medium text-lg focus:outline-none transition-colors <?php echo $active_tab === 'summary' ? 'tab-active' : 'tab-inactive'; ?>">
               📊 Module Summary (ETL)
            </a>
            <a href="?tab=files&q=<?php echo urlencode($search_query); ?>" 
               class="px-6 py-3 font-medium text-lg focus:outline-none transition-colors <?php echo $active_tab === 'files' ? 'tab-active' : 'tab-inactive'; ?>">
               📂 File Query (檔案紀錄)
            </a>
        </div>

        <form method="GET" action="tracking_all.php" class="mb-6 bg-gray-50 p-4 rounded-lg border border-gray-200 flex gap-4">
            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($active_tab); ?>">
            
            <div class="flex-grow">
                <label for="q" class="sr-only">Search</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    </div>
                    <input type="text" name="q" id="q" value="<?php echo htmlspecialchars($search_query); ?>" 
                           class="block w-full pl-10 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-2 border"
                           placeholder="<?php echo $active_tab === 'summary' ? 'Search Module ID, Steel ID, Order No...' : 'Search Filename...'; ?>">
                </div>
            </div>
            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 shadow-sm">
                Search
            </button>
            <?php if($search_query): ?>
                <a href="tracking_all.php?tab=<?php echo $active_tab; ?>" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-md hover:bg-gray-300">Clear</a>
            <?php endif; ?>
        </form>

        <?php if ($message): ?>
            <div class="p-4 mb-6 bg-red-100 border border-red-400 text-red-700 rounded">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="overflow-x-auto">
            
            <?php if ($active_tab === 'summary'): ?>
                <table class="min-w-full divide-y divide-gray-200 border">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Module ID</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Steel ID (WIP)</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Order / Project</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Results (EL/Rivet)</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Updated At</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($summary_data)): ?>
                            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">No records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($summary_data as $row): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2 whitespace-nowrap font-mono text-sm text-indigo-600 font-bold">
                                    <?php echo htmlspecialchars($row['module_id']); ?>
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap font-mono text-sm text-gray-800">
                                    <?php echo htmlspecialchars($row['steel_id']); ?>
                                </td>
                                <td class="px-4 py-2 text-sm text-gray-600">
                                    <div><span class="font-bold">Order:</span> <?php echo htmlspecialchars($row['order_no']); ?></div>
                                    <div class="text-xs truncate max-w-xs" title="<?php echo htmlspecialchars($row['project_name']); ?>">
                                        <?php echo htmlspecialchars($row['project_name']); ?>
                                    </div>
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap text-sm">
                                    <span class="px-2 py-0.5 rounded text-xs <?php echo $row['el_result'] === 'OK' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        EL: <?php echo htmlspecialchars($row['el_result']); ?>
                                    </span>
                                    <span class="ml-1 px-2 py-0.5 rounded text-xs <?php echo $row['riveting_result'] === 'OK' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        Rivet: <?php echo htmlspecialchars($row['riveting_result']); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap text-sm text-gray-500">
                                    <?php echo htmlspecialchars($row['updated_at']); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php if ($active_tab === 'files'): ?>
                <table class="min-w-full divide-y divide-gray-200 border">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Filename</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Moved Date</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Source Path</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Destination Path</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($file_data)): ?>
                            <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">No file records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($file_data as $row): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2 whitespace-nowrap font-mono text-sm text-blue-600 font-bold">
                                    <?php echo htmlspecialchars($row['filename']); ?>
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap text-sm text-gray-500">
                                    <?php echo htmlspecialchars($row['move_date']); ?>
                                </td>
                                <td class="px-4 py-2 text-sm text-gray-600 font-mono text-xs break-all">
                                    <?php echo htmlspecialchars($row['source_path']); ?>
                                </td>
                                <td class="px-4 py-2 text-sm text-gray-600 font-mono text-xs break-all">
                                    <?php echo htmlspecialchars($row['destination_path']); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                <p class="mt-4 text-xs text-gray-500 text-right">
                    * Showing last <?php echo $limit; ?> records (or matching search).
                </p>
            <?php endif; ?>

        </div>
    </div>
</body>
</html>