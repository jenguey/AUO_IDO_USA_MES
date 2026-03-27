<?php
// PHP 8.2 & MariaDB 5.5.68 (使用 MySQLi 連線)
// 程式用途：接收 POST 請求，執行資料庫查詢並顯示結果。
include '../../batchapp/db.php'; 

// 檢查資料庫連線是否為 mysqli 物件且無錯誤
if (!isset($conn) || $conn->connect_error) {
    echo "<p class='text-red-600 text-center mt-8'>錯誤: 資料庫連線失敗2 | Database connection failed.</p>";
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: index.php");
    exit;
}

// 庫存類型固定為 'STOCK'
$stockType = 'STOCK';
$mtrlType = $_POST['mtrl_type'] ?? '';
$vendor = $_POST['vendor'] ?? '';

$results = [];

try {
    $sql = "SELECT a.mtrl_type, b.mtrl_type AS b_mtrl_type, b.vendor, b.brand, b.model, 
                   b.spec1, b.unit, a.mtrl_name, a.qty, a.limit_use_date, a.lm_time 
            FROM h_mat_summary AS a 
            LEFT JOIN c_mat_mtrltype AS b ON a.mtrl_name = b.mtrl_name 
            WHERE a.mtrl_type = ? "; // ? for stockType
    
    // 參數綁定準備
    $params = ['s', $stockType]; // 類型字串和參數陣列
    
    // 動態新增 WHERE 子句
    if($mtrlType) {
        $sql.= "AND b.mtrl_type = ? ";
        $params[0] .= 's'; // 新增一個 's' 類型
        $params[] = $mtrlType;
    }
    if($vendor) {
        $sql.= "AND b.vendor = ? ";
        $params[0] .= 's'; // 新增一個 's' 類型
        $params[] = $vendor;
    }
    
    $stmt = $conn->prepare($sql);

    if ($stmt === false) {
        throw new Exception("Prepare failed: " . $conn->error);
    }

    // 動態綁定參數 (使用 call_user_func_array)
    // 參數陣列的第一個元素是類型字串，後面的元素是實際變數
    // 在 PHP 8.1+ 中推薦使用 splat operator (spread operator)
    $stmt->bind_param(...$params);
    $stmt->execute();
    
    $res = $stmt->get_result();
    
    while ($row = $res->fetch_assoc()) {
        $results[] = $row;
    }
    
    $stmt->close();
    
} catch(Exception $e) {
    echo "<p class='text-red-600 text-center mt-8'>查詢錯誤 | Query Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    exit;
}

// 顯示 HTML 結果
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>庫存查詢結果 | Inventory Query Results</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 min-h-screen p-4">
    <div class="bg-white p-8 rounded-lg shadow-xl max-w-7xl mx-auto">
        <h1 class="text-3xl font-bold mb-6 text-gray-800 text-center">庫存查詢結果 | Inventory Query Results</h1>
        
        <div class="bg-indigo-50 p-4 rounded-md mb-6">
            <p class="text-lg font-semibold text-indigo-700">查詢條件 | Query Criteria:</p>
            <p><strong>庫存類型 | Stock Type:</strong> <span class="font-mono text-green-600 font-bold"><?php echo htmlspecialchars($stockType); ?> (預設)</span></p>
            <p><strong>材料類型 | Material Type:</strong> <span class="font-mono text-gray-700"><?php echo $mtrlType ? htmlspecialchars($mtrlType) : '未選擇 | Not Selected'; ?></span></p>
            <p><strong>廠商 | Vendor:</strong> <span class="font-mono text-gray-700"><?php echo $vendor ? htmlspecialchars($vendor) : '未選擇 | Not Selected'; ?></span></p>
        </div>
        
        <?php if (count($results) > 0): ?>
        <div class="overflow-x-auto shadow ring-1 ring-black ring-opacity-5 rounded-lg">
            <table class="min-w-full divide-y divide-gray-300">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">材料類型<br/>Material Type</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">廠商<br/>Vendor</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">品牌<br/>Brand</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">型號<br/>Model</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">規格<br/>Spec1</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">單位<br/>Unit</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">材料名稱<br/>Material Name</th>
                        <th class="px-3 py-3 text-right text-xs font-medium text-gray-600 uppercase tracking-wider">數量<br/>Quantity</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">使用期限<br/>Limit Date</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">更新時間<br/>Last Update</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($results as $row): ?>
                    <tr class="hover:bg-indigo-50 transition duration-100">
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($row['b_mtrl_type'] ?? '-'); ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($row['vendor'] ?? '-'); ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($row['brand'] ?? '-'); ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($row['model'] ?? '-'); ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($row['spec1'] ?? '-'); ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($row['unit'] ?? '-'); ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?php echo htmlspecialchars($row['mtrl_name'] ?? '-'); ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-right font-semibold text-indigo-600"><?php echo htmlspecialchars($row['qty'] ?? '0'); ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($row['limit_use_date'] ?? '-'); ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($row['lm_time'] ?? '-'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <p class="text-center text-xl text-gray-500 mt-10">
            沒有找到符合條件的記錄 | No records found matching the criteria.
        </p>
        <?php endif; ?>
        
        <div class="actions mt-8 text-center">
            <a href="index.php" class="inline-flex justify-center py-2 px-6 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition duration-150 ease-in-out">
                返回查詢 | Return to Query
            </a>
        </div>
    </div>
</body>
</html>
