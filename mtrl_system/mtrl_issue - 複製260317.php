<?php
// 假設這個檔案是主要的網頁，不需要直接進行資料庫操作，
// 只需要包含 db.php 進行環境設置（雖然在前端頁面不常見，但保留您的指示）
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

    <script src="../js/html5-qrcode.min.js"></script>
    <script>
        function startScanner() {
            const qrReaderDiv = document.getElementById('qr-reader');
            qrReaderDiv.classList.remove('hidden'); // 顯示掃描區域
            const html5QrCode = new Html5Qrcode("qr-reader");

            const qrCodeSuccessCallback = (decodedText, decodedResult) => {
                const barcodeTextarea = document.getElementById('Mtrl_barcode');
                // 將掃描到的條碼新增到文字區，並換行
                const currentText = barcodeTextarea.value.trim();
                const newText = (currentText ? currentText + '\n' : '') + decodedText;
                barcodeTextarea.value = newText;
                
                // 手動觸發 input 事件來更新清單和計數
                barcodeTextarea.dispatchEvent(new Event('input')); 

                // 停止掃描
                html5QrCode.stop().then((ignore) => {
                    qrReaderDiv.innerHTML = '';
                    qrReaderDiv.classList.add('hidden'); // 隱藏掃描區域
                }).catch((err) => {
                    console.error('Stop failed:', err);
                });
            };

            const config = { fps: 10, qrbox: { width: 250, height: 250 } };

            html5QrCode.start({ facingMode: "environment" }, config, qrCodeSuccessCallback).catch((err) => {
                 alert(`無法啟動掃描器 / Cannot start scanner: ${err}`);
            });
        }
    </script>

    <div class="max-w-xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        <h1 class="text-2xl font-bold text-gray-800 mb-6 text-center">材料出庫 / Material Issue</h1>
        
        <form id="issueForm" action="mtrl_issue_discount.php" method="POST" class="space-y-4">

            <div>
                <label for="Mtrl_barcode" class="block text-sm font-medium text-gray-700">
                    材料條碼 (Mtrl Barcode) (可批次輸入，每行一個 / Batch Input, one per line):
                </label>
                <textarea id="Mtrl_barcode" name="Mtrl_barcode" rows="6" 
                    class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2 focus:ring-indigo-500 focus:border-indigo-500"
                    placeholder="請輸入條碼 / Enter barcodes"></textarea>
            </div>

            <div id="barcodeCount" class="text-sm text-gray-600"></div>
            <div id="barcodeList" class="mt-2 p-2 bg-indigo-50 border border-indigo-200 rounded-md max-h-40 overflow-y-auto">
                <p class="text-gray-500">已輸入條碼清單 / Barcode List:</p>
            </div>

            <!-- <div>
                <button type="button" onclick="startScanner()" 
                    class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                    掃描二維碼 / Scan QR Code
                </button>
                <div id="qr-reader" class="mt-4 hidden border border-gray-300 rounded-md"></div>
            </div> -->

            <button type="submit" 
                class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">
                發料 / Issue Material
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
            
            // 處理條碼輸入並顯示清單/計數
            function updateBarcodeDisplay() {
                const barcodesText = barcodeTextarea.value;
                const barcodes = barcodesText.split('\n')
                    .map(barcode => barcode.trim()) // 移除每行前後空白
                    .filter(barcode => barcode !== ''); // 過濾空行

                // 顯示清單
                barcodeListDiv.innerHTML = `<p class="text-gray-500">已輸入條碼清單 / Barcode List:</p>`;
                if (barcodes.length > 0) {
                    const listElement = document.createElement('ul');
                    listElement.classList.add('list-disc', 'list-inside', 'ml-4', 'text-sm');
                    
                    barcodes.forEach(barcode => {
                        const listItem = document.createElement('li');
                        listItem.textContent = barcode;
                        listElement.appendChild(listItem);
                    });
                    barcodeListDiv.appendChild(listElement);
                } else {
                     barcodeListDiv.innerHTML = `<p class="text-gray-500">沒有條碼輸入 / No barcode entered.</p>`;
                }

                // 顯示計數
                barcodeCountDiv.textContent = `筆數 / Count: ${barcodes.length}`;
            }

            // 初始執行一次
            updateBarcodeDisplay();
            
            // 監聽輸入事件
            barcodeTextarea.addEventListener('input', updateBarcodeDisplay);

            // 處理表單提交 (AJAX)
            issueForm.addEventListener('submit', function(e) {
                e.preventDefault();
                messageDiv.classList.add('hidden');
                
                const formData = new FormData(this);
                
                fetch(this.action, {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (!response.ok) {
                        // 處理 HTTP 錯誤，例如 500 伺服器錯誤
                        throw new Error(`HTTP error! Status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    messageDiv.textContent = data.message;
                    messageDiv.classList.remove('hidden', 'bg-red-100', 'border-red-400', 'text-red-700', 'bg-green-100', 'border-green-400', 'text-green-700');
                    
                    if (data.success) {
                        messageDiv.classList.add('bg-green-100', 'border-green-400', 'text-green-700');
                        barcodeTextarea.value = ''; // 成功後清空輸入框
                        updateBarcodeDisplay(); // 更新清單
                    } else {
                        messageDiv.classList.add('bg-red-100', 'border-red-400', 'text-red-700');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    messageDiv.textContent = '發生錯誤，請檢查伺服器或網路連線 / An error occurred, please check server or network.';
                    messageDiv.classList.remove('hidden', 'bg-green-100', 'border-green-400', 'text-green-700');
                    messageDiv.classList.add('bg-red-100', 'border-red-400', 'text-red-700');
                });
            });

            // 移除您程式碼中關於 `get_default_quantity.php` 的 jQuery 部分，因為它與批次輸入邏輯不符。
            // 如果需要為每條條碼獲取數量，應在 PHP 後端處理，或採用更複雜的前端動態清單。
        });
    </script>

</body>
</html>