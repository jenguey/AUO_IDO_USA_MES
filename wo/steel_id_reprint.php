<?php
/**
 * steel_id_reprint.php
 * 環境: PHP 8.2.27
 * 功能: 浪板條碼重印/補印介面
 * 說明: 輸入或掃描舊條碼 -> 驗證 DB -> 發送 ZPL 到印表機
 */
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Steel ID Reprint / 條碼補印</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <style>
        .spinner {
            border: 3px solid rgba(0, 0, 0, 0.1);
            border-radius: 50%;
            border-top: 3px solid #3498db;
            width: 20px;
            height: 20px;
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
<body class="bg-yellow-50 min-h-screen p-4 md:p-8"> <div class="max-w-xl mx-auto bg-white p-6 md:p-8 rounded-lg shadow-xl border-t-4 border-yellow-500">
        <div class="border-b pb-4 mb-6">
            <h1 class="text-3xl font-bold text-gray-800">
                Reprint Interface <br>
                <span class="text-xl text-yellow-600">浪板條碼補印</span>
            </h1>
            <p class="text-gray-500 text-sm mt-2">
                Scan barcode or enter ID to reprint immediately.<br>
                掃描或輸入條碼以進行補印 (Zebra 105SL)
            </p>
        </div>

        <div id="message_area" class="mb-6 h-16"></div>

        <form id="reprintForm" class="space-y-6" onsubmit="return false;">
            <div>
                <label for="steel_id_input" class="block text-sm font-medium text-gray-700 mb-1">
                    Steel ID / 條碼編號
                </label>
                <input type="text" id="steel_id_input" required autofocus
                       class="block w-full rounded-md border-gray-300 shadow-sm focus:border-yellow-500 focus:ring-yellow-500 p-4 text-xl font-mono text-center border text-gray-900 placeholder-gray-300 uppercase"
                       placeholder="Scan Here (e.g. Z1P251205US0001)">
                <p class="text-xs text-gray-400 mt-2 text-center">Press ENTER to print / 按下 Enter 鍵直接列印</p>
            </div>

            <div class="pt-2">
                <button type="button" id="print_button" onclick="handleReprint()"
                        class="w-full flex justify-center items-center rounded-md border border-transparent shadow-sm px-4 py-3 bg-yellow-600 text-base font-medium text-white hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 transition-colors duration-200">
                    <span>Reprint Label / 補印標籤</span>
                </button>
            </div>
        </form>
        
        <div class="mt-6 text-center">
            <a href="steel_id_print.php" class="text-blue-600 hover:text-blue-800 text-sm underline">
                ← Back to Batch Print / 返回批次列印
            </a>
        </div>
    </div>

    <script>
        // 監聽 Enter 鍵，方便掃描槍使用
        document.getElementById('steel_id_input').addEventListener('keypress', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                handleReprint();
            }
        });

        async function handleReprint() {
            const inputEl = document.getElementById('steel_id_input');
            const steelId = inputEl.value.trim().toUpperCase(); // 轉大寫並去空白

            if (!steelId) {
                showMsg('Please scan or enter an ID. / 請輸入條碼', 'error');
                return;
            }

            setLoading(true);

            try {
                // 1. 驗證條碼是否存在 (呼叫新的 API)
                const verifyRes = await fetch('steel_reprint_api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ steel_id: steelId })
                });
                
                if(!verifyRes.ok) throw new Error("API Connection Error");
                const verifyData = await verifyRes.json();

                if (!verifyData.success) {
                    throw new Error(verifyData.message);
                }

                // 2. 驗證通過，產生 ZPL (與 steel_id_print.php 保持完全一致)
                const zplContent = `
^XA
^BY2,2,70
^FO40,40^BCN,100,N,N,N
^FD${steelId}^FS

^FO40,150
^FB410,1,0,C
^A0N,35,35^FD${steelId}^FS
^XZ`;

                // 3. 發送至印表機 (共用舊的發送介面)
                const printRes = await fetch("send_zpl_to_printer.php", {
                    method: "POST",
                    body: zplContent,
                    headers: { "Content-Type": "text/plain" }
                });

                const printData = await printRes.json();

                if (printData.success) {
                    showMsg(`✅ Print Sent: ${steelId}`, 'success');
                    inputEl.value = ''; // 清空輸入框以便下一次掃描
                    inputEl.focus();
                } else {
                    throw new Error(`Printer Error: ${printData.error || 'Connection Failed'}`);
                }

            } catch (error) {
                console.error(error);
                showMsg(`❌ ${error.message}`, 'error');
                inputEl.select(); // 選取文字方便重試
            } finally {
                setLoading(false);
            }
        }

        function setLoading(isLoading) {
            const btn = document.getElementById('print_button');
            const input = document.getElementById('steel_id_input');
            if (isLoading) {
                btn.disabled = true;
                input.disabled = true;
                btn.innerHTML = '<span class="spinner"></span> Printing...';
                btn.classList.add('opacity-75');
            } else {
                btn.disabled = false;
                input.disabled = false;
                btn.innerHTML = 'Reprint Label / 補印標籤';
                btn.classList.remove('opacity-75');
                // 保持焦點在輸入框
                if (!input.value) input.focus(); 
            }
        }

        function showMsg(msg, type) {
            const area = document.getElementById('message_area');
            const colorClass = type === 'success' ? 'bg-green-100 text-green-800 border-green-200' : 'bg-red-100 text-red-800 border-red-200';
            
            area.innerHTML = `
                <div class="p-3 rounded-lg border ${colorClass} flex items-center justify-center font-bold shadow-sm transition-all duration-300">
                    ${msg}
                </div>`;
            
            // 3秒後自動消失成功訊息，保留錯誤訊息
            if (type === 'success') {
                setTimeout(() => {
                    area.innerHTML = '';
                }, 3000);
            }
        }
    </script>
</body>
</html>