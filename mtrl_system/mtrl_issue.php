<?php
// 包含 db.php 進行環境設置
include '../batchapp/db.php'; 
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
                    <option value="1.領出生產">1. 領出生產 / Issue for Production</option>
                    <option value="2.領出測機">2. 領出測機 / Issue for Testing</option>
                    <option value="3.出庫退貨">3. 出庫退貨 / Return to Vendor</option>
                    <option value="4.現地報廢">4. 現地報廢 / On-site Scrap</option>
                    <option value="5.領出打樣">5. 領出打樣 / Issue for Sampling</option>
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
            
            // 處理條碼輸入並顯示清單/計數 (去重邏輯)
            function updateBarcodeDisplay() {
                const barcodesText = barcodeTextarea.value;
                const rawBarcodes = barcodesText.split('\n').map(b => b.trim()).filter(b => b !== '');
                const uniqueBarcodes = [...new Set(rawBarcodes)];

                // 自動去重，將唯一的條碼寫回 Textarea
                if (rawBarcodes.length !== uniqueBarcodes.length) {
                    barcodeTextarea.value = uniqueBarcodes.join('\n');
                }

                // 更新畫面上的清單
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

                // 更新筆數
                barcodeCountDiv.textContent = `筆數 / Count: ${uniqueBarcodes.length}`;
            }

            // 監聽 Textarea 輸入事件
            updateBarcodeDisplay();
            barcodeTextarea.addEventListener('input', updateBarcodeDisplay);

            // 處理表單提交 (AJAX)
            issueForm.addEventListener('submit', function(e) {
                e.preventDefault();
                messageDiv.classList.add('hidden');
                
                if (barcodeTextarea.value.trim() === '') {
                    alert('請輸入材料條碼！ / Please enter barcodes!');
                    return;
                }

                const formData = new FormData(this);
                
                // 為了相容後端的 SQL INSERT 語法（即使前端不輸入工單，後端依然有該欄位接收）
                // 這裡自動補上一個空的 target_work_order
                formData.append('target_work_order', '');
                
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
                        // 成功時的樣式與清空條碼
                        messageDiv.classList.add('bg-green-100', 'border-green-400', 'text-green-700');
                        barcodeTextarea.value = ''; 
                        updateBarcodeDisplay(); 
                    } else {
                        // 失敗時的樣式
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