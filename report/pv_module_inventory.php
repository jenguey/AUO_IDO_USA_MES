<?php
// 檔案: unified_dashboard.php (物料庫存一頁式看板 - 炫技暗黑細項盤點版)

// 1. 修正資料庫路徑 (依據您的環境調整)
include '../batchapp/db.php'; 

// 檢查資料庫連線
if (!isset($conn) || $conn->connect_error) {
    die("<p style='color:red; text-align:center; mt-8 font-bold'>錯誤: 資料庫連線失敗 | Database connection failed. 請檢查 db.php 路徑。</p>");
}
$conn->set_charset("utf8");

// 預設庫存類型
$stockType = 'STOCK';
$mtrlType = $_POST['mtrl_type'] ?? '';
$vendor = $_POST['vendor'] ?? '';

$results = [];

// =====================================================================
// A. 預先抓取「材料類型」與「廠商」供下拉選單使用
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
// B. 執行主要庫存查詢 (使用您提供的標準大項 SQL)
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

// =====================================================================
// C. 預先抓取所有「在庫細項」，以便在畫面上直接展開
// =====================================================================
$details_map = [];
$total_barcodes = 0;
try {
    // 抓取尚未使用的細項
    $d_sql = "SELECT Mtrl_name, Mtrl_barcode, Total_qty, Product_date, use_date 
              FROM h_dax_mtrl_issue 
              WHERE is_used = 'N' 
              ORDER BY use_date ASC";
    $d_stmt = $conn->query($d_sql);
    if ($d_stmt) {
        while ($d_row = $d_stmt->fetch_assoc()) {
            $m_name = $d_row['Mtrl_name'];
            if (!isset($details_map[$m_name])) {
                $details_map[$m_name] = [];
            }
            $details_map[$m_name][] = $d_row;
            $total_barcodes++;
        }
    }
} catch(Exception $e) {
    // 忽略細項查詢錯誤，避免破壞主畫面
}

