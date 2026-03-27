<?php
// 檔案位置: wo/import_steel.php
// 功能: AUO 資料匯入工具 (Tailwind 本地版)

// --- 1. 資料庫連線與處理 (AJAX Request) ---
if (isset($_POST['action']) && $_POST['action'] === 'import_data') {
    header('Content-Type: application/json');
    
    // 資料庫連線路徑 (請依實際狀況確認)
    $db_path = '../batchapp/db.php'; 
    if (file_exists($db_path)) {
        include $db_path;
    } else {
        // 備用連線
        $conn = new mysqli("localhost", "root", "", "your_database_name");
        if ($conn->connect_error) {
            echo json_encode(['status' => 'error', 'message' => '資料庫連線失敗']);
            exit;
        }
    }

    $inputData = json_decode($_POST['data'], true);
    $mapping = json_decode($_POST['mapping'], true);

    if (!$inputData || count($inputData) === 0) {
        echo json_encode(['status' => 'error', 'message' => '沒有收到有效的資料']);
        exit;
    }

    $successCount = 0;
    $errorCount = 0;
    $errors = [];

    foreach ($inputData as $index => $row) {
        $dbData = [];
        
        // 1. 標準對應
        foreach ($mapping as $excelHeader => $dbField) {
            if ($dbField && $dbField !== 'IGNORE' && isset($row[$excelHeader])) {
                $dbData[$dbField] = $row[$excelHeader];
            }
        }

        // 2. 特殊邏輯
        // Pallet No/Carton No
        if (isset($row['Pallet No/Carton No'])) {
            $val = $row['Pallet No/Carton No'];
            $dbData['carton no'] = $val;
            $dbData['shipping pallet no'] = $val;
        }

        // Pmax(W)
        if (isset($row['Pmax(W)'])) {
            $val = $row['Pmax(W)'];
            $dbData['actual watt'] = $val;
            $dbData['PMAX_VALUE'] = $val;
        }
        
        // 3. 系統欄位
        $dbData['lm time'] = date('Y-m-d H:i:s');
        $dbData['lm user'] = 'ImportTool';

        if (empty($dbData)) continue;

        // 4. 組合 SQL
        $cols = [];
        $vals = [];
        $types = "";
        $bindParams = [];

        foreach ($dbData as $col => $val) {
            $cols[] = "`" . $col . "`";
            $vals[] = "?";
            $types .= "s";
            $bindParams[] = $val;
        }

        $sql = "INSERT INTO `glass_info_f` (" . implode(", ", $cols) . ") VALUES (" . implode(", ", $vals) . ")";
        
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$bindParams);
            if ($stmt->execute()) {
                $successCount++;
            } else {
                $errorCount++;
                $errors[] = "Row " . ($index + 1) . ": " . $stmt->error;
            }
            $stmt->close();
        } else {
            $errorCount++;
            $errors[] = "Row " . ($index + 1) . ": SQL Prepare Failed - " . $conn->error;
        }
    }

    echo json_encode([
        'status' => 'success', 
        'message' => "匯入完成！成功: $successCount 筆，失敗: $errorCount 筆。",
        'errors' => $errors
    ]);
    exit;
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AUO 資料匯入 (Excel)</title>
    
    <script src="../js/tailwindcss.js"></script>
    <script src="../js/xlsx.full.min.js"></script>
    <style>
        /* 自定義 Loading 動畫 */
        .spinner {
            border: 4px solid rgba(0, 0, 0, 0.1);
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border-left-color: #3b82f6;
            animation: spin 1s linear infinite;
        }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    </style>
</head>
<body class="bg-gray-100 p-6 font-sans text-gray-800">

<div id="loadingOverlay" class="hidden fixed inset-0 bg-white bg-opacity-90 z-50 flex flex-col items-center justify-center">
    <div class="spinner mb-4"></div>
    <h4 class="text-xl font-semibold text-gray-700">資料匯入中，請稍候...</h4>
</div>

