<?php
/**
 * steel_id_print.php
 * 環境: PHP 8.2.27, MariaDB 5.5.68
 * 功能: 浪板條碼列印介面 (雙語版) - 修正 SQL 適配新資料庫結構
 * 更新: 採用 ZPL 批次傳送模式，解決大量列印時的網路連線失敗問題
 */

// 導入資料庫連線
include '../batchapp/db.php';

// 初始化變數
$work_orders = [];
$error_msg = '';

try {
    // PHP 8.2 建議明確檢查連線物件
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection failed: " . ($conn->connect_error ?? 'Unknown error'));
    }

    // 查詢未完成的工單
    $sql = "SELECT w.id, w.order_no, w.plate_type, p.project_name, p.engineering_no
            FROM work_orders w
            LEFT JOIN projects p ON w.project_id = p.id
            WHERE w.status != 'Completed'
            ORDER BY w.order_no ASC";
            
    $result = $conn->query($sql);

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $work_orders[] = $row;
        }
        $result->free();
    } else {
        throw new Exception("SQL Error: " . $conn->error);
    }
} catch (Exception $e) {
    error_log("DB Error in steel_id_print.php: " . $e->getMessage());
    $error_msg = "Database connection error. Please contact administrator.";
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Steel ID Print / 浪板條碼列印</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <style>
        /* 簡單的加載動畫 */
        .spinner {
            border: 3px solid rgba(0, 0, 0, 0.1);
            border-radius: 50%;
            border-top: 3px solid #3498db;
            width: 20px;
            height: 20px;
            -webkit-animation: spin 1s linear infinite; /* Safari */
            animation: spin 1s linear infinite;
            display: inline-block;
            vertical-align: middle;
            margin-right: 8px;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body class="bg-gray-100 min-h-screen p-4 md:p-8">

    <div class="max-w-3xl mx-auto bg-white p-6 md:p-8 rounded-lg shadow-xl">
        <div class="border-b pb-4 mb-6">
            <h1 class="text-3xl font-bold text-gray-800">
                Steel ID Print / 浪板條碼列印
            </h1>
            <p class="text-gray-500 text-sm mt-2">
                System Environment: PHP 8.2 / MariaDB 5.5 <br>
                Printer: Zebra 105SL (Batch Mode Optimized)
            </p>
        </div>

        <div id="message_area" class="mb-6">
            <?php if ($error_msg): ?>
                <div class="p-4 bg-red-100 text-red-700 rounded-lg border border-red-200">
                    ❌ <?php echo htmlspecialchars($error_msg); ?>
                </div>
            <?php endif; ?>
        </div>

        <form id="printForm" class="space-y-6" onsubmit="return false;">
            <div>
                <label for="work_order_id" class="block text-sm font-medium text-gray-700 mb-1">
                    Select Work Order / 選擇工單 <span class="text-red-500">*</span>
                </label>
                <div class="relative">
                    <select id="work_order_id" required
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3 border text-gray-700 bg-white">
                        <option value="">-- Select an Order / 請選擇一個工單 --</option>
                        <?php foreach ($work_orders as $order): ?>
                            <?php 
                                // 組合顯示名稱: [工程編號] 工單號 (版型:XX) - 專案名稱
                                $eng_no = $order['engineering_no'] ? "[{$order['engineering_no']}] " : "";
                                $proj_name = $order['project_name'] ? " - {$order['project_name']}" : " - (No Project)";
                                $display_text = htmlspecialchars("{$eng_no}{$order['order_no']} (Type: {$order['plate_type']}){$proj_name}");
                            ?>
                            <option value="<?php echo $order['id']; ?>" 
                                    data-order-no="<?php echo htmlspecialchars($order['order_no']); ?>">
                                <?php echo $display_text; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label for="count" class="block text-sm font-medium text-gray-700 mb-1">
                    Quantity / 列印數量 <span class="text-red-500">*</span>
                </label>
                <input type="number" id="count" value="1" min="1" max="100" required
                       class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3 border text-gray-700"
                       placeholder="Ex: 10">
                <p class="text-xs text-gray-500 mt-1">Maximum 100 per batch / 每次最多 100 張</p>
            </div>

            <div class="pt-4">
                <button type="button" id="print_button" onclick="handlePrint()"
                        class="w-full flex justify-center items-center rounded-md border border-transparent shadow-sm px-4 py-3 bg-green-600 text-base font-medium text-white hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors duration-200">
                    <span>Generate & Print / 產生並列印</span>
                </button>
            </div>
        </form>

        <div class="mt-8 pt-6 border-t border-gray-200 text-sm text-gray-500">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                <span>Target Printer: <code class="bg-gray-100 px-1 rounded">192.168.1.152:9100</code> (Zebra 105SL)</span>
            </div>
            <div class="mt-1">
                ID Format: <code class="bg-gray-100 px-1 rounded">Z1P + YYMMDD + US + SEQ (0001)</code>
            </div>
        </div>
    </div>

    <script>
        /**
         * 處理列印的主要邏輯 (Batch Mode 修正版)
         */
        async function handlePrint() {
            // 1. 取得並驗證輸入
            const workOrderIdEl = document.getElementById('work_order_id');
            const countEl = document.getElementById('count');
            const msgArea = document.getElementById('message_area');
            const printButton = document.getElementById('print_button');

            const workOrderId = workOrderIdEl.value;
            const count = parseInt(countEl.value);
            // const selectedOption = workOrderIdEl.options[workOrderIdEl.selectedIndex];
            // const orderNo = selectedOption?.dataset.orderNo; // ZPL 目前未使用工單號，若需要可保留

            // 清除舊訊息 
            msgArea.innerHTML = ''; 

            // 驗證
            if (!workOrderId) {
                showError('Please select a work order. / 請選擇工單。');
                return;
            }
            if (!count || count <= 0) {
                showError('Please enter a valid quantity. / 請輸入有效數量。');
                return;
            }

            // 鎖定 UI
            setLoading(true);

            try {
                // 2. 呼叫後端 API 產生 ID (Database Transaction)
                const apiResponse = await fetch('steel_id_api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ 
                        action: 'generate', 
                        work_order_id: workOrderId, 
                        count: count 
                    })
                });

                if (!apiResponse.ok) {
                    throw new Error(`Server Error: ${apiResponse.status}`);
                }

                const result = await apiResponse.json();

                if (!result.success) {
                    throw new Error(result.message || 'Unknown API error');
                }

                const steelIds = result.steel_ids;

                // 3. 組合批次 ZPL 指令 (Batch Generation)
                // 將所有標籤的 ZPL 串接成一個大字串，一次發送
                let fullZplBatch = "";
                
                for (const steelId of steelIds) {
                    // 這裡重複每一張標籤的 ZPL 區塊
                    const zplChunk = `
^XA
^BY2,2,70
^FO40,40^BCN,100,N,N,N
^FD${steelId}^FS

^FO40,150
^FB410,1,0,C
^A0N,35,35^FD${steelId}^FS
^XZ`;
                    fullZplBatch += zplChunk;
                }

                // 4. 一次性發送至印表機
                const printSuccess = await sendBatchToPrinter(fullZplBatch);

                // 5. 顯示結果
                // 因為是批次傳送，如果成功就是全部成功，失敗就是網路層級失敗
                if (printSuccess) {
                    showSuccess(steelIds.length, 0, steelIds.length);
                } else {
                    // 標記全部失敗，提示檢查連線
                    showSuccess(0, steelIds.length, steelIds.length);
                }

            } catch (error) {
                console.error('Operation Failed:', error);
                showError(`Operation Failed / 操作失敗: ${error.message}`);
            } finally {
                setLoading(false);
            }
        }

        /**
         * 發送完整的 ZPL 批次字串到後端 PHP
         */
        async function sendBatchToPrinter(zplContent) {
            try {
                // 傳送大字串給 PHP，PHP 只需負責將內容轉發給 Printer IP
                const response = await fetch("send_zpl_to_printer.php", {
                    method: "POST",
                    body: zplContent,
                    headers: {
                        "Content-Type": "text/plain"
                    }
                });

                const res = await response.json();
                return res.success;

            } catch (e) {
                console.error("Print send error:", e);
                return false;
            }
        }

        /**
         * UI 輔助函式
         */
        function setLoading(isLoading) {
            const btn = document.getElementById('print_button');
            if (isLoading) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner"></span> Processing / 處理中...';
                btn.classList.add('opacity-75', 'cursor-not-allowed');
            } else {
                btn.disabled = false;
                btn.innerHTML = 'Generate & Print / 產生並列印';
                btn.classList.remove('opacity-75', 'cursor-not-allowed');
            }
        }

        function showError(msg) {
            const area = document.getElementById('message_area');
            area.innerHTML = `
                <div class="p-4 bg-red-100 text-red-700 rounded-lg border border-red-200 flex items-start">
                    <span class="mr-2">❌</span>
                    <span>${msg}</span>
                </div>`;
        }

        function showSuccess(success, fail, total) {
            const area = document.getElementById('message_area');
            let html = `
                <div class="p-4 bg-green-100 text-green-800 rounded-lg border border-green-200">
                    <div class="font-bold text-lg mb-1">✅ Process Completed / 處理完成</div>
                    <ul class="list-disc list-inside text-sm space-y-1">
                        <li>Generated IDs / 產生數量: <strong>${total}</strong></li>
                        <li>Sent to Printer / 傳送成功: <strong>${success}</strong></li>
                    </ul>
            `;
            
            if (fail > 0) {
                html += `
                    <div class="mt-2 text-red-600 text-sm font-bold">
                        ⚠️ Network Error: Failed to send data to printer. Please check printer IP connection.
                        <br>無法傳送至印表機，請檢查 192.168.1.152 連線。
                    </div>
                `;
            }

            html += `</div>`;
            area.innerHTML = html;
        }
    </script>
</body>
</html>