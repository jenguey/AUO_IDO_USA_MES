<?php
// 檔案位置: report/machine_log_list.php
// 功能: 機況紀錄列表介面 (含區間查詢與統計、專案追蹤)

// 預設日期區間：當月1號 ~ 今天
$startDate = isset($_GET['start']) ? $_GET['start'] : date('Y-m-01');
$endDate = isset($_GET['end']) ? $_GET['end'] : date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>機況紀錄與統計看板</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <script src="../js/tailwindcss.js"></script>
    <style>
        .modal { transition: opacity 0.25s ease; }
        body.modal-active { overflow-x: hidden; overflow-y: hidden !important; }
    </style>
</head>
<body class="bg-gray-100 min-h-screen p-4 md:p-8 font-sans text-gray-800">

    <div class="max-w-6xl mx-auto">
        
        <div class="flex flex-col md:flex-row justify-between items-center mb-6 bg-white p-4 rounded-lg shadow-sm border border-gray-200">
            <div class="mb-4 md:mb-0">
                <h1 class="text-2xl font-bold text-gray-800 flex items-center">
                    <span class="text-blue-600 mr-2">📊</span> 機況紀錄看板
                </h1>
                <p class="text-gray-500 text-sm mt-1">Machine Status Log & Statistics</p>
            </div>
            
            <div class="flex flex-col md:flex-row items-end md:items-center gap-3 w-full md:w-auto">
                <div class="flex items-center gap-2">
                    <div class="flex flex-col">
                        <span class="text-xs text-gray-500">開始日期</span>
                        <input type="date" id="startDate" value="<?php echo $startDate; ?>" 
                               class="border-gray-300 border rounded px-2 py-1 text-sm focus:border-blue-500">
                    </div>
                    <span class="text-gray-400 mt-4">~</span>
                    <div class="flex flex-col">
                        <span class="text-xs text-gray-500">結束日期</span>
                        <input type="date" id="endDate" value="<?php echo $endDate; ?>" 
                               class="border-gray-300 border rounded px-2 py-1 text-sm focus:border-blue-500">
                    </div>
                </div>
                
                <button onclick="loadData()" class="bg-gray-700 hover:bg-gray-800 text-white px-4 py-2 rounded shadow flex items-center h-10 mt-4 md:mt-0">
                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    查詢
                </button>

                <button onclick="openModal()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded shadow flex items-center h-10 mt-4 md:mt-0 transition">
                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    新增
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-4">
            <div class="bg-white p-4 rounded-lg shadow border-l-4 border-gray-500">
                <div class="text-gray-500 text-sm font-bold uppercase">區間總件數</div>
                <div class="text-3xl font-bold text-gray-800 mt-1" id="statTotal">0</div>
            </div>
            
            <div class="bg-white p-4 rounded-lg shadow border-l-4 border-red-500 relative overflow-hidden">
                <div class="text-red-500 text-sm font-bold uppercase">🔴 未結案 (Open)</div>
                <div class="text-3xl font-bold text-red-600 mt-1" id="statOpen">0</div>
                <div class="absolute right-2 top-2 opacity-10">
                    <svg class="w-16 h-16 text-red-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path></svg>
                </div>
            </div>

            <div class="bg-white p-4 rounded-lg shadow border-l-4 border-green-500">
                <div class="text-green-600 text-sm font-bold uppercase">🟢 一般結案 (Closed)</div>
                <div class="text-3xl font-bold text-green-700 mt-1" id="statClosed">0</div>
            </div>

            <div class="bg-white p-4 rounded-lg shadow flex flex-col justify-center">
                <div class="flex justify-between items-end mb-1">
                    <span class="text-gray-500 text-sm font-bold">一般結案率</span>
                    <span class="text-2xl font-bold text-blue-600" id="statRate">0%</span>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-2.5">
                    <div id="statBar" class="bg-blue-600 h-2.5 rounded-full transition-all duration-500" style="width: 0%"></div>
                </div>
                <p class="text-xs text-gray-400 mt-2 text-right">目標: 100%</p>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white p-4 rounded-lg shadow border-l-4 border-purple-500">
                <div class="text-purple-600 text-sm font-bold uppercase">➡️ 轉專案 (To Project)</div>
                <div class="text-3xl font-bold text-purple-700 mt-1" id="statToProject">0</div>
            </div>

            <div class="bg-white p-4 rounded-lg shadow border-l-4 border-teal-500">
                <div class="text-teal-600 text-sm font-bold uppercase">☑️ 專案結案 (Prj Closed)</div>
                <div class="text-3xl font-bold text-teal-700 mt-1" id="statProjectClosed">0</div>
            </div>

            <div class="bg-white p-4 rounded-lg shadow flex flex-col justify-center">
                <div class="flex justify-between items-end mb-1">
                    <span class="text-gray-500 text-sm font-bold">專案完成率</span>
                    <span class="text-2xl font-bold text-indigo-600" id="statProjectRate">0%</span>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-2.5">
                    <div id="statProjectBar" class="bg-indigo-600 h-2.5 rounded-full transition-all duration-500" style="width: 0%"></div>
                </div>
                <p class="text-xs text-gray-400 mt-2 text-right">公式: 專案結案 / (轉專案 + 專案結案)</p>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow overflow-hidden">
            <table class="min-w-full leading-normal">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-200 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                        <th class="px-5 py-3 w-28">日期/時間</th> <th class="px-5 py-3 w-32">機台</th>
                        <th class="px-5 py-3 w-24">類型</th>
                        <th class="px-5 py-3">狀況描述</th>
                        <th class="px-5 py-3 w-32">狀態</th> <th class="px-5 py-3 w-24">人員</th>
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
        <div class="modal-container bg-white w-11/12 md:max-w-md mx-auto rounded shadow-lg z-50 overflow-y-auto">
            <div class="flex justify-between items-center py-4 px-6 border-b">
                <p class="text-xl font-bold text-gray-800" id="modalTitle">新增機況紀錄</p>
                <div class="modal-close cursor-pointer z-50" onclick="closeModal()">
                    <svg class="fill-current text-black" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18"><path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path></svg>
                </div>
            </div>
            <div class="px-6 py-4">
                <form id="logForm">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" id="inputId">
                    <div class="mb-4">
                        <label class="block text-gray-700 text-sm font-bold mb-2">發生日期 (Date)</label>
                        <input type="date" name="log_date" id="inputLogDate" class="w-full border rounded px-3 py-2 bg-white" required>
                    </div>

                    <div class="mb-4">
                        <label class="block text-gray-700 text-sm font-bold mb-2">機台 (Equipment)</label>
                        <select name="eqp_id" id="inputEqp" class="w-full border rounded px-3 py-2 text-gray-700 bg-white">
                            <option value="Z1PMASM001">Z1PMASM001 (組裝)</option>
                            <option value="Z1PMCLH001">Z1PMCLH001 (鉚合)</option>
                            <option value="Other">Other (其他)</option>
                        </select>
                    </div>
                    <div class="flex gap-4 mb-4">
                        <div class="w-1/2">
                            <label class="block text-gray-700 text-sm font-bold mb-2">類型</label>
                            <select name="issue_type" id="inputType" class="w-full border rounded px-3 py-2 text-gray-700 bg-white">
                                <option value="Fault">🔴 故障 (Fault)</option>
                                <option value="Maint">🔧 保養 (Maint)</option>
                                <option value="Material">📦 待料 (Material)</option>
                                <option value="Other">⚪ 其他 (Other)</option>
                            </select>
                        </div>
                        <div class="w-1/2">
                            <label class="block text-gray-700 text-sm font-bold mb-2">狀態</label>
                            <select name="status" id="inputStatus" class="w-full border rounded px-3 py-2 text-gray-700 bg-white">
                                <option value="Open">未結案 (Open)</option>
                                <option value="Closed">已結案 (Closed)</option>
                                <option value="ToProject">➡️ 轉專案 (To Project)</option>
                                <option value="ProjectClosed">☑️ 專案結案 (Prj Closed)</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex gap-4 mb-4">
                        <div class="w-1/2">
                            <label class="block text-gray-700 text-sm font-bold mb-2">開始時間</label>
                            <input type="time" name="start_time" id="inputStart" class="w-full border rounded px-3 py-2">
                        </div>
                        <div class="w-1/2">
                            <label class="block text-gray-700 text-sm font-bold mb-2">結束時間</label>
                            <input type="time" name="end_time" id="inputEnd" class="w-full border rounded px-3 py-2">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="block text-gray-700 text-sm font-bold mb-2">狀況描述</label>
                        <textarea name="description" id="inputDesc" rows="3" class="w-full border rounded px-3 py-2 resize-none"></textarea>
                    </div>
                    <div class="mb-2">
                        <label class="block text-gray-700 text-sm font-bold mb-2">填寫人員</label>
                        <input type="text" name="reporter" id="inputReporter" class="w-full border rounded px-3 py-2">
                    </div>
                </form>
            </div>
            <div class="flex justify-end pt-2 pb-4 px-6 bg-gray-50 rounded-b">
                <button onclick="closeModal()" class="px-4 py-2 bg-gray-300 text-gray-700 rounded mr-2 hover:bg-gray-400">取消</button>
                <button onclick="saveData()" class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700 shadow">儲存</button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', loadData);

        // API 變數
        const API_URL = 'machine_log_api.php';

        function loadData() {
            const start = document.getElementById('startDate').value;
            const end = document.getElementById('endDate').value;
            const tbody = document.getElementById('logTableBody');
            
            tbody.innerHTML = '<tr><td colspan="7" class="px-5 py-8 text-center text-gray-500"><div class="animate-pulse">資料讀取中...</div></td></tr>';

            fetch(`${API_URL}?action=list&start=${start}&end=${end}`)
                .then(r => r.json())
                .then(res => {
                    if(res.status === 'success') {
                        renderTable(res.data);
                        calculateAndRenderStats(res.data);
                    } else {
                        tbody.innerHTML = `<tr><td colspan="7" class="px-5 py-4 text-center text-red-500">${res.message}</td></tr>`;
                        resetStats();
                    }
                })
                .catch(e => {
                    console.error(e);
                    tbody.innerHTML = '<tr><td colspan="7" class="px-5 py-4 text-center text-red-500">連線錯誤</td></tr>';
                    resetStats();
                });
        }

        // 計算並顯示統計數據 (含專案)
        function calculateAndRenderStats(data) {
            const total = data.length;
            let openCount = 0;
            let closedCount = 0;
            let toProjectCount = 0;
            let projectClosedCount = 0;

            data.forEach(row => {
                if (row.status === 'Open') openCount++;
                if (row.status === 'Closed') closedCount++;
                if (row.status === 'ToProject') toProjectCount++;
                if (row.status === 'ProjectClosed') projectClosedCount++;
            });

            // 更新第一排數據 (一般)
            animateValue("statTotal", parseInt(document.getElementById("statTotal").innerText), total, 500);
            animateValue("statOpen", parseInt(document.getElementById("statOpen").innerText), openCount, 500);
            animateValue("statClosed", parseInt(document.getElementById("statClosed").innerText), closedCount, 500);

            // 更新第二排數據 (專案)
            animateValue("statToProject", parseInt(document.getElementById("statToProject").innerText), toProjectCount, 500);
            animateValue("statProjectClosed", parseInt(document.getElementById("statProjectClosed").innerText), projectClosedCount, 500);

            // 計算一般結案率 (已結案 / 總件數)
            const rate = total === 0 ? 0 : Math.round((closedCount / total) * 100);
            document.getElementById("statRate").innerText = rate + "%";
            const bar = document.getElementById("statBar");
            bar.style.width = rate + "%";
            
            if(rate < 50) { bar.className = 'bg-red-500 h-2.5 rounded-full transition-all duration-500'; }
            else if(rate < 80) { bar.className = 'bg-blue-600 h-2.5 rounded-full transition-all duration-500'; }
            else { bar.className = 'bg-green-500 h-2.5 rounded-full transition-all duration-500'; }

            // 計算專案完成率 (專案結案 / (轉專案 + 專案結案))
            const projectTotalBase = toProjectCount + projectClosedCount;
            const projectRate = projectTotalBase === 0 ? 0 : Math.round((projectClosedCount / projectTotalBase) * 100);

            document.getElementById("statProjectRate").innerText = projectRate + "%";
            const prjBar = document.getElementById("statProjectBar");
            prjBar.style.width = projectRate + "%";
            
            // 專案完成率顏色 (使用 Indigo 色系)
            if(projectRate < 50) { prjBar.className = 'bg-pink-500 h-2.5 rounded-full transition-all duration-500'; }
            else if(projectRate < 100) { prjBar.className = 'bg-indigo-500 h-2.5 rounded-full transition-all duration-500'; }
            else { prjBar.className = 'bg-teal-500 h-2.5 rounded-full transition-all duration-500'; }
        }

        function resetStats() {
            ["statTotal", "statOpen", "statClosed", "statToProject", "statProjectClosed"].forEach(id => {
                if(document.getElementById(id)) document.getElementById(id).innerText = '0';
            });
            document.getElementById("statRate").innerText = '0%';
            document.getElementById("statBar").style.width = '0%';
            document.getElementById("statProjectRate").innerText = '0%';
            document.getElementById("statProjectBar").style.width = '0%';
        }

        function animateValue(id, start, end, duration) {
            if (start === end) return;
            // 如果找不到元素則跳過
            const obj = document.getElementById(id);
            if (!obj) return;
            
            const range = end - start;
            let current = start;
            const increment = end > start ? 1 : -1;
            const stepTime = Math.abs(Math.floor(duration / range));
            
            const timer = setInterval(function() {
                current += increment;
                obj.innerHTML = current;
                if (current == end) {
                    clearInterval(timer);
                }
            }, Math.min(stepTime, 50));
        }

        function renderTable(data) {
            const tbody = document.getElementById('logTableBody');
            if (data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="px-5 py-8 text-center text-gray-400">區間內無資料，請調整日期或點擊「新增」</td></tr>';
                return;
            }

            let html = '';
            data.forEach(row => {
                let statusClass = '';
                let statusText = '';
                
                // 根據狀態設定樣式
                switch(row.status) {
                    case 'Open':
                        statusClass = 'bg-red-100 text-red-800 border border-red-200';
                        statusText = '未結案';
                        break;
                    case 'Closed':
                        statusClass = 'bg-green-100 text-green-800 border border-green-200';
                        statusText = '已結案';
                        break;
                    case 'ToProject':
                        statusClass = 'bg-purple-100 text-purple-800 border border-purple-200';
                        statusText = '轉專案';
                        break;
                    case 'ProjectClosed':
                        statusClass = 'bg-teal-100 text-teal-800 border border-teal-200';
                        statusText = '專案結案';
                        break;
                    default:
                        statusClass = 'bg-gray-100 text-gray-800';
                        statusText = row.status;
                }
                
                const typeMap = {
                    'Fault': '<span class="text-red-600 font-bold flex items-center"><span class="w-2 h-2 rounded-full bg-red-600 mr-1"></span>故障</span>',
                    'Maint': '<span class="text-blue-600 font-medium">保養</span>',
                    'Material': '<span class="text-yellow-600 font-medium">待料</span>',
                    'Other': '<span class="text-gray-500">其他</span>'
                };

                // 防止 JSON 轉換時單引號報錯
                const rowJson = JSON.stringify(row).replace(/'/g, "&#39;");

                html += `
                    <tr class="bg-white border-b border-gray-100 hover:bg-blue-50 transition duration-150">
                        <td class="px-5 py-4 text-sm whitespace-nowrap">
                            <div class="font-bold text-gray-800">${row.log_date}</div> 
                            <div class="text-xs text-gray-500 mt-1 font-mono">${row.start_time.substr(0,5)} ${row.end_time ? '~ '+row.end_time.substr(0,5) : ''}</div>
                        </td>
                        <td class="px-5 py-4 text-sm font-medium text-blue-900">${row.eqp_id}</td>
                        <td class="px-5 py-4 text-sm">${typeMap[row.issue_type] || row.issue_type}</td>
                        <td class="px-5 py-4 text-sm text-gray-700 break-words max-w-md">${row.description}</td>
                        <td class="px-5 py-4 text-sm">
                            <span class="px-2 py-1 rounded-full text-xs font-semibold ${statusClass}">${statusText}</span>
                        </td>
                        <td class="px-5 py-4 text-sm text-gray-500">${row.reporter || '-'}</td>
                        <td class="px-5 py-4 text-sm text-center whitespace-nowrap">
                            <button onclick='editRow(${rowJson})' class="text-blue-600 hover:text-blue-900 mr-3 font-medium transition">編輯</button>
                            <button onclick="deleteRow(${row.id})" class="text-red-400 hover:text-red-700 font-medium transition">刪除</button>
                        </td>
                    </tr>
                `;
            });
            tbody.innerHTML = html;
        }

        // --- Modal Control ---
        const modal = document.querySelector('#logModal');
        
        function openModal(isEdit = false) {
            document.body.classList.add('modal-active');
            modal.classList.remove('opacity-0', 'pointer-events-none');
            
            if (!isEdit) {
                document.getElementById('logForm').reset();
                document.getElementById('modalTitle').innerText = '新增機況紀錄';
                document.getElementById('inputId').value = '';
                document.getElementById('inputLogDate').value = new Date().toISOString().slice(0, 10);
                
                const now = new Date();
                const timeString = now.toTimeString().substr(0,5);
                document.getElementById('inputStart').value = timeString;
            }
        }

        function closeModal() {
            document.body.classList.remove('modal-active');
            modal.classList.add('opacity-0', 'pointer-events-none');
        }

        function editRow(row) {
            openModal(true);
            document.getElementById('modalTitle').innerText = '編輯紀錄';
            document.getElementById('inputId').value = row.id;
            document.getElementById('inputLogDate').value = row.log_date;
            document.getElementById('inputEqp').value = row.eqp_id;
            document.getElementById('inputType').value = row.issue_type;
            
            // 下拉選單會自動匹配 ToProject 或 ProjectClosed
            document.getElementById('inputStatus').value = row.status;
            
            document.getElementById('inputStart').value = row.start_time.substr(0,5);
            document.getElementById('inputEnd').value = row.end_time ? row.end_time.substr(0,5) : '';
            document.getElementById('inputDesc').value = row.description;
            document.getElementById('inputReporter').value = row.reporter;
        }

        function saveData() {
            const form = document.getElementById('logForm');
            const formData = new FormData(form);

            fetch(API_URL, {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(res => {
                if(res.status === 'success') {
                    closeModal();
                    loadData(); 
                } else {
                    alert('儲存失敗: ' + res.message);
                }
            })
            .catch(e => alert('連線錯誤'));
        }

        function deleteRow(id) {
            if(!confirm('確定要刪除此筆紀錄嗎？')) return;

            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);

            fetch(API_URL, { method: 'POST', body: formData })
            .then(r => r.json())
            .then(res => {
                if(res.status === 'success') loadData();
                else alert(res.message);
            });
        }
    </script>
</body>
</html>