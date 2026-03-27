<?php
// 檔案: pv_module_dashboard.php (PV Module 專屬查詢看板 - 全顯示合併 + CSV匯出版)
include '../../batchapp/db.php'; 

if (!isset($conn) || $conn->connect_error) {
    die("<p class='text-red-600 text-center mt-8 font-bold'>錯誤: 資料庫連線失敗 | Database connection failed. 請檢查 db.php 路徑。</p>");
}

$mtrlType = 'PV module'; 
$results = [];
$error_msg = null;

try {
    // 依條碼遞增排序撈取所有資料
    $sql = "SELECT 
                c.mtrl_name, 
                h.Mtrl_barcode, 
                g.`glass id`, 
                g.`shipping no`
            FROM c_mat_mtrltype AS c
            JOIN h_dax_mtrl_issue AS h 
                ON c.mtrl_name = h.Mtrl_name
            LEFT JOIN `glass_info_f` AS g 
                ON h.Mtrl_barcode = g.`carton no`
            WHERE c.mtrl_type = ? 
              AND h.issue_type = 'Insert' 
              AND h.is_used = 'N'
              AND h.Total_qty > 0
            ORDER BY h.Mtrl_barcode ASC";
              
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $mtrlType);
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
// 📌 【新增功能】: 處理 CSV 匯出請求
// =====================================================================
if (isset($_POST['export_csv'])) {
    // 1. 設定 HTTP Header，告訴瀏覽器我們要下載檔案
    $filename = 'PV_Module_Inventory_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    // 2. 打開 PHP 輸出串流
    $output = fopen('php://output', 'w');

    // 3. 寫入 UTF-8 BOM (非常重要！這樣 Excel 打開中文才不會變亂碼)
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // 4. 寫入 CSV 標題列
    fputcsv($output, ['材料名稱 (Material Name)', '條碼 (Carton No / Barcode)', 'Glass ID', 'Shipping No']);

    // 5. 寫入資料列 (把 $results 陣列轉換成 CSV 格式)
    foreach ($results as $row) {
        $glassId = $row['glass id'] ?? '無資料';
        $shippingNo = $row['shipping no'] ?? '無資料';
        fputcsv($output, [
            $row['mtrl_name'],
            $row['Mtrl_barcode'],
            $glassId,
            $shippingNo
        ]);
    }

    // 6. 關閉串流並終止程式 (停止輸出後面的 HTML)
    fclose($output);
    exit();
}

// --- 預先計算每個條碼需要合併的行數 (rowspan) ---
$rowspanCounts = [];
$totalRows = count($results);