// =====================================================================
// D. 處理 CSV 匯出請求 (匯出包含細項的清單)
// =====================================================================
if (isset($_POST['action']) && $_POST['action'] === 'export') {
    ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Material_Inventory_Detail_' . date('Ymd_His') . '.csv');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM
    fputcsv($output, ['材料類型', '廠商', '材料名稱', '規格', '大項總數量', '物料條碼 (Barcode)', '單捲數量', '生產日期', '有效日期']);

    foreach ($results as $row) {
        $name = $row['mtrl_name'];
        $items = $details_map[$name] ?? [];
        if (count($items) > 0) {
            foreach ($items as $item) {
                fputcsv($output, [
                    $row['b_mtrl_type'], $row['vendor'], $name, $row['spec1'], $row['qty'],
                    $item['Mtrl_barcode'], $item['Total_qty'], $item['Product_date'], $item['use_date']
                ]);
            }
        } else {
            // 若無細項，至少匯出大項資料
            fputcsv($output, [
                $row['b_mtrl_type'], $row['vendor'], $name, $row['spec1'], $row['qty'],
                '無細項庫存', '', '', $row['real_limit_date']
            ]);
        }
    }
    fclose($output);
    exit;
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Material Smart Inventory</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"/>
    <style>
        body { background-color: #0f172a; color: #e2e8f0; overflow-x: hidden; }
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #3b82f6; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #60a5fa; }

        .bg-glow {
            position: fixed; top: -50%; left: -50%; width: 200%; height: 200%;
            background: radial-gradient(circle, rgba(59,130,246,0.15) 0%, rgba(15,23,42,0) 50%);
            z-index: -1; animation: rotateGlow 20s linear infinite; pointer-events: none;
        }
        @keyframes rotateGlow { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }

        /* 卡片與展開特效 */
        .material-card { transition: all 0.3s ease; }
        .material-card:hover { border-color: #3b82f6; box-shadow: 0 4px 20px -5px rgba(59, 130, 246, 0.3); }
        .detail-row { max-height: 0; opacity: 0; overflow: hidden; transition: all 0.5s ease-in-out; }
        /* 預設直接將細項展開，拒絕 Modal! */
        .detail-row.expanded { max-height: 5000px; opacity: 1; padding-top: 1rem; padding-bottom: 1rem; }

        /* 條碼被盤點確認後的狀態 (綠光特效) */
        .barcode-checked { background-color: rgba(16, 185, 129, 0.15) !important; border-left: 4px solid #10b981 !important; }
        .barcode-checked .check-box { border-color: #10b981 !important; background-color: #10b981 !important; }
        .barcode-checked .check-icon { opacity: 1 !important; }
        .barcode-checked .barcode-text { color: #34d399 !important; text-decoration: line-through; opacity: 0.8; }

        .btn-pulse { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.7); animation: pulse 2s infinite; }
        @keyframes pulse { 0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 10px rgba(59, 130, 246, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(59, 130, 246, 0); }
        }
        .hidden-item { display: none !important; }
        .barcode-row { border-left: 4px solid transparent; transition: all 0.2s; }
        .barcode-row:hover { background-color: rgba(59, 130, 246, 0.1); border-left-color: #3b82f6; }
    </style>
</head>
<body class="antialiased font-sans">
    <div class="bg-glow"></div>

    <div class="max-w-[1600px] mx-auto p-4 md:p-8 relative z-10">
        <header class="flex flex-col md:flex-row justify-between items-center mb-8 animate__animated animate__fadeInDown">
            <div>
                <h1 class="text-4xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-blue-400 to-indigo-400 mb-2 drop-shadow-lg tracking-wider">
                    <span class="text-white">Material</span> Smart Inventory
                </h1>
                <p class="text-blue-300 font-medium">物料條碼即時盤點 (By Barcode 詳細展開版)</p>
            </div>
            
            <div class="mt-6 md:mt-0 flex gap-4">
                <div class="bg-slate-800 border border-slate-700 rounded-xl px-6 py-3 shadow-inner text-center">
                    <div class="text-slate-400 text-xs uppercase tracking-widest mb-1">Total Materials</div>
                    <div class="text-3xl font-bold text-white"><?php echo count($results); ?> <span class="text-sm font-normal text-slate-500">項</span></div>
                </div>
                <div class="bg-slate-800 border border-slate-700 rounded-xl px-6 py-3 shadow-inner text-center">
                    <div class="text-slate-400 text-xs uppercase tracking-widest mb-1">Total Barcodes</div>
                    <div class="text-3xl font-bold text-emerald-400"><?php echo $total_barcodes; ?> <span class="text-sm font-normal text-slate-500">卷/箱</span></div>
                </div>
            </div>
        </header>

        <div class="bg-slate-800/80 backdrop-blur-md p-6 rounded-2xl border border-slate-700 shadow-xl mb-8 animate__animated animate__fadeInUp sticky top-4 z-50">
            <form id="queryForm" action="" method="post" class="flex flex-col md:flex-row items-end gap-6 w-full">
                <input type="hidden" name="action" id="formAction" value="">
                
                <div class="flex gap-4 w-full md:w-auto">
                    <div class="w-40">
                        <label class="block text-sm font-medium text-slate-400 mb-2">材料類型 (Type)</label>
                        <select name="mtrl_type" id="mtrl_type" onchange="submitForm('filter')" class="w-full bg-slate-900 border border-slate-600 text-white rounded-xl px-4 py-3 focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                            <option value="">-- 全部 --</option>
                            <?php foreach($all_mtrl_types as $type): ?>
                                <option value="<?php echo htmlspecialchars($type); ?>" <?php echo ($mtrlType === $type) ? 'selected' : ''; ?>><?php echo htmlspecialchars($type); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="w-48">
                        <label class="block text-sm font-medium text-slate-400 mb-2">廠商 (Vendor)</label>
                        <select name="vendor" id="vendor" onchange="submitForm('filter')" class="w-full bg-slate-900 border border-slate-600 text-white rounded-xl px-4 py-3 focus:ring-2 focus:ring-blue-500 outline-none transition-all" <?php echo empty($mtrlType) ? 'disabled' : ''; ?>>
                            <option value="">-- 全部 --</option>
                            <?php foreach($all_vendors as $v): ?>
                                <option value="<?php echo htmlspecialchars($v); ?>" <?php echo ($vendor === $v) ? 'selected' : ''; ?>><?php echo htmlspecialchars($v); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="flex-1 w-full relative group">
                    <label class="block text-sm font-bold text-cyan-400 mb-2">條碼槍快搜 (掃入立即定位並打勾)</label>
                    <div class="absolute inset-y-0 left-0 top-7 flex items-center pl-4 pointer-events-none">
                        <svg class="w-5 h-5 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    </div>
                    <input type="text" id="searchInput" placeholder="請刷入 Mtrl_barcode..." autofocus class="w-full bg-slate-900 border-2 border-slate-600 text-white rounded-xl pl-12 pr-4 py-3 focus:ring-0 focus:border-cyan-400 outline-none transition-all placeholder-slate-500 font-mono text-lg shadow-inner">
                </div>

                <div class="flex items-center gap-4 w-full md:w-auto">
                    <div class="flex flex-col items-center bg-slate-900 rounded-xl px-6 py-2 border border-slate-600 h-[52px] justify-center min-w-[220px]">
                        <div class="flex items-center w-full justify-between mb-1">
                            <span class="text-xs text-slate-400">條碼盤點進度</span>
                            <span id="progressCount" class="text-xs text-slate-400">0 / <?php echo $total_barcodes; ?></span>
                        </div>
                        <div class="flex items-center w-full">
                            <div class="w-full h-2 bg-slate-700 rounded-full overflow-hidden">
                                <div id="progressBar" class="h-full bg-gradient-to-r from-emerald-400 to-cyan-400 transition-all duration-500" style="width: 0%;"></div>
                            </div>
                            <span id="progressText" class="text-sm font-bold text-emerald-400 ml-3">0%</span>
                        </div>
                    </div>

                    <button type="button" onclick="submitForm('export')" class="btn-pulse bg-blue-600 hover:bg-blue-500 text-white font-bold py-3 px-6 rounded-xl flex items-center h-[52px] transition-colors whitespace-nowrap">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                        匯出 CSV
                    </button>
                </div>
            </form>
        </div>

        <?php if (isset($error_msg)): ?>
            <div class="bg-red-500/20 border border-red-500 text-red-200 p-4 rounded-xl mb-6">
                <strong>SQL 錯誤:</strong> <?php echo htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 gap-6" id="inventoryList">
            <?php 
            $delay = 0;
            foreach ($results as $row): 
                $name = $row['mtrl_name'];
                $items = $details_map[$name] ?? [];
                $hasItems = count($items) > 0;
                $delay += 0.05; 
                
                // 大項系統庫存判定
                $sysQty = (float)($row['qty'] ?? 0);
                $qtyColor = $sysQty > 0 ? 'text-blue-300' : 'text-slate-500';
            ?>
            <div class="material-card bg-slate-800 border border-slate-700 rounded-2xl p-1 animate__animated animate__fadeInUp" style="animation-delay: <?php echo $delay; ?>s;">
                
                <div class="flex items-center justify-between p-5 cursor-pointer select-none group bg-slate-800 rounded-xl" onclick="toggleDetail(this)">
                    <div class="flex items-center gap-4 w-1/3">
                        <div class="w-12 h-12 rounded-lg bg-blue-900/50 flex items-center justify-center border border-blue-500/30 shrink-0">
                            <svg class="w-6 h-6 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path></svg>
                        </div>
                        <div class="truncate">
                            <div class="text-xs text-blue-400 font-bold uppercase mb-1 tracking-wider"><?php echo htmlspecialchars($row['b_mtrl_type'] ?? '-'); ?> | <?php echo htmlspecialchars($row['vendor'] ?? '-'); ?></div>
                            <h2 class="text-xl font-bold text-white truncate" title="<?php echo htmlspecialchars($name); ?>"><?php echo htmlspecialchars($name); ?></h2>
                        </div>
                    </div>

                    <div class="flex items-center justify-between w-2/3 pl-8">
                        <div class="hidden md:block">
                            <div class="text-slate-400 text-xs">Spec (規格)</div>
                            <div class="text-slate-200 text-sm font-mono truncate max-w-[200px]"><?php echo htmlspecialchars($row['spec1'] ?? '-'); ?></div>
                        </div>
                        <div class="text-right border-l border-slate-600 pl-6">
                            <div class="text-slate-400 text-xs">Sys Qty (系統帳數)</div>
                            <div class="text-xl font-bold <?php echo $qtyColor; ?>"><?php echo $sysQty; ?> <span class="text-xs text-slate-500"><?php echo htmlspecialchars($row['unit'] ?? ''); ?></span></div>
                        </div>
                        <div class="text-right border-l border-slate-600 pl-6 w-32">
                            <div class="text-slate-400 text-xs">未用細項 (Barcodes)</div>
                            <div class="text-xl font-bold <?php echo $hasItems ? 'text-emerald-400' : 'text-slate-600'; ?>"><?php echo count($items); ?> <span class="text-xs text-slate-500">卷</span></div>
                        </div>
                        <div class="w-8 h-8 rounded-full bg-slate-700 flex items-center justify-center transform transition-transform duration-300 arrow-icon rotate-180 group-hover:bg-blue-600 ml-4 shrink-0">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </div>
                    </div>
                </div>

                <div class="detail-row expanded bg-slate-900/80 rounded-b-xl px-2 sm:px-6 border-t border-slate-700/50">
                    <?php if ($hasItems): ?>
                    <div class="overflow-x-auto py-4">
                        <table class="w-full text-left text-sm text-slate-300">
                            <thead class="text-xs text-slate-400 uppercase bg-slate-800 rounded-lg">
                                <tr>
                                    <th class="px-4 py-3 rounded-l-lg w-16 text-center">狀態</th>
                                    <th class="px-4 py-3">物料條碼 (Mtrl_barcode)</th>
                                    <th class="px-4 py-3 text-right">數量 (Qty)</th>
                                    <th class="px-4 py-3">生產日 (Mfg Date)</th>
                                    <th class="px-4 py-3 rounded-r-lg">有效日 (Exp Date)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-700/50">
                                <?php foreach ($items as $item): 
                                    $expDateStr = $item['use_date'];
                                    $isExpiring = false;
                                    if ($expDateStr) {
                                        $expTime = strtotime($expDateStr);
                                        if ($expTime - time() < 7 * 86400) $isExpiring = true; 
                                    }
                                ?>
                                <tr class="barcode-row cursor-pointer group" data-search="<?php echo htmlspecialchars(strtolower($item['Mtrl_barcode'])); ?>" onclick="toggleBarcodeCheck(this)">
                                    <td class="px-4 py-3 flex justify-center">
                                        <div class="w-6 h-6 rounded-md border-2 border-slate-500 flex items-center justify-center check-box transition-colors bg-slate-800 shadow-inner">
                                            <svg class="w-4 h-4 text-white opacity-0 check-icon transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 font-mono text-blue-200 font-bold text-base barcode-text transition-colors tracking-wide"><?php echo htmlspecialchars($item['Mtrl_barcode']); ?></td>
                                    <td class="px-4 py-3 text-right font-bold text-white"><?php echo (float)$item['Total_qty']; ?></td>
                                    <td class="px-4 py-3 text-slate-400"><?php echo htmlspecialchars($item['Product_date'] ?? '-'); ?></td>
                                    <td class="px-4 py-3 font-medium <?php echo $isExpiring ? 'text-red-400' : 'text-slate-400'; ?>">
                                        <?php echo htmlspecialchars($expDateStr ?? '-'); ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="py-6 text-center text-slate-500 font-medium">
                        無未使用的細項庫存 (is_used = 'N')
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if (count($results) === 0): ?>
            <div class="text-center py-20 bg-slate-800 rounded-2xl border border-slate-700">
                <svg class="w-20 h-20 text-slate-600 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"></path></svg>
                <p class="text-xl text-slate-400 font-bold">目前沒有符合條件的物料大項。</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function submitForm(actionType) {
            document.getElementById('formAction').value = actionType === 'export' ? 'export' : '';
            document.getElementById('queryForm').submit();
        }

        // 大項展開與折疊 (允許手動收折)
        function toggleDetail(headerEl) {
            const card = headerEl.parentElement;
            const detailRow = card.querySelector('.detail-row');
            const arrow = card.querySelector('.arrow-icon');
            
            if (detailRow.classList.contains('expanded')) {
                detailRow.classList.remove('expanded');
                arrow.style.transform = 'rotate(0deg)';
                card.style.borderColor = '#334155'; 
            } else {
                detailRow.classList.add('expanded');
                arrow.style.transform = 'rotate(180deg)';
                card.style.borderColor = '#3b82f6'; 
            }
        }

        // 單筆條碼 (Barcode) 盤點勾選特效
        let checkedCount = 0;
        const totalCount = <?php echo $total_barcodes; ?>;
        const searchInput = document.getElementById('searchInput');

        function toggleBarcodeCheck(row) {
            const isChecked = row.classList.toggle('barcode-checked');
            if (isChecked) {
                checkedCount++;
                row.classList.add('animate__pulse', 'animate__faster');
                setTimeout(() => row.classList.remove('animate__pulse', 'animate__faster'), 500);
            } else {
                checkedCount--;
            }
            updateProgress();
        }

        function updateProgress() {
            if (totalCount === 0) return;
            const percentage = Math.round((checkedCount / totalCount) * 100);
            document.getElementById('progressBar').style.width = `${percentage}%`;
            document.getElementById('progressText').textContent = `${percentage}%`;
            document.getElementById('progressCount').textContent = `${checkedCount} / ${totalCount}`;
        }

        // 掃碼槍即時過濾與自動打勾 (盤點神器核心)
        searchInput.addEventListener('input', function(e) {
            const term = e.target.value.toLowerCase().trim();
            const allRows = document.querySelectorAll('.barcode-row');
            const allCards = document.querySelectorAll('.material-card');
            
            if (term === '') {
                allRows.forEach(row => row.classList.remove('hidden-item'));
                allCards.forEach(card => card.classList.remove('hidden-item'));
                return;
            }

            let foundMatch = false;

            allCards.forEach(card => {
                let hasVisibleRow = false;
                const rowsInCard = card.querySelectorAll('.barcode-row');
                
                rowsInCard.forEach(row => {
                    const barcode = row.getAttribute('data-search');
                    if (barcode.includes(term)) {
                        row.classList.remove('hidden-item');
                        hasVisibleRow = true;
                        
                        // 精準吻合：自動打勾、捲動定位
                        if (barcode === term && !row.classList.contains('barcode-checked')) {
                            toggleBarcodeCheck(row);
                            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            foundMatch = true;
                        }
                    } else {
                        row.classList.add('hidden-item');
                    }
                });

                // 隱藏沒有符合條碼的整張卡片
                if (hasVisibleRow) {
                    card.classList.remove('hidden-item');
                    // 確保卡片是展開的
                    const detailRow = card.querySelector('.detail-row');
                    const arrow = card.querySelector('.arrow-icon');
                    if (!detailRow.classList.contains('expanded')) {
                        detailRow.classList.add('expanded');
                        arrow.style.transform = 'rotate(180deg)';
                        card.style.borderColor = '#3b82f6';
                    }
                } else {
                    card.classList.add('hidden-item');
                }
            });

            // 如果成功打勾，0.5秒後自動清空輸入框準備掃下一條
            if (foundMatch) {
                setTimeout(() => {
                    searchInput.value = '';
                    searchInput.dispatchEvent(new Event('input'));
                }, 500);
            }
        });

        // 隨時保持輸入框焦點
        document.addEventListener('click', function(e) {
            if (e.target.tagName !== 'BUTTON' && e.target.tagName !== 'SELECT' && !e.target.closest('.barcode-row') && !e.target.closest('.material-card header')) {
                searchInput.focus();
            }
        });
    </script>
</body>
</html>