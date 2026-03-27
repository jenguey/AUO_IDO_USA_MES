<?php
// 檔案: mtrl_issue_log.php (物料交易明細查詢看板 - 包含 outbound_reason)

// 引入資料庫連線
include '../../batchapp/db.php'; 

// 檢查資料庫連線
if (!isset($conn) || $conn->connect_error) {
    die("<div class='bg-red-100 border-l-4 border-red-500 text-red-700 p-4 m-4 font-bold'>錯誤: 資料庫連線失敗 | Database connection failed.</div>");
}
$conn->set_charset("utf8mb4");

// 接收篩選參數
$filter_name = $_GET['mtrl_name'] ?? '';
$filter_barcode = $_GET['barcode'] ?? '';
$filter_type = $_GET['issue_type'] ?? '';
$filter_is_used = $_GET['is_used'] ?? '';

$results = [];
$error_msg = null;

try {
    // 建構基礎 SQL 查詢 (加入 outbound_reason 欄位)
    $sql = "SELECT id, Mtrl_name, Mtrl_barcode, Total_qty, Product_date, mfg_date, use_date, issue_type, Remain_qty, is_used, outbound_reason, lm_user, lm_time 
            FROM h_dax_mtrl_issue 
            WHERE 1=1 ";
    
    $params = [];
    $types = "";

    // 動態附加條件
    if (!empty($filter_name)) {
        $sql .= " AND Mtrl_name LIKE ? ";
        $types .= "s";
        $params[] = "%" . $filter_name . "%";
    }
    
    if (!empty($filter_barcode)) {
        $sql .= " AND Mtrl_barcode LIKE ? ";
        $types .= "s";
        $params[] = "%" . $filter_barcode . "%";
    }

    if (!empty($filter_type)) {
        $sql .= " AND issue_type = ? ";
        $types .= "s";
        $params[] = $filter_type;
    }

    if ($filter_is_used !== '') {
        $sql .= " AND is_used = ? ";
        $types .= "s";
        $params[] = $filter_is_used;
    }

    $sql .= " ORDER BY lm_time DESC LIMIT 500"; // 預設顯示最新 500 筆

    $stmt = $conn->prepare($sql);
    
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $results[] = $row;
        }
        $stmt->close();
    } else {
        throw new Exception($conn->error);
    }
} catch(Exception $e) {
    $error_msg = $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction Log | 物料交易明細</title>
    <link href="/css/tailwind.min.css" rel="stylesheet"> 
    <style>
        /* 自訂捲軸樣式讓表格更精緻 */
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb { background: #c1c1c1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #a8a8a8; }
        .glass-header { background: rgba(249, 250, 251, 0.95); backdrop-filter: blur(4px); }
    </style>
</head>
<body class="bg-gray-50 p-4 md:p-8 font-sans text-gray-800">
    
    <div class="max-w-[1600px] mx-auto">
        
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
            <div>
                <h1 class="text-3xl font-extrabold tracking-tight text-gray-900 flex items-center">
                    <span class="bg-blue-600 text-white p-2 rounded-lg shadow-md mr-3">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </span>
                    Transaction Log
                </h1>
                <p class="text-sm text-gray-500 mt-1 ml-12"><code>h_dax_mtrl_issue</code> 物料收發與交易明細記錄</p>
            </div>
            
            <div class="text-sm font-medium text-gray-500 bg-white px-4 py-2 rounded-full shadow-sm border border-gray-200">
                <a href="#" class="hover:text-blue-600 transition">Dashboard</a>
                <span class="mx-2 text-gray-300">/</span>
                <span class="text-gray-800">Transaction Log</span>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-200 mb-8 transition hover:shadow-md">
            <form action="" method="get" class="flex flex-col md:flex-row gap-4 items-end">
                
                <div class="w-full md:w-1/4">
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">材料名稱 (Mtrl_name)</label>
                    <input type="text" name="mtrl_name" value="<?php echo htmlspecialchars($filter_name); ?>" placeholder="輸入關鍵字..." class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition shadow-sm text-sm">
                </div>
                
                <div class="w-full md:w-1/4">
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">條碼 (Barcode)</label>
                    <input type="text" name="barcode" value="<?php echo htmlspecialchars($filter_barcode); ?>" placeholder="輸入完整或部分條碼..." class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition shadow-sm text-sm">
                </div>

                <div class="w-full md:w-1/6">
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">作業別 (Type)</label>
                    <select name="issue_type" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition shadow-sm text-sm bg-white">
                        <option value="">全部 (All)</option>
                        <option value="Insert" <?php echo $filter_type === 'Insert' ? 'selected' : ''; ?>>Insert (入庫)</option>
                        <option value="Inuse" <?php echo $filter_type === 'Inuse' ? 'selected' : ''; ?>>Inuse (發料)</option>
                    </select>
                </div>

                <div class="w-full md:w-1/6">
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">耗盡狀態 (is_used)</label>
                    <select name="is_used" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition shadow-sm text-sm bg-white">
                        <option value="">全部 (All)</option>
                        <option value="N" <?php echo $filter_is_used === 'N' ? 'selected' : ''; ?>>N - 尚有庫存</option>
                        <option value="Y" <?php echo $filter_is_used === 'Y' ? 'selected' : ''; ?>>Y - 已耗盡</option>
                        <option value="I" <?php echo $filter_is_used === 'I' ? 'selected' : ''; ?>>I - 發料記錄</option>
                    </select>
                </div>

                <div class="w-full md:w-auto flex space-x-2">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-6 rounded-lg shadow-sm transition duration-200">
                        搜尋
                    </button>
                    <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold py-2 px-4 rounded-lg shadow-sm transition border border-gray-300 text-center">
                        清除
                    </a>
                </div>
            </form>
        </div>

        <?php if ($error_msg): ?>
            <div class="bg-red-50 border-l-4 border-red-500 p-4 mb-6 rounded-r-lg shadow-sm">
                <div class="flex">
                    <div class="flex-shrink-0"><svg class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" /></svg></div>
                    <div class="ml-3"><p class="text-sm text-red-700 font-medium">資料庫查詢錯誤：<?php echo htmlspecialchars($error_msg); ?></p></div>
                </div>
            </div>
        <?php endif; ?>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50">
                <h3 class="text-md font-bold text-gray-700">查詢結果 <span class="text-sm font-normal text-gray-500 ml-2">(共 <?php echo count($results); ?> 筆，最多顯示500筆)</span></h3>
            </div>
            
            <div class="overflow-x-auto max-h-[700px] overflow-y-auto">
                <table class="min-w-full text-sm text-left">
                    <thead class="text-xs text-gray-500 uppercase bg-gray-50 sticky top-0 z-10 glass-header shadow-sm">
                        <tr>
                            <th class="px-4 py-3 font-semibold">ID</th>
                            <th class="px-4 py-3 font-semibold">材料名稱 (Name)</th>
                            <th class="px-4 py-3 font-semibold">條碼 (Barcode)</th>
                            <th class="px-4 py-3 font-semibold text-right">異動數 (Qty)</th>
                            <th class="px-4 py-3 font-semibold text-right">剩餘 (Remain)</th>
                            <th class="px-4 py-3 font-semibold text-center">作業 (Type)</th>
                            <th class="px-4 py-3 font-semibold">出庫註解 (Reason)</th>
                            <th class="px-4 py-3 font-semibold text-center">狀態 (Used)</th>
                            <th class="px-4 py-3 font-semibold">有效期限 (Use Date)</th>
                            <th class="px-4 py-3 font-semibold">操作人 (User)</th>
                            <th class="px-4 py-3 font-semibold">時間 (Time)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (count($results) > 0): ?>
                            <?php foreach ($results as $row): 
                                // 判斷作業類型給予不同顏色的 Badge
                                $typeBadge = '';
                                if ($row['issue_type'] === 'Insert') {
                                    $typeBadge = '<span class="bg-green-100 text-green-700 text-xs font-bold px-2 py-1 rounded-full border border-green-200">Insert</span>';
                                } elseif ($row['issue_type'] === 'Inuse') {
                                    $typeBadge = '<span class="bg-blue-100 text-blue-700 text-xs font-bold px-2 py-1 rounded-full border border-blue-200">Inuse</span>';
                                } else {
                                    $typeBadge = '<span class="bg-gray-100 text-gray-700 text-xs font-bold px-2 py-1 rounded-full">' . htmlspecialchars($row['issue_type']) . '</span>';
                                }

                                // 判斷耗盡狀態
                                $usedBadge = '';
                                if ($row['is_used'] === 'Y') {
                                    $usedBadge = '<span class="text-red-500 font-bold bg-red-50 px-2 py-0.5 rounded">Y</span>';
                                } elseif ($row['is_used'] === 'N') {
                                    $usedBadge = '<span class="text-green-500 font-bold bg-green-50 px-2 py-0.5 rounded">N</span>';
                                } else {
                                    $usedBadge = '<span class="text-gray-500 font-bold">'.htmlspecialchars($row['is_used']).'</span>';
                                }

                                // 處理註解文字 (若無則顯示 '-')
                                $reasonText = !empty($row['outbound_reason']) ? htmlspecialchars($row['outbound_reason']) : '-';
                            ?>
                            <tr class="hover:bg-blue-50/50 transition duration-150">
                                <td class="px-4 py-3 text-gray-500"><?php echo htmlspecialchars($row['id']); ?></td>
                                <td class="px-4 py-3 font-medium text-gray-900 truncate max-w-[200px]" title="<?php echo htmlspecialchars($row['Mtrl_name']); ?>">
                                    <?php echo htmlspecialchars($row['Mtrl_name']); ?>
                                </td>
                                <td class="px-4 py-3 font-mono text-gray-600"><?php echo htmlspecialchars($row['Mtrl_barcode']); ?></td>
                                <td class="px-4 py-3 text-right font-bold <?php echo $row['issue_type'] === 'Inuse' ? 'text-red-600' : 'text-green-600'; ?>">
                                    <?php echo $row['issue_type'] === 'Inuse' ? '-' : '+'; ?><?php echo htmlspecialchars(floatval($row['Total_qty'])); ?>
                                </td>
                                <td class="px-4 py-3 text-right font-bold text-gray-700"><?php echo htmlspecialchars(floatval($row['Remain_qty'])); ?></td>
                                <td class="px-4 py-3 text-center"><?php echo $typeBadge; ?></td>
                                
                                <td class="px-4 py-3 text-gray-600 max-w-[150px] truncate" title="<?php echo $reasonText; ?>">
                                    <?php echo $reasonText; ?>
                                </td>
                                
                                <td class="px-4 py-3 text-center"><?php echo $usedBadge; ?></td>
                                <td class="px-4 py-3 text-gray-500"><?php echo htmlspecialchars($row['use_date']); ?></td>
                                <td class="px-4 py-3 text-gray-500"><?php echo htmlspecialchars($row['lm_user']); ?></td>
                                <td class="px-4 py-3 text-xs text-gray-400 whitespace-nowrap"><?php echo htmlspecialchars($row['lm_time']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="11" class="px-4 py-12 text-center">
                                    <svg class="mx-auto h-12 w-12 text-gray-300 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                    <p class="text-gray-500 text-lg">沒有找到符合條件的交易紀錄</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</body>
</html>
<?php if(isset($conn)) $conn->close(); ?>