if ($totalRows > 0) {
    $i = 0;
    while ($i < $totalRows) {
        $currentBarcode = $results[$i]['Mtrl_barcode'];
        $startIndex = $i; 
        $count = 0;
        
        while ($i < $totalRows && $results[$i]['Mtrl_barcode'] === $currentBarcode) {
            $count++;
            $i++;
        }
        $rowspanCounts[$startIndex] = $count;
    }
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PV Module 庫存明細直列清單</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <style>
        .custom-scrollbar::-webkit-scrollbar { height: 8px; width: 8px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        
        .merged-cell {
            vertical-align: middle !important; 
            border-bottom-width: 2px !important; 
            border-bottom-color: #e5e7eb !important; 
        }
    </style>
</head>
<body class="bg-gray-100 p-4 md:p-8 font-sans">
    
    <div class="max-w-[1400px] mx-auto">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-3xl font-bold text-gray-800 flex items-center">
                <span class="bg-blue-600 text-white p-2 rounded mr-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"></path></svg>
                </span>
                PV Module 庫存明細直列清單
            </h1>
            
            <?php if ($totalRows > 0): ?>
            <form method="POST" action="" class="m-0">
                <button type="submit" name="export_csv" value="1" class="inline-flex justify-center items-center py-2 px-5 border border-transparent shadow-sm text-sm font-bold rounded-md text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    匯出 CSV (Excel)
                </button>
            </form>
            <?php endif; ?>
        </div>

        <?php if ($error_msg): ?>
            <div class="bg-red-50 border-l-4 border-red-500 p-4 mb-6 rounded-md shadow-sm">
                <p class="text-red-700"><strong>SQL 錯誤:</strong> <?php echo htmlspecialchars($error_msg); ?></p>
            </div>
        <?php endif; ?>

        <div class="bg-white rounded-lg shadow-md border border-gray-200 overflow-hidden">
            <div class="p-4 bg-gray-50 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-sm font-bold text-gray-700">總明細列表 (共 <?php echo $totalRows; ?> 筆 Glass ID)</h3>
            </div>
            
            <?php if ($totalRows > 0): ?>
            <div class="overflow-x-auto max-h-[800px] overflow-y-auto custom-scrollbar">
                <table class="min-w-full text-base border-collapse"> 
                    <thead class="bg-gray-100 text-gray-700 uppercase leading-normal sticky top-0 z-10 shadow-sm">
                        <tr>
                            <th class="py-4 px-6 text-left border-b border-gray-200 bg-gray-100">材料名稱</th>
                            <th class="py-4 px-6 text-left border-b border-gray-200 bg-gray-100">條碼 (Carton No)</th>
                            <th class="py-4 px-6 text-left border-b border-gray-200 bg-blue-50 text-blue-800 border-l border-gray-200">Glass ID</th>
                            <th class="py-4 px-6 text-left border-b border-gray-200 bg-blue-50 text-blue-800">Shipping No</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-700 divide-y divide-gray-100">
                        <?php foreach ($results as $index => $row): 
                            $glassId = $row['glass id'] ?? '<span class="text-gray-400 text-sm">無資料</span>';
                            $shippingNo = $row['shipping no'] ?? '<span class="text-gray-400 text-sm">無資料</span>';
                            
                            $showMergedCells = isset($rowspanCounts[$index]) && $rowspanCounts[$index] > 0;
                            $rowspan = $showMergedCells ? $rowspanCounts[$index] : 0;
                            
                            $isGroupLastRow = false;
                            for ($k = $index; $k >= 0; $k--) {
                                if (isset($rowspanCounts[$k])) {
                                    if ($index === $k + $rowspanCounts[$k] - 1) {
                                        $isGroupLastRow = true;
                                    }
                                    break;
                                }
                            }
                            $subRowClass = ($rowspan == 0 && $isGroupLastRow) ? 'border-b-2 border-gray-200' : '';
                        ?>
                        <tr class="hover:bg-blue-50 transition duration-150">
                            <?php if ($showMergedCells): ?>
                                <td rowspan="<?php echo $rowspan; ?>" class="py-3 px-6 font-medium text-gray-800 text-sm bg-white border-r border-gray-200 merged-cell">
                                    <?php echo htmlspecialchars($row['mtrl_name'] ?? '-'); ?>
                                </td>
                                <td rowspan="<?php echo $rowspan; ?>" class="py-3 px-6 font-mono font-bold text-gray-800 bg-white border-r border-gray-200 merged-cell">
                                    <?php echo htmlspecialchars($row['Mtrl_barcode'] ?? '-'); ?>
                                </td>
                            <?php endif; ?>
                            
                            <td class="py-3 px-6 font-mono text-gray-700 border-l border-gray-200 <?php echo $subRowClass; ?>">
                                <?php echo htmlspecialchars($glassId !== '<span class="text-gray-400 text-sm">無資料</span>' ? $glassId : '') ?: $glassId; ?>
                            </td>
                            <td class="py-3 px-6 font-mono text-gray-700 <?php echo $subRowClass; ?>">
                                <?php echo htmlspecialchars($shippingNo !== '<span class="text-gray-400 text-sm">無資料</span>' ? $shippingNo : '') ?: $shippingNo; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="p-10 text-center">
                <svg class="mx-auto h-12 w-12 text-gray-300 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                <p class="text-gray-500 text-lg">目前沒有庫存明細資料</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

</body>
</html>