<?php
// -------------------------------------------------------------------------
// 每日交接本 (Daily Handover List) - 列表與追蹤版 (含富文本編輯器)
// 檔案位置: report/daily_handover.php
// -------------------------------------------------------------------------

// 預設日期區間：當月1號 ~ 今天
$startDate = isset($_GET['start']) ? $_GET['start'] : date('Y-m-01');
$endDate = isset($_GET['end']) ? $_GET['end'] : date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>交接事項紀錄看板</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <link href="../css/quill.snow.css" rel="stylesheet">
    <style>
        .modal { transition: opacity 0.25s ease; }
        body.modal-active { overflow-x: hidden; overflow-y: hidden !important; }
        
        /* 設定編輯器高度與樣式 */
        #editor-container {
            height: 350px;
            background-color: white;
            font-size: 16px;
        }
        #editor-container img { display: inline-block; }
        
        /* 限制表格內圖片大小，避免撐破版面 */
        .content-preview img {
            max-width: 100%;
            height: auto;
            max-height: 150px;
            border-radius: 4px;
            margin-top: 4px;
        }
    </style>
</head>
<body class="bg-gray-100 min-h-screen p-4 md:p-8 font-sans text-gray-800">

    <div class="max-w-6xl mx-auto">
        
        <div class="flex flex-col md:flex-row justify-between items-center mb-6 bg-white p-4 rounded-lg shadow-sm border border-gray-200">
            <div class="mb-4 md:mb-0">
                <h1 class="text-2xl font-bold text-gray-800 flex items-center">
                    <span class="text-indigo-600 mr-2">📝</span> 交接事項看板
                </h1>
                <p class="text-gray-500 text-sm mt-1">Daily Handover & Task Tracking</p>
            </div>
            
            <div class="flex flex-col md:flex-row items-end md:items-center gap-3 w-full md:w-auto">
                <div class="flex items-center gap-2">
                    <div class="flex flex-col">
                        <span class="text-xs text-gray-500">開始日期</span>
                        <input type="date" id="startDate" value="<?php echo $startDate; ?>" class="border-gray-300 border rounded px-2 py-1 text-sm focus:border-indigo-500 outline-none">
                    </div>
                    <span class="text-gray-400 mt-4">~</span>
                    <div class="flex flex-col">
                        <span class="text-xs text-gray-500">結束日期</span>
                        <input type="date" id="endDate" value="<?php echo $endDate; ?>" class="border-gray-300 border rounded px-2 py-1 text-sm focus:border-indigo-500 outline-none">
                    </div>
                </div>
                
                <button onclick="loadData()" class="bg-gray-700 hover:bg-gray-800 text-white px-4 py-2 rounded shadow flex items-center h-10 mt-4 md:mt-0 transition">
                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    查詢
                </button>

                <button onclick="openModal()" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded shadow flex items-center h-10 mt-4 md:mt-0 transition">
                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    新增交接
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white p-4 rounded-lg shadow border-l-4 border-gray-500">
                <div class="text-gray-500 text-sm font-bold uppercase">區間交接總數</div>
                <div class="text-3xl font-bold text-gray-800 mt-1" id="statTotal">0</div>
            </div>
            
            <div class="bg-white p-4 rounded-lg shadow border-l-4 border-red-500 relative overflow-hidden">
                <div class="text-red-500 text-sm font-bold uppercase">🔴 待追蹤 (Open)</div>
                <div class="text-3xl font-bold text-red-600 mt-1" id="statOpen">0</div>
            </div>

            <div class="bg-white p-4 rounded-lg shadow border-l-4 border-green-500">
                <div class="text-green-600 text-sm font-bold uppercase">🟢 已結案 (Closed)</div>
                <div class="text-3xl font-bold text-green-700 mt-1" id="statClosed">0</div>
            </div>

            <div class="bg-white p-4 rounded-lg shadow flex flex-col justify-center">
                <div class="flex justify-between items-end mb-1">
                    <span class="text-gray-500 text-sm font-bold">交接完成率</span>
                    <span class="text-2xl font-bold text-indigo-600" id="statRate">0%</span>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-2.5">
                    <div id="statBar" class="bg-indigo-600 h-2.5 rounded-full transition-all duration-500" style="width: 0%"></div>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow overflow-hidden">
            <table class="min-w-full leading-normal">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-200 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                        <th class="px-5 py-3 w-28">交接日期</th> 
                        <th class="px-5 py-3 w-24">班別</th>
                        <th class="px-5 py-3 w-28">類別</th>
                        <th class="px-5 py-3">交接內容說明</th>
                        <th class="px-5 py-3 w-32">狀態</th> 
                        <th class="px-5 py-3 w-24">填寫人</th>
                        <th class="px-5 py-3 w-24 text-center">操作</th>
                    </tr>
                </thead>
                <tbody id="logTableBody">
                    <tr><td colspan="7" class="px-5 py-8 text-center text-gray-500">載入中...</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div id="logModal" class="modal opacity-0 pointer-events-none fixed w-full h-full top-0 left-0 flex items-center justify-center z-50">
        <div class="modal-overlay absolute w-full h-full bg-gray-900 opacity-50"></div>
        <div class="modal-container bg-white w-11/12 md:max-w-3xl mx-auto rounded shadow-lg z-50 overflow-y-auto">
            <div class="flex justify-between items-center py-4 px-6 border-b">
                <p class="text-xl font-bold text-gray-800 flex items-center" id="modalTitle">
                    <span class="text-indigo-600 mr-2">📝</span> 新增交接紀錄
                </p>
                <div class="modal-close cursor-pointer p-2" onclick="closeModal()">
                    <svg class="fill-current text-gray-500 hover:text-gray-800" width="18" height="18" viewBox="0 0 18 18"><path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path></svg>
                </div>
            </div>
            <div class="px-6 py-4">
                <form id="logForm">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" id="inputId">
                    
                    <div class="flex flex-col md:flex-row gap-4 mb-4">
                        <div class="w-full md:w-1/2">
                            <label class="block text-gray-700 text-sm font-bold mb-2">交接日期</label>
                            <input type="date" name="report_date" id="inputLogDate" class="w-full border border-gray-300 rounded px-3 py-2 bg-white outline-none focus:border-indigo-500" required>
                        </div>
                        <div class="w-full md:w-1/2">
                            <label class="block text-gray-700 text-sm font-bold mb-2">班別</label>
                            <select name="shift_type" id="inputShift" class="w-full border border-gray-300 rounded px-3 py-2 text-gray-700 bg-white outline-none focus:border-indigo-500">
                                <option value="Day">早班 (Day)</option>
                                <option value="Night">晚班 (Night)</option>
                                <option value="All">全日 (All)</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-col md:flex-row gap-4 mb-4">
                        <div class="w-full md:w-1/2">
                            <label class="block text-gray-700 text-sm font-bold mb-2">事項類別</label>
                            <select name="category" id="inputCategory" class="w-full border border-gray-300 rounded px-3 py-2 text-gray-700 bg-white outline-none focus:border-indigo-500">
                                <option value="Task">📌 待辦事項 (Task)</option>
                                <option value="Issue">⚠️ 異常追蹤 (Issue)</option>
                                <option value="Notice">📢 宣導備忘 (Notice)</option>
                            </select>
                        </div>
                        <div class="w-full md:w-1/2">
                            <label class="block text-gray-700 text-sm font-bold mb-2">狀態</label>
                            <select name="status" id="inputStatus" class="w-full border border-gray-300 rounded px-3 py-2 text-gray-700 bg-white outline-none focus:border-indigo-500">
                                <option value="Open">🔴 未結案 (Open)</option>
                                <option value="Closed">🟢 已結案 (Closed)</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="block text-gray-700 text-sm font-bold mb-2">交接內容與說明</label>
                        <div id="editor-container"></div>
                    </div>

                    <div class="mb-2">
                        <label class="block text-gray-700 text-sm font-bold mb-2">填寫人員 (Reporter)</label>
                        <input type="text" name="author" id="inputAuthor" placeholder="請輸入姓名" class="w-full border border-gray-300 rounded px-3 py-2 outline-none focus:border-indigo-500">
                    </div>
                </form>
            </div>
            <div class="flex justify-end pt-2 pb-4 px-6 bg-gray-50 rounded-b">
                <button onclick="closeModal()" class="px-4 py-2 bg-gray-300 text-gray-700 font-medium rounded mr-2 hover:bg-gray-400 transition">取消</button>
                <button onclick="saveData()" id="saveBtn" class="px-6 py-2 bg-indigo-600 text-white font-medium rounded hover:bg-indigo-700 shadow transition flex items-center">儲存紀錄</button>
            </div>
        </div>
    </div>

    <script src="../js/quill.min.js"></script>
    <script src="../js/image-resize.min.js"></script>

    <script>
        // 初始化 Quill
        var quill = new Quill('#editor-container', {
            theme: 'snow',
            modules: {
                imageResize: { displaySize: true },
                toolbar: [
                    [{ 'header': [1, 2, 3, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ 'color': [] }, { 'background': [] }],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    [{ 'align': [] }],
                    ['link', 'image', 'video'],
                    ['clean']
                ]
            },
            placeholder: '請在此輸入交接內容，直接貼上截圖可縮放...'
        });

        document.addEventListener('DOMContentLoaded', loadData);
        const API_URL = 'handover_api.php';

        function loadData() {
            const start = document.getElementById('startDate').value;
            const end = document.getElementById('endDate').value;
            const tbody = document.getElementById('logTableBody');
            
            tbody.innerHTML = '<tr><td colspan="7" class="px-5 py-8 text-center text-gray-500">資料讀取中...</td></tr>';

            fetch(`${API_URL}?action=list&start=${start}&end=${end}`)
                .then(r => r.json())
                .then(res => {
                    if(res.status === 'success') {
                        renderTable(res.data);
                        calculateAndRenderStats(res.data);
                    } else {
                        tbody.innerHTML = `<tr><td colspan="7" class="px-5 py-4 text-center text-red-500">${res.message}</td></tr>`;
                    }
                })
                .catch(e => {
                    console.error(e);
                    tbody.innerHTML = '<tr><td colspan="7" class="px-5 py-4 text-center text-red-500">API 連線失敗</td></tr>';
                });
        }

        function calculateAndRenderStats(data) {
            const total = data.length;
            let openCount = 0; let closedCount = 0;

            data.forEach(row => {
                if (row.status === 'Open') openCount++;
                if (row.status === 'Closed') closedCount++;
            });

            document.getElementById("statTotal").innerText = total;
            document.getElementById("statOpen").innerText = openCount;
            document.getElementById("statClosed").innerText = closedCount;

            const rate = total === 0 ? 0 : Math.round((closedCount / total) * 100);
            document.getElementById("statRate").innerText = rate + "%";
            
            const bar = document.getElementById("statBar");
            bar.style.width = rate + "%";
            if(rate < 50) { bar.className = 'bg-red-500 h-2.5 rounded-full transition-all duration-500'; }
            else if(rate < 100) { bar.className = 'bg-blue-500 h-2.5 rounded-full transition-all duration-500'; }
            else { bar.className = 'bg-green-500 h-2.5 rounded-full transition-all duration-500'; }
        }

        function renderTable(data) {
            const tbody = document.getElementById('logTableBody');
            if (data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="px-5 py-8 text-center text-gray-400">區間內無交接紀錄</td></tr>';
                return;
            }

            let html = '';
            const shiftMap = { 'Day': '早班', 'Night': '晚班', 'All': '全日' };
            const categoryMap = {
                'Task': '<span class="text-blue-600 font-bold">📌 待辦</span>',
                'Issue': '<span class="text-red-600 font-bold">⚠️ 異常</span>',
                'Notice': '<span class="text-purple-600 font-bold">📢 宣導</span>'
            };

            data.forEach(row => {
                let statusClass = row.status === 'Open' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800';
                let statusText = row.status === 'Open' ? '待追蹤' : '已結案';
                
                // 處理引號避免 JSON 解析錯誤
                const safeRowJson = JSON.stringify(row).replace(/'/g, "&#39;").replace(/"/g, "&quot;");

                html += `
                    <tr class="bg-white border-b border-gray-100 hover:bg-indigo-50 transition">
                        <td class="px-5 py-4 text-sm font-bold text-gray-800">${row.report_date}</td>
                        <td class="px-5 py-4 text-sm font-medium text-gray-600">${shiftMap[row.shift_type] || row.shift_type}</td>
                        <td class="px-5 py-4 text-sm">${categoryMap[row.category] || row.category}</td>
                        <td class="px-5 py-4 text-sm text-gray-700 content-preview">${row.note_content}</td>
                        <td class="px-5 py-4 text-sm">
                            <span class="px-2 py-1 rounded-full text-xs font-semibold ${statusClass}">${statusText}</span>
                        </td>
                        <td class="px-5 py-4 text-sm text-gray-500">${row.author || '-'}</td>
                        <td class="px-5 py-4 text-sm text-center whitespace-nowrap">
                            <button onclick='editRow(${safeRowJson})' class="text-indigo-600 hover:text-indigo-900 mr-3 font-medium">編輯</button>
                            <button onclick="deleteRow(${row.id})" class="text-red-400 hover:text-red-700 font-medium">刪除</button>
                        </td>
                    </tr>
                `;
            });
            tbody.innerHTML = html;
        }

        const modal = document.querySelector('#logModal');
        
        function openModal(isEdit = false) {
            document.body.classList.add('modal-active');
            modal.classList.remove('opacity-0', 'pointer-events-none');
            
            if (!isEdit) {
                document.getElementById('logForm').reset();
                quill.setContents([]); 
                document.getElementById('modalTitle').innerHTML = '<span class="text-indigo-600 mr-2">📝</span> 新增交接紀錄';
                document.getElementById('inputId').value = '';
                document.getElementById('inputLogDate').value = new Date().toISOString().slice(0, 10);
            }
        }

        function closeModal() {
            document.body.classList.remove('modal-active');
            modal.classList.add('opacity-0', 'pointer-events-none');
        }

        function editRow(row) {
            openModal(true);
            document.getElementById('modalTitle').innerHTML = '<span class="text-indigo-600 mr-2">✏️</span> 編輯交接紀錄';
            document.getElementById('inputId').value = row.id;
            document.getElementById('inputLogDate').value = row.report_date;
            document.getElementById('inputShift').value = row.shift_type;
            document.getElementById('inputCategory').value = row.category;
            document.getElementById('inputStatus').value = row.status;
            document.getElementById('inputAuthor').value = row.author;
            quill.clipboard.dangerouslyPasteHTML(row.note_content || "");
        }

        function saveData() {
            const form = document.getElementById('logForm');
            const author = document.getElementById('inputAuthor').value.trim();
            const content = quill.root.innerHTML;

            if(quill.getText().trim().length === 0 && content.indexOf('<img') === -1) {
                alert("請填寫交接內容！"); return;
            }
            if(!author) {
                alert("請填寫填寫人員！"); return;
            }

            const formData = new FormData(form);
            formData.set('note_content', content);

            const btn = document.getElementById('saveBtn');
            btn.disabled = true; btn.innerText = '儲存中...';

            fetch(API_URL, { method: 'POST', body: formData })
            .then(r => r.json())
            .then(res => {
                if(res.status === 'success') {
                    closeModal(); loadData(); 
                } else { alert('儲存失敗: ' + res.message); }
            })
            .catch(e => { console.error(e); alert('連線錯誤'); })
            .finally(() => { btn.disabled = false; btn.innerText = '儲存紀錄'; });
        }

        function deleteRow(id) {
            if(!confirm('確定要刪除此筆交接紀錄嗎？')) return;
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);

            fetch(API_URL, { method: 'POST', body: formData })
            .then(r => r.json())
            .then(res => {
                if(res.status === 'success') loadData();
                else alert(res.message);
            })
            .catch(e => alert('連線錯誤'));
        }
    </script>
</body>
</html>