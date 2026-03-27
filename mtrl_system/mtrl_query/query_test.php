<?php
// PHP 8.2 & MariaDB 5.5.68 (使用 MySQLi 連線)
// 程式用途：接收 POST 請求，執行資料庫查詢並顯示結果。
include '../../batchapp/db.php'; 

// 檢查資料庫連線是否為 mysqli 物件且無錯誤
if (!isset($conn) || $conn->connect_error) {
    echo "<p class='text-red-600 text-center mt-8'>錯誤: 資料庫連線失敗 | Database connection failed.</p>";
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
    // 使用子查詢動態獲取目前在庫 (is_used='N') 的最小 use_date
    $sql = "SELECT a.mtrl_type, b.mtrl_type AS b_mtrl_type, b.vendor, b.brand, b.model, 
                   b.spec1, b.unit, a.mtrl_name, a.qty, a.limit_use_date, a.lm_time,
                   (SELECT MIN(use_date) 
                    FROM h_dax_mtrl_issue 
                    WHERE mtrl_name = a.mtrl_name AND is_used = 'N') as real_limit_date
            FROM h_mat_summary AS a 
            LEFT JOIN c_mat_mtrltype AS b ON a.mtrl_name = b.mtrl_name 
            WHERE a.mtrl_type = ? "; 
    
    // 參數綁定準備
    $params = ['s', $stockType]; 
    
    // 動態新增 WHERE 子句
    if($mtrlType) {
        $sql.= "AND b.mtrl_type = ? ";
        $params[0] .= 's'; 
        $params[] = $mtrlType;
    }
    if($vendor) {
        $sql.= "AND b.vendor = ? ";
        $params[0] .= 's'; 
        $params[] = $vendor;
    }
    
    $stmt = $conn->prepare($sql);

    if ($stmt === false) {
        throw new Exception("Prepare failed: " . $conn->error);
    }

    // 動態綁定參數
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
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>庫存查詢結果 | Inventory Query Results</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <style>
        /* 簡單的 Modal 過場動畫 */
        .modal { transition: opacity 0.25s ease; }
        body.modal-active { overflow-x: hidden; overflow-y: visible !important; }
    </style>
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
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">使用期限(Min)<br/>Limit Date</th>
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
                        
                        <td class="px-3 py-4 whitespace-nowrap text-sm font-medium">
                            <button onclick="openModal('<?php echo htmlspecialchars($row['mtrl_name']); ?>')" 
                                    class="text-indigo-600 hover:text-indigo-900 hover:underline focus:outline-none text-left">
                                <?php echo htmlspecialchars($row['mtrl_name'] ?? '-'); ?>
                            </button>
                        </td>

                        <td class="px-3 py-4 whitespace-nowrap text-sm text-right font-semibold text-indigo-600"><?php echo htmlspecialchars($row['qty'] ?? '0'); ?></td>
                        
                        <td class="px-3 py-4 whitespace-nowrap text-sm text-red-600 font-medium">
                            <?php echo htmlspecialchars($row['real_limit_date'] ?? '無庫存/No Stock'); ?>
                        </td>
                        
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

    <div id="detailModal" class="fixed z-50 inset-0 overflow-y-auto hidden" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeModal()"></div>

            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-5xl sm:w-full">
                <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                        <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                            <h3 class="text-lg leading-6 font-medium text-gray-900" id="modal-title">
                                材料履歷表 (流水帳) / Inventory Ledger
                            </h3>
                            <div class="mt-2">
                                <p class="text-sm text-gray-500 mb-4" id="modalMtrlName"></p>
                                
                                <div class="overflow-x-auto border rounded-md max-h-96 overflow-y-auto">
                                    <table class="min-w-full divide-y divide-gray-200" id="detailTable">
                                        <thead class="bg-gray-50 sticky top-0 shadow-sm">
                                            <tr>
                                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase bg-gray-50">異動時間<br>Trans. Time</th>
                                                <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase bg-gray-50">類型<br>Type</th>
                                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase bg-gray-50">條碼<br>Barcode</th>
                                                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase bg-gray-50">異動數量<br>Qty</th>
                                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase bg-gray-50">用途/工單<br>Reason / WO</th>
                                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase bg-gray-50">有效日期<br>Exp Date</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-white divide-y divide-gray-200 text-sm">
                                            </tbody>
                                    </table>
                                </div>
                                <p id="loadingMsg" class="text-center text-blue-500 mt-4 hidden">載入中 / Loading...</p>
                                <p id="noDataMsg" class="text-center text-gray-500 mt-4 hidden">無詳細資料 / No details found.</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                    <button type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm" onclick="closeModal()">
                        關閉 / Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // 開啟 Modal 並獲取資料
        function openModal(mtrlName) {
            const modal = document.getElementById('detailModal');
            const title = document.getElementById('modalMtrlName');
            const tbody = document.querySelector('#detailTable tbody');
            const loading = document.getElementById('loadingMsg');
            const noData = document.getElementById('noDataMsg');
            
            title.textContent = "Material: " + mtrlName;
            tbody.innerHTML = ''; // 清空舊資料
            modal.classList.remove('hidden');
            loading.classList.remove('hidden');
            noData.classList.add('hidden');

            fetch(`get_inventory_details.php?mtrl_name=${encodeURIComponent(mtrlName)}`)
                .then(response => response.json())
                .then(data => {
                    loading.classList.add('hidden');
                    if (data && data.length > 0) {
                        data.forEach(item => {
                            const tr = document.createElement('tr');
                            
                            // 判斷是入庫還是出庫，給予不同顏色標示
                            let typeLabel = '';
                            let qtyDisplay = '';
                            let rowBg = '';
                            
                            if (item.issue_type === 'Insert') {
                                typeLabel = '<span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-100 text-blue-800">入庫 (IN)</span>';
                                qtyDisplay = `<span class="text-blue-600 font-bold">+${parseFloat(item.Total_qty)}</span>`;
                            } else if (item.issue_type === 'Inuse') {
                                typeLabel = '<span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800">出庫 (OUT)</span>';
                                qtyDisplay = `<span class="text-red-600 font-bold">-${parseFloat(item.Total_qty)}</span>`;
                                rowBg = 'bg-red-50/30'; // 出庫列稍微帶點底色
                            } else {
                                typeLabel = `<span class="text-gray-500">${item.issue_type}</span>`;
                                qtyDisplay = parseFloat(item.Total_qty);
                            }

                            // 組合用途與工單資訊 (A功能擴充的欄位)
                            let reasonDisplay = '-';
                            if (item.outbound_reason || item.target_work_order) {
                                const reason = item.outbound_reason || '發料';
                                const wo = item.target_work_order ? `<br><span class="text-xs text-gray-400">WO: ${item.target_work_order}</span>` : '';
                                reasonDisplay = `<span class="text-gray-800 font-medium">${reason}</span>${wo}`;
                            } else if (item.issue_type === 'Insert') {
                                reasonDisplay = '<span class="text-gray-400 text-xs">進料入庫</span>';
                            }

                            tr.className = `hover:bg-gray-50 transition duration-150 ${rowBg}`;
                            tr.innerHTML = `
                                <td class="px-4 py-2 text-gray-500 text-xs whitespace-nowrap">${item.lm_time}</td>
                                <td class="px-4 py-2 text-center whitespace-nowrap">${typeLabel}</td>
                                <td class="px-4 py-2 font-mono text-gray-700 text-xs">${item.Mtrl_barcode}</td>
                                <td class="px-4 py-2 text-right">${qtyDisplay}</td>
                                <td class="px-4 py-2 leading-tight">${reasonDisplay}</td>
                                <td class="px-4 py-2 text-red-600 font-medium text-xs whitespace-nowrap">${item.use_date}</td>
                            `;
                            tbody.appendChild(tr);
                        });
                    } else {
                        noData.classList.remove('hidden');
                    }
                })
                .catch(err => {
                    console.error(err);
                    loading.classList.add('hidden');
                    noData.textContent = "Error loading data.";
                    noData.classList.remove('hidden');
                });
        }

        // 關閉 Modal
        function closeModal() {
            document.getElementById('detailModal').classList.add('hidden');
        }

        // 點擊 Esc 關閉
        document.addEventListener('keydown', function(event) {
            if (event.key === "Escape") {
                closeModal();
            }
        });
    </script>
</body>
</html>