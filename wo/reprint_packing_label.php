<?php
/**
 * reprint_packing.php
 * 環境: PHP 8.2
 * 功能: Packing List 標籤補印介面
 * 說明: 掃描 PL 單號 -> 查詢資訊 -> 發送 ZPL 到印表機
 */
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Packing List / 裝箱標籤列印</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <style>
        .spinner {
            border: 3px solid rgba(0, 0, 0, 0.1);
            border-radius: 50%;
            border-top: 3px solid #4f46e5; /* Indigo-600 */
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
<body class="bg-indigo-50 min-h-screen p-4 md:p-8"> 
    
    <div class="max-w-xl mx-auto bg-white p-6 md:p-8 rounded-lg shadow-xl border-t-4 border-indigo-600">
        <div class="border-b pb-4 mb-6">
            <h1 class="text-3xl font-bold text-gray-800">
                BOX Label Print <br>
                <span class="text-xl text-indigo-600">裝箱單標籤列印</span>
            </h1>
            <p class="text-gray-500 text-sm mt-2">
                Scan Packing List No to reprint label.<br>
                掃描或輸入單號以補印標籤 (Zebra 105SL)
            </p>
        </div>

        <div id="message_area" class="mb-6 h-16"></div>

        <form id="reprintForm" class="space-y-6" onsubmit="return false;">
            <div>
                <label for="pl_input" class="block text-sm font-medium text-gray-700 mb-1">
                    Packing List No. / 裝箱單號
                </label>
                <input type="text" id="pl_input" required autofocus
                       class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-4 text-xl font-mono text-center border text-gray-900 placeholder-gray-300 uppercase"
                       placeholder="Scan Here (e.g. PL-20260120-0001)">
                <p class="text-xs text-gray-400 mt-2 text-center">Press ENTER to print / 按下 Enter 鍵直接列印</p>
            </div>

            <div class="pt-2">
                <button type="button" id="print_button" onclick="handleReprint()"
                        class="w-full flex justify-center items-center rounded-md border border-transparent shadow-sm px-4 py-3 bg-indigo-600 text-base font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition-colors duration-200">
                    <span>Print Label / 列印標籤</span>
                </button>
            </div>
        </form>
        
        <div class="mt-6 text-center">
            <a href="batch_packing.php" class="text-gray-500 hover:text-gray-800 text-sm underline">
                ← Back to Batch Packing / 返回打包作業
            </a>
        </div>
    </div>

    <script>
        // 監聽 Enter 鍵，方便掃描槍使用
        document.getElementById('pl_input').addEventListener('keypress', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                handleReprint();
            }
        });

        async function handleReprint() {
            const inputEl = document.getElementById('pl_input');
            const plNo = inputEl.value.trim(); // 保持原樣或依需求轉大寫

            if (!plNo) {
                showMsg('Please scan or enter a PL Number.', 'error');
                return;
            }

            setLoading(true);

            try {
                // 1. 呼叫 API 驗證單號並取得詳細資料 (Qty, Order No...)
                const verifyRes = await fetch('packing_reprint_api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ packing_list_no: plNo })
                });
                
                if(!verifyRes.ok) throw new Error("API Connection Error");
                const resData = await verifyRes.json();

                if (!resData.success) {
                    throw new Error(resData.message);
                }

                const data = resData.data; // 取得後端回傳的資料物件
                
                // 2. 產生 Packing List 專用 ZPL
                // 這裡設計了一個包含標題、條碼、工單號、數量、日期的標籤格式
                /*
                const zplContent = `
^XA
^FO20,20^GB760,1160,4^FS

^FO0,50
^FB800,1,0,C
^A0N,40,40^FDPACKING LIST^FS

^FO100,120^BCN,120,N,N,N
^FD${data.pl_no}^FS

^FO0,260
^FB800,1,0,C
^A0N,40,40^FD${data.pl_no}^FS

^FO50,350^A0N,35,35^FDWork Order: ${data.order_no}^FS
^FO50,400^A0N,35,35^FDQuantity:   ${data.qty} pcs^FS
^FO50,450^A0N,35,35^FDDate:       ${data.date}^FS
${data.project ? `^FO50,500^A0N,30,30^FDProject:    ${data.project}^FS` : ''}

^XZ`;
*/

                const zplContent = `
^XA
^BY2,2,70
^FO30,40^BCN,100,N,N,N
^FD${data.pl_no}^FS

^FO30,150
^FB410,1,0,C
^A0N,35,35^FD${data.pl_no}^FS
^XZ`;

                // 3. 發送至印表機 (共用現有的發送介面)
                const printRes = await fetch("send_zpl_to_printer.php", {
                    method: "POST",
                    body: zplContent,
                    headers: { "Content-Type": "text/plain" }
                });

                const printData = await printRes.json();

                if (printData.success) {
                    showMsg(`✅ Print Sent: ${data.pl_no}`, 'success');
                    inputEl.value = ''; // 清空輸入框
                    inputEl.focus();
                } else {
                    throw new Error(`Printer Error: ${printData.error || 'Connection Failed'}`);
                }

            } catch (error) {
                console.error(error);
                showMsg(`❌ ${error.message}`, 'error');
                inputEl.select(); 
            } finally {
                setLoading(false);
            }
        }

        function setLoading(isLoading) {
            const btn = document.getElementById('print_button');
            const input = document.getElementById('pl_input');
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
            
            if (type === 'success') {
                setTimeout(() => {
                    area.innerHTML = '';
                }, 3000);
            }
        }
    </script>
</body>
</html>