<div class="max-w-7xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <h2 class="text-2xl font-bold text-blue-600 flex items-center gap-2">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
            AUO 資料匯入工具
        </h2>
        <a href="coa_export.php" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded hover:bg-gray-50 transition">
            返回COA
        </a>
    </div>

    <div class="bg-white rounded-lg shadow-md mb-6 overflow-hidden">
        <div class="bg-blue-600 text-white px-6 py-3 font-semibold">
            1. 選擇 Excel 檔案 (.xlsx, .csv)
        </div>
        <div class="p-6">
            <div class="mb-4">
                <label for="fileInput" class="block text-sm font-medium text-gray-700 mb-2">
                    請上傳 AUO 格式檔案 (參考格式: AUO_COA.xlsx)
                </label>
                <input type="file" id="fileInput" accept=".xlsx, .xls, .csv" 
                    class="block w-full text-sm text-gray-500
                    file:mr-4 file:py-2 file:px-4
                    file:rounded-full file:border-0
                    file:text-sm file:font-semibold
                    file:bg-blue-50 file:text-blue-700
                    hover:file:bg-blue-100 cursor-pointer border border-gray-300 rounded-lg p-2
                "/>
            </div>
            <div class="bg-blue-50 border-l-4 border-blue-500 text-blue-700 p-4 text-sm rounded">
                <p><strong>提示：</strong> 系統將自動解析第一列作為標題。上傳後請先確認下方的「欄位對應」與「預覽資料」。</p>
            </div>
        </div>
    </div>

    <div id="mappingCard" class="bg-white rounded-lg shadow-md mb-6 overflow-hidden hidden">
        <div class="bg-yellow-500 text-white px-6 py-3 font-semibold">
            2. 確認欄位對應 (Mapping)
        </div>
        <div class="p-6">
            <p class="text-sm text-gray-500 mb-4">系統已根據您的需求預設對應欄位，如有變更請手動調整。若該 Excel 欄位不需要匯入，請設為 (忽略)。</p>
            <div class="overflow-x-auto border rounded-lg">
                <table class="min-w-full divide-y divide-gray-200" id="mappingTable">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-5/12">Excel 標題 (來源)</th>
                            <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-1/12">對應</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-6/12">資料庫欄位 (目標)</th>
                        </tr>
                    </thead>
                    <tbody id="mappingBody" class="bg-white divide-y divide-gray-200">
                        </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="previewCard" class="bg-white rounded-lg shadow-md mb-6 overflow-hidden hidden">
        <div class="bg-green-600 text-white px-6 py-3 font-semibold flex justify-between items-center">
            <span>3. 資料預覽 (前 5 筆)</span>
            <span id="rowCountBadge" class="bg-white text-green-800 text-xs px-2 py-1 rounded-full font-bold">共 0 筆</span>
        </div>
        <div class="p-6">
            <div class="overflow-x-auto mb-6 border rounded-lg max-h-96">
                <table class="min-w-full divide-y divide-gray-200 text-sm" id="previewTable">
                    </table>
            </div>
            
            <button type="button" id="btnImport" onclick="executeImport()" 
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-4 rounded-lg shadow transition duration-200 flex justify-center items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                確認無誤，開始匯入
            </button>
        </div>
    </div>
</div>

<script>
    let excelData = []; 
    let excelHeaders = []; 

    // 資料庫欄位定義
    const dbColumns = [
        { value: "IGNORE", text: "(忽略此欄位)" },
        { value: "brand", text: "Brand (品牌)" },
        { value: "model no", text: "model no (模組型號)" },
        { value: "shipping no", text: "shipping no (序號/Serial)" },
        { value: "ideal watt", text: "ideal watt (Power)" },
        { value: "VMP", text: "VMP (Vmpp)" },
        { value: "IMP", text: "IMP (Impp)" },
        { value: "VOC", text: "VOC (Voc)" },
        { value: "ICS", text: "ICS (Isc)" },
        { value: "FF", text: "FF (F.F.)" },
        { value: "container_no", text: "container_no (貨櫃號)" },
        { value: "bill_of_loading_no", text: "bill_of_loading_no (提單號)" },
        { value: "inv_no", text: "inv_no (發票號)" },
        { value: "glass id", text: "glass id" },
        { value: "wo type", text: "wo type" }
    ];

    // 預設對應規則
    const defaultMapping = {
        "Brand": "brand",
        "Model Name": "model no",
        "Serial No": "shipping no",
        "Power": "ideal watt",
        "Vmpp(V)": "VMP",
        "Impp(A)": "IMP",
        "Voc(V)": "VOC",
        "Isc(A)": "ICS",
        "F.F.": "FF",
        "Container No": "container_no",
        "Bill of loading no.": "bill_of_loading_no",
        "Inv no.": "inv_no",
        "Pallet No/Carton No": "IGNORE", 
        "Pmax(W)": "IGNORE"
    };

    document.getElementById('fileInput').addEventListener('change', handleFile, false);

    function handleFile(e) {
        const file = e.target.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = function(e) {
            const data = new Uint8Array(e.target.result);
            // 檢查 XLSX 是否已載入
            if (typeof XLSX === 'undefined') {
                alert('錯誤：找不到 xlsx.full.min.js，請確認檔案是否已放入 ../js/ 資料夾中。');
                return;
            }
            const workbook = XLSX.read(data, {type: 'array'});
            const firstSheetName = workbook.SheetNames[0];
            const worksheet = workbook.Sheets[firstSheetName];
            
            excelData = XLSX.utils.sheet_to_json(worksheet, {defval: ""});
            
            if (excelData.length > 0) {
                excelHeaders = Object.keys(excelData[0]);
                renderMappingTable(excelHeaders);
                renderPreviewTable(excelData.slice(0, 5));
                
                document.getElementById('rowCountBadge').innerText = `共 ${excelData.length} 筆`;
                document.getElementById('mappingCard').classList.remove('hidden');
                document.getElementById('previewCard').classList.remove('hidden');
            } else {
                alert("檔案內容為空或無法解析！");
            }
        };
        reader.readAsArrayBuffer(file);
    }

    function renderMappingTable(headers) {
        const tbody = document.getElementById('mappingBody');
        tbody.innerHTML = '';

        headers.forEach(header => {
            const tr = document.createElement('tr');
            
            // 1. Excel Header
            const tdExcel = document.createElement('td');
            tdExcel.textContent = header;
            tdExcel.className = 'px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900';
            
            // 2. Arrow
            const tdArrow = document.createElement('td');
            tdArrow.className = 'px-6 py-4 whitespace-nowrap text-center text-gray-400';
            tdArrow.innerHTML = '➔'; // 簡單符號

            // 3. DB Select
            const tdDb = document.createElement('td');
            tdDb.className = 'px-6 py-4 whitespace-nowrap text-sm text-gray-500';
            
            const select = document.createElement('select');
            select.className = 'mapping-select mt-1 block w-full pl-3 pr-10 py-2 text-base border-gray-300 focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm rounded-md border';
            select.dataset.excelHeader = header;

            dbColumns.forEach(col => {
                const option = document.createElement('option');
                option.value = col.value;
                option.text = col.text;
                select.appendChild(option);
            });

            if (defaultMapping[header]) {
                select.value = defaultMapping[header];
            } else if (header === 'Pallet No/Carton No') {
                const hint = document.createElement('div');
                hint.className = 'text-xs text-blue-500 mt-1';
                hint.innerText = '* 自動寫入 carton no 與 shipping pallet no';
                tdDb.appendChild(hint);
                select.value = "IGNORE";
                select.disabled = true;
                select.className += " bg-gray-100 cursor-not-allowed";
            } else if (header === 'Pmax(W)') {
                const hint = document.createElement('div');
                hint.className = 'text-xs text-blue-500 mt-1';
                hint.innerText = '* 自動寫入 actual watt 與 PMAX_VALUE';
                tdDb.appendChild(hint);
                select.value = "IGNORE";
                select.disabled = true;
                select.className += " bg-gray-100 cursor-not-allowed";
            }

            tdDb.prepend(select);

            tr.appendChild(tdExcel);
            tr.appendChild(tdArrow);
            tr.appendChild(tdDb);
            tbody.appendChild(tr);
        });
    }

    function renderPreviewTable(data) {
        const table = document.getElementById('previewTable');
        table.innerHTML = '';

        // Header
        const thead = document.createElement('thead');
        thead.className = 'bg-gray-50';
        const headerRow = document.createElement('tr');
        Object.keys(data[0]).forEach(key => {
            const th = document.createElement('th');
            th.textContent = key;
            th.className = 'px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider border-b';
            headerRow.appendChild(th);
        });
        thead.appendChild(headerRow);
        table.appendChild(thead);

        // Body
        const tbody = document.createElement('tbody');
        tbody.className = 'bg-white divide-y divide-gray-200';
        data.forEach(row => {
            const tr = document.createElement('tr');
            Object.values(row).forEach(val => {
                const td = document.createElement('td');
                td.textContent = val;
                td.className = 'px-3 py-2 whitespace-nowrap text-xs text-gray-700';
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
    }

    function executeImport() {
        if (!confirm('確定要匯入 ' + excelData.length + ' 筆資料嗎？')) return;

        const currentMapping = {};
        const selects = document.querySelectorAll('.mapping-select');
        selects.forEach(select => {
            if (!select.disabled) {
                currentMapping[select.dataset.excelHeader] = select.value;
            }
        });

        document.getElementById('loadingOverlay').classList.remove('hidden');

        const payload = new FormData();
        payload.append('action', 'import_data');
        payload.append('data', JSON.stringify(excelData));
        payload.append('mapping', JSON.stringify(currentMapping));

        // 修正：使用 window.location.href 避免 404
        fetch(window.location.href, {
            method: 'POST',
            body: payload
        })
        .then(response => response.json())
        .then(result => {
            document.getElementById('loadingOverlay').classList.add('hidden');
            if (result.status === 'success') {
                alert(result.message);
                location.reload();
            } else {
                alert('匯入失敗：' + result.message);
                console.error(result.errors);
            }
        })
        .catch(error => {
            document.getElementById('loadingOverlay').classList.add('hidden');
            alert('發生錯誤，請檢查 console log');
            console.error('Error:', error);
        });
    }
</script>
</body>
</html>