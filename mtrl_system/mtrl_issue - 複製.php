<?php
// 包含 db.php 進行環境設置
include '../batchapp/db.php'; 

// --- 新增：撈取可用工單清單 (僅限進行中 In Progress) ---
$work_orders = [];
if (isset($conn) && !$conn->connect_error) {
    // 這裡將條件改為 status = 'In Progress'
    // 若您資料庫中實際存的值是 'In process'，請將下方字串替換為 'In process'
    $wo_sql = "SELECT order_no FROM work_orders WHERE status = 'In Progress' ORDER BY id DESC";
    $wo_result = $conn->query($wo_sql);
    if ($wo_result) {
        while ($row = $wo_result->fetch_assoc()) {
            $work_orders[] = $row['order_no'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>物料出庫作業 / Material Issuance</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 p-4">

    <div class="max-w-xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        <h1 class="text-2xl font-bold text-gray-800 mb-6 text-center">材料出庫 / Material Issue</h1>
        
        <form id="issueForm" action="mtrl_issue_discount.php" method="POST" class="space-y-4">

            <div>
                <label for="outbound_reason" class="block text-sm font-medium text-gray-700">
                    出庫註解 (Issue Reason) <span class="text-red-500">*</span>:
                </label>
                <select id="outbound_reason" name="outbound_reason" required
                    class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2 focus:ring-indigo-500 focus:border-indigo-500 bg-white">
                    <option value="">請選擇出庫用途 / Select Reason</option>
                    <option value="1.領出生產">1. 領出生產</option>
                    <option value="2.領出測機">2. 領出測機</option>
                    <option value="3.出庫退貨">3. 出庫退貨</option>
                    <option value="4.現地報廢">4. 現地報廢</option>
                    <option value="5.領出打樣">5. 領出打樣</option>
                </select>
            </div>

            <div id="wo_container" class="hidden transition-all duration-300">
                <label for="target_work_order" class="block text-sm font-medium text-gray-700">
                    關聯工單號碼 (Work Order No) <span class="text-red-500">*</span>:
                </label>
                <select id="target_work_order" name="target_work_order" 
                    class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2 focus:ring-indigo-500 focus:border-indigo-500 bg-blue-50">
                    <option value="">請選擇工單號碼 / Select Work Order</option>
                    <?php foreach ($work_orders as $wo): ?>
                        <option value="<?php echo htmlspecialchars($wo); ?>"><?php echo htmlspecialchars($wo); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="Mtrl_barcode" class="block text-sm font-medium text-gray-700">
                    材料條碼 (Mtrl Barcode) (可批次輸入，每行一個 / Batch Input):
                </label>
                <textarea id="Mtrl_barcode" name="Mtrl_barcode" rows="6" required
                    class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2 focus:ring-indigo-500 focus:border-indigo-500"
                    placeholder="請輸入條碼 / Enter barcodes"></textarea>
            </div>

            <div id="barcodeCount" class="text-sm font-bold text-blue-600">筆數 / Count: 0</div>
            <div id="barcodeList" class="mt-2 p-2 bg-indigo-50 border border-indigo-200 rounded-md max-h-40 overflow-y-auto">
                <p class="text-gray-500">已輸入條碼清單 / Barcode List:</p>
            </div>

            <button type="submit" 
                class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-4 rounded-lg shadow-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 transition duration-150 ease-in-out">
                確認發料 / Issue Material
            </button>
        </form>

        <div id="message" class="mt-6 p-3 rounded-md border text-center font-medium hidden"></div>
    </div>

    <script src="../js/jquery-3.6.0.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const barcodeTextarea = document.getElementById('Mtrl_barcode');
            const barcodeListDiv = document.getElementById('barcodeList');
            const barcodeCountDiv = document.getElementById('barcodeCount');
            const messageDiv = document.getElementById('message');
            const issueForm = document.getElementById('issueForm');
            
            // UI 控制：出庫註解連動工單欄位
            const reasonSelect = document.getElementById('outbound_reason');
            const woContainer = document.getElementById('wo_container');
            const woInput = document.getElementById('target_work_order');

            reasonSelect.addEventListener('change', function() {
                // 當選擇「領出生產」或「領出測機」時，顯示並必填工單號碼
                if (this.value === '1.領出生產' || this.value === '2.領出測機') {
                    woContainer.classList.remove('hidden');
                    woInput.required = true;
                } else {
                    woContainer.classList.add('hidden');
                    woInput.required = false;
                    woInput.value = ''; // 清空之前選擇的工單
                }
            });
            
            // 處理條碼輸入並顯示清單/計數 (去重邏輯)
            function updateBarcodeDisplay() {
                const barcodesText = barcodeTextarea.value;
                const rawBarcodes = barcodesText.split('\n').map(b => b.trim()).filter(b => b !== '');
                const uniqueBarcodes = [...new Set(rawBarcodes)];

                if (rawBarcodes.length !== uniqueBarcodes.length) {
                    barcodeTextarea.value = uniqueBarcodes.join('\n');
                }

                barcodeListDiv.innerHTML = `<p class="text-gray-500 mb-1">已輸入條碼清單 (去重後) / Barcode List:</p>`;
                if (uniqueBarcodes.length > 0) {
                    const listElement = document.createElement('ul');
                    listElement.classList.add('list-disc', 'list-inside', 'ml-2', 'text-sm', 'space-y-1');
                    
                    uniqueBarcodes.forEach(barcode => {
                        const listItem = document.createElement('li');
                        listItem.textContent = barcode;
                        listElement.appendChild(listItem);
                    });
                    barcodeListDiv.appendChild(listElement);
                } else {
                     barcodeListDiv.innerHTML += `<p class="text-sm text-gray-400">沒有條碼輸入 / No barcode entered.</p>`;
                }

                barcodeCountDiv.textContent = `筆數 / Count: ${uniqueBarcodes.length}`;
            }

            updateBarcodeDisplay();
            barcodeTextarea.addEventListener('input', updateBarcodeDisplay);

            // 處理表單提交 (AJAX)
            issueForm.addEventListener('submit', function(e) {
                e.preventDefault();
                messageDiv.classList.add('hidden');
                
                if (barcodeTextarea.value.trim() === '') {
                    alert('請輸入材料條碼！');
                    return;
                }

                const formData = new FormData(this);
                
                fetch(this.action, {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (!response.ok) {
                        return response.text().then(text => { throw new Error(text) });
                    }
                    return response.json();
                })
                .then(data => {
                    messageDiv.textContent = data.message;
                    messageDiv.classList.remove('hidden', 'bg-red-100', 'border-red-400', 'text-red-700', 'bg-green-100', 'border-green-400', 'text-green-700');
                    
                    if (data.success) {
                        messageDiv.classList.add('bg-green-100', 'border-green-400', 'text-green-700');
                        barcodeTextarea.value = ''; 
                        updateBarcodeDisplay(); 
                    } else {
                        messageDiv.classList.add('bg-red-100', 'border-red-400', 'text-red-700');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    messageDiv.textContent = '發生錯誤 / Error: ' + error.message;
                    messageDiv.classList.remove('hidden', 'bg-green-100', 'border-green-400', 'text-green-700');
                    messageDiv.classList.add('bg-red-100', 'border-red-400', 'text-red-700');
                });
            });
        });
    </script>
</body>
</html>