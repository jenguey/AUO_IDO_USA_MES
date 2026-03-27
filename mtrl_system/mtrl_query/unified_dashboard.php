<?php
// 檔案: unified_dashboard.php (物料庫存一頁式看板)

// 1. 修正資料庫路徑 (依據您的環境調整)
include '../../batchapp/db.php'; 

// 檢查資料庫連線
if (!isset($conn) || $conn->connect_error) {
    die("<p class='text-red-600 text-center mt-8 font-bold'>錯誤: 資料庫連線失敗 | Database connection failed. 請檢查 db.php 路徑。</p>");
}

// 預設庫存類型
$stockType = 'STOCK';
$mtrlType = $_POST['mtrl_type'] ?? '';
$vendor = $_POST['vendor'] ?? '';

$results = [];

// =====================================================================
// A. 預先抓取「材料類型」供下拉選單使用 (取代原本的 JS fetch)
// =====================================================================
$all_mtrl_types = [];
$type_sql = "SELECT DISTINCT b.mtrl_type 
             FROM h_mat_summary a 
             LEFT JOIN c_mat_mtrltype b ON a.mtrl_name = b.mtrl_name 
             WHERE a.mtrl_type = ? AND b.mtrl_type IS NOT NULL";
$t_stmt = $conn->prepare($type_sql);
if ($t_stmt) {
    $t_stmt->bind_param('s', $stockType);
    $t_stmt->execute();
    $t_res = $t_stmt->get_result();
    while ($tr = $t_res->fetch_assoc()) {
        $all_mtrl_types[] = $tr['mtrl_type'];
    }
    $t_stmt->close();
}

// =====================================================================
// B. 如果有選擇材料類型，預先抓取對應的「廠商」供下拉選單使用
// =====================================================================
$all_vendors = [];
if (!empty($mtrlType)) {
    $v_sql = "SELECT DISTINCT b.vendor 
              FROM h_mat_summary a 
              LEFT JOIN c_mat_mtrltype b ON a.mtrl_name = b.mtrl_name 
              WHERE a.mtrl_type = ? AND b.mtrl_type = ? AND b.vendor IS NOT NULL";
    $v_stmt = $conn->prepare($v_sql);
    if ($v_stmt) {
        $v_stmt->bind_param('ss', $stockType, $mtrlType);
        $v_stmt->execute();
        $v_res = $v_stmt->get_result();
        while ($vr = $v_res->fetch_assoc()) {
            $all_vendors[] = $vr['vendor'];
        }
        $v_stmt->close();
    }
}

// =====================================================================
// C. 執行主要庫存查詢 (每次載入網頁都會執行，預設顯示全部)
// =====================================================================
try {
    $sql = "SELECT a.mtrl_type, b.mtrl_type AS b_mtrl_type, b.vendor, b.brand, b.model, 
                   b.spec1, b.unit, a.mtrl_name, a.qty, a.limit_use_date, a.lm_time,
                   (SELECT MIN(use_date) 
                    FROM h_dax_mtrl_issue 
                    WHERE mtrl_name = a.mtrl_name AND is_used = 'N') as real_limit_date
            FROM h_mat_summary AS a 
            LEFT JOIN c_mat_mtrltype AS b ON a.mtrl_name = b.mtrl_name 
            WHERE a.mtrl_type = ? "; 
    
    $params = ['s', $stockType]; 
    $types_string = 's';
    
    // 動態加入篩選條件
    if(!empty($mtrlType)) {
        $sql .= "AND b.mtrl_type = ? ";
        $types_string .= 's'; 
        $params[] = $mtrlType;
    }
    if(!empty($vendor)) {
        $sql .= "AND b.vendor = ? ";
        $types_string .= 's'; 
        $params[] = $vendor;
    }
    
    // 將型態字串放回參數陣列第一個位置
    $params[0] = $types_string;
    
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param(...$params);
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
    <title>Material Inventory Dashboard</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <style>
        .modal { transition: opacity 0.25s ease; }
        body.modal-active { overflow-x: hidden; overflow-y: visible !important; }
    </style>
</head>
<body class="bg-gray-100 p-4 md:p-8 font-sans">
    
    <div class="max-w-[1600px] mx-auto">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-3xl font-bold text-gray-800 flex items-center">
                <span class="bg-indigo-600 text-white p-2 rounded mr-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path></svg>
                </span>
                Material Inventory Dashboard / 物料庫存看板
            </h1>
            <div class="space-x-2">
                <a href="../wo/production_dashboard.php" class="text-gray-600 hover:text-gray-900 font-medium">Production</a>
                <span class="text-gray-300">|</span>
                <span class="text-gray-900 font-bold">Query Tool</span>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow-md border border-gray-200 mb-6">
            <h2 class="text-lg font-bold text-gray-700 mb-4 flex items-center">
                <span class="mr-2">🔍</span> Query Criteria / 查詢條件
            </h2>
            
            <form id="queryForm" action="" method="post" class="flex flex-wrap items-end gap-4">
                <div class="flex-1 min-w-[200px]">
                    <label for="mtrl_type" class="block text-sm font-medium text-gray-700 mb-1">
                        材料類型 | Material Type:
                    </label>
                    <select name="mtrl_type" id="mtrl_type" class="block w-full pl-3 pr-10 py-2 border-gray-300 focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm rounded-md border bg-gray-50">
                        <option value="">-- 全部 (All) --</option>
                        <?php foreach($all_mtrl_types as $type): ?>
                            <option value="<?php echo htmlspecialchars($type); ?>" <?php echo ($mtrlType === $type) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($type); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="flex-1 min-w-[200px]">
                    <label for="vendor" class="block text-sm font-medium text-gray-700 mb-1">
                        廠商 | Vendor:
                    </label>
                    <select name="vendor" id="vendor" class="block w-full pl-3 pr-10 py-2 border-gray-300 focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm rounded-md border bg-gray-50" <?php echo empty($mtrlType) ? 'disabled' : ''; ?>>
                        <option value="">-- 全部 (All) --</option>
                        <?php foreach($all_vendors as $v): ?>
                            <option value="<?php echo htmlspecialchars($v); ?>" <?php echo ($vendor === $v) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($v); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="flex space-x-3 w-full md:w-auto mt-4 md:mt-0">
                    <button type="submit" class="flex-1 md:flex-none inline-flex justify-center py-2 px-6 border border-transparent shadow-sm text-sm font-bold rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition">
                        執行查詢 | Query
                    </button>
                    <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="flex-1 md:flex-none inline-flex justify-center items-center py-2 px-6 border border-gray-300 shadow-sm text-sm font-bold rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition text-center">
                        顯示全部 | Reset
                    </a>
                </div>
            </form>
        </div>

        <?php if (isset($error_msg)): ?>
            <div class="bg-red-50 border-l-4 border-red-500 p-4 mb-6 rounded-md shadow-sm">
                <p class="text-red-700"><strong>SQL 錯誤:</strong> <?php echo htmlspecialchars($error_msg); ?></p>
            </div>
        <?php endif; ?>

        <div class="bg-white rounded-lg shadow-md border border-gray-200 overflow-hidden">
            <div class="p-4 bg-gray-50 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-sm font-bold text-gray-700">
                    Data List / 庫存列表 (共 <?php echo count($results); ?> 筆)
                </h3>
            </div>
            
            <?php if (count($results) > 0): ?>
            <div class="overflow-x-auto max-h-[650px] overflow-y-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-100 text-gray-600 uppercase leading-normal sticky top-0 z-10 shadow-sm">
                        <tr>
                            <th class="py-3 px-4 text-left">材料類型 (Type)</th>
                            <th class="py-3 px-4 text-left">廠商 (Vendor)</th>
                            <th class="py-3 px-4 text-left">品牌/型號 (Brand/Model)</th>
                            <th class="py-3 px-4 text-left">規格 (Spec)</th>
                            <th class="py-3 px-4 text-left">材料名稱 (Material Name)</th>
                            <th class="py-3 px-4 text-right">數量 (Qty)</th>
                            <th class="py-3 px-4 text-left">使用期限 (Limit Date)</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-600 divide-y divide-gray-100">
                        <?php foreach ($results as $row): 
                            $qty = (float)($row['qty'] ?? 0);
                            $qtyClass = $qty > 0 ? 'text-indigo-600 font-bold' : 'text-gray-400';
                            
                            $limitDate = $row['real_limit_date'] ?? null;
                            $dateClass = 'text-gray-500';
                            $dateText = '無庫存';
                            if ($limitDate) {
                                $dateText = $limitDate;
                                $dateClass = 'text-red-600 font-medium'; 
                            }
                        ?>
                        <tr class="hover:bg-blue-50 transition duration-150">
                            <td class="py-3 px-4 whitespace-nowrap"><?php echo htmlspecialchars($row['b_mtrl_type'] ?? '-'); ?></td>
                            <td class="py-3 px-4 whitespace-nowrap"><?php echo htmlspecialchars($row['vendor'] ?? '-'); ?></td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="font-medium text-gray-800"><?php echo htmlspecialchars($row['brand'] ?? '-'); ?></div>
                                <div class="text-xs text-gray-400"><?php echo htmlspecialchars($row['model'] ?? '-'); ?></div>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap"><?php echo htmlspecialchars($row['spec1'] ?? '-'); ?></td>
                            <td class="py-3 px-4 whitespace-nowrap font-medium">
                                <button onclick="openModal('<?php echo htmlspecialchars($row['mtrl_name']); ?>')" 
                                        class="text-blue-600 hover:text-blue-800 hover:underline focus:outline-none flex items-center">
                                    <?php echo htmlspecialchars($row['mtrl_name'] ?? '-'); ?>
                                    <svg class="w-3 h-3 ml-1 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                                </button>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap text-right <?php echo $qtyClass; ?>">
                                <?php echo htmlspecialchars($row['qty'] ?? '0'); ?> 
                                <span class="text-xs text-gray-400 ml-1"><?php echo htmlspecialchars($row['unit'] ?? ''); ?></span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap <?php echo $dateClass; ?>">
                                <?php echo htmlspecialchars($dateText); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="p-10 text-center">
                <svg class="mx-auto h-12 w-12 text-gray-300 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                <p class="text-gray-500 text-lg">目前沒有庫存資料 | No stock records found.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div id="detailModal" class="fixed z-50 inset-0 overflow-y-auto hidden" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-gray-800 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeModal()"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-4xl sm:w-full">
                <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4 border-b border-gray-100">
                    <h3 class="text-lg leading-6 font-bold text-gray-900 flex items-center" id="modal-title">
                        <span class="text-indigo-600 mr-2">📋</span> Inventory Details / 庫存明細
                    </h3>
                    <p class="text-sm text-gray-500 mt-1 mb-4 font-mono font-bold bg-gray-100 inline-block px-2 py-1 rounded" id="modalMtrlName"></p>
                    
                    <div class="overflow-x-auto border rounded-md shadow-sm">
                        <table class="min-w-full divide-y divide-gray-200" id="detailTable">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-bold text-gray-600 uppercase">條碼 (Barcode)</th>
                                    <th class="px-4 py-2 text-right text-xs font-bold text-gray-600 uppercase">數量 (Qty)</th>
                                    <th class="px-4 py-2 text-left text-xs font-bold text-gray-600 uppercase">生產日期 (Mfg Date)</th>
                                    <th class="px-4 py-2 text-left text-xs font-bold text-gray-600 uppercase">有效日期 (Exp Date)</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-100 text-sm"></tbody>
                        </table>
                    </div>
                    <p id="loadingMsg" class="text-center text-indigo-500 font-bold mt-6 hidden animate-pulse">Data Loading...</p>
                    <p id="noDataMsg" class="text-center text-gray-500 mt-6 hidden">無詳細資料 / No details found.</p>
                </div>
                <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                    <button type="button" class="w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-bold text-gray-700 hover:bg-gray-100 focus:outline-none sm:ml-3 sm:w-auto sm:text-sm transition" onclick="closeModal()">
                        Close / 關閉
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const mtrlTypeSelect = document.getElementById('mtrl_type');
            const vendorSelect = document.getElementById('vendor');
            
            // 當改變「材料類型」時，動態發送請求去更新「廠商」選單
            mtrlTypeSelect.addEventListener('change', function() {
                const mtrlType = this.value;
                vendorSelect.innerHTML = `<option value="">-- 全部 (All) --</option>`;
                
                if (mtrlType) {
                    vendorSelect.disabled = true;
                    // 請注意：這裡會呼叫 get_vendors.php
                    // 如果遇到 500 錯誤，請記得去 get_vendors.php 裡面把 include '...db.php' 路徑也改成正確的
                    fetch(`get_vendors.php?mtrl_type=${encodeURIComponent(mtrlType)}`)
                        .then(response => response.json())
                        .then(data => {
                            if (data && data.length > 0 && !data.error) {
                                data.forEach(item => {
                                    vendorSelect.insertAdjacentHTML('beforeend', `<option value="${item}">${item}</option>`);
                                });
                                vendorSelect.disabled = false;
                            }
                        })
                        .catch(err => {
                            console.error('API 錯誤:', err);
                            vendorSelect.disabled = false;
                        });
                } else {
                    vendorSelect.disabled = true;
                }
            });
        });

        // Modal 邏輯
        function openModal(mtrlName) {
            const modal = document.getElementById('detailModal');
            const tbody = document.querySelector('#detailTable tbody');
            document.getElementById('modalMtrlName').textContent = mtrlName;
            tbody.innerHTML = '';
            modal.classList.remove('hidden');
            document.getElementById('loadingMsg').classList.remove('hidden');
            document.getElementById('noDataMsg').classList.add('hidden');

            // 注意：這裡也會呼叫 get_inventory_details.php，該檔案的 db.php 路徑也要正確
            fetch(`get_inventory_details.php?mtrl_name=${encodeURIComponent(mtrlName)}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('loadingMsg').classList.add('hidden');
                    if (data && data.length > 0 && !data.error) {
                        data.forEach(item => {
                            const tr = document.createElement('tr');
                            tr.className = "hover:bg-gray-50";
                            tr.innerHTML = `
                                <td class="px-4 py-3 font-mono text-gray-700">${item.Mtrl_barcode}</td>
                                <td class="px-4 py-3 text-right font-bold text-indigo-600">${parseFloat(item.Total_qty)}</td>
                                <td class="px-4 py-3 text-gray-500">${item.Product_date}</td>
                                <td class="px-4 py-3 text-red-600 font-medium">${item.use_date}</td>
                            `;
                            tbody.appendChild(tr);
                        });
                    } else {
                        document.getElementById('noDataMsg').classList.remove('hidden');
                    }
                }).catch(err => {
                    document.getElementById('loadingMsg').classList.add('hidden');
                    document.getElementById('noDataMsg').textContent = "Error loading data. 請檢查 API 路徑與資料庫連線。";
                    document.getElementById('noDataMsg').classList.remove('hidden');
                });
        }

        function closeModal() {
            document.getElementById('detailModal').classList.add('hidden');
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === "Escape") closeModal();
        });
    </script>
</body>
</html>
<?php if(isset($conn)) $conn->close(); ?>