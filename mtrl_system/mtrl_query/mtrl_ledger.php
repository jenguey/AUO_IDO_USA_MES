<?php
// 檔案: mtrl_ledger.php (存貨明細帳 / Inventory Ledger - 雙語 & 移除借貸標籤版)

include '../../batchapp/db.php'; 

if (!isset($conn) || $conn->connect_error) {
    die("<div class='bg-red-100 border-l-4 border-red-500 text-red-700 p-4 m-4 font-bold'>Database connection failed / 錯誤: 資料庫連線失敗.</div>");
}
$conn->set_charset("utf8mb4");

$filter_name    = $_GET['mtrl_name'] ?? '';
$filter_barcode = $_GET['barcode'] ?? '';
$filter_type    = $_GET['issue_type'] ?? '';
$start_date     = $_GET['start_date'] ?? '';
$end_date       = $_GET['end_date'] ?? '';

$results = [];
$error_msg = null;

try {
    $inner_sql = "SELECT id, Mtrl_name, Mtrl_barcode, Total_qty, Product_date, use_date, issue_type, Remain_qty, is_used, outbound_reason, lm_time 
                  FROM h_dax_mtrl_issue 
                  WHERE 1=1 ";
    
    $params = [];
    $types = "";

    if (!empty($start_date)) {
        $inner_sql .= " AND lm_time >= ? ";
        $types .= "s";
        $params[] = $start_date . " 00:00:00"; 
    }
    if (!empty($end_date)) {
        $inner_sql .= " AND lm_time <= ? ";
        $types .= "s";
        $params[] = $end_date . " 23:59:59"; 
    }
    if (!empty($filter_name)) {
        $inner_sql .= " AND Mtrl_name LIKE ? ";
        $types .= "s";
        $params[] = "%" . $filter_name . "%";
    }
    if (!empty($filter_barcode)) {
        $inner_sql .= " AND Mtrl_barcode LIKE ? ";
        $types .= "s";
        $params[] = "%" . $filter_barcode . "%";
    }
    if (!empty($filter_type)) {
        $inner_sql .= " AND issue_type = ? ";
        $types .= "s";
        $params[] = $filter_type;
    }

    $inner_sql .= " ORDER BY lm_time DESC LIMIT 500"; 
    $sql = "SELECT * FROM ($inner_sql) AS sub ORDER BY lm_time ASC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $results[] = $row;
        }
        $stmt->close();
    } else {
        throw new Exception($conn->error);
    }

    // 計算期初餘額 (Opening Balance)
    $opening_balances = [];
    $material_earliest_times = [];
    
    foreach ($results as $row) {
        $m = $row['Mtrl_name'];
        if (!isset($material_earliest_times[$m])) {
            $material_earliest_times[$m] = $row['lm_time']; 
        }
    }

    foreach ($material_earliest_times as $m => $early_time) {
        $op_sql = "SELECT SUM(CASE WHEN issue_type='Insert' THEN Total_qty WHEN issue_type='Inuse' THEN -Total_qty ELSE 0 END) as bal 
                   FROM h_dax_mtrl_issue 
                   WHERE Mtrl_name = ? AND lm_time < ?";
        $op_stmt = $conn->prepare($op_sql);
        if ($op_stmt) {
            $op_stmt->bind_param("ss", $m, $early_time);
            $op_stmt->execute();
            $op_res = $op_stmt->get_result();
            $op_row = $op_res->fetch_assoc();
            $opening_balances[$m] = (float)($op_row['bal'] ?? 0);
            $op_stmt->close();
        } else {
            $opening_balances[$m] = 0;
        }
    }

} catch(Exception $e) {
    $error_msg = $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Ledger | 存貨明細帳</title>
    <link href="/css/tailwind.min.css" rel="stylesheet"> 
    <style>
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        
        .ledger-table { border-collapse: collapse; width: 100%; }
        .ledger-table th, .ledger-table td { 
            border: 1px solid #cbd5e1; 
            vertical-align: middle; 
        }
        .ledger-table thead {
            position: sticky; 
            top: 0; 
            z-index: 20; 
            background-color: #f8fafc;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
        }
        .ledger-table th { background-color: #f8fafc; }
        .font-number { font-family: 'Courier New', Courier, monospace; letter-spacing: -0.5px; }
    </style>
</head>
<body class="bg-slate-50 p-4 md:p-8 font-sans text-slate-800">
    
    <div class="max-w-[1600px] mx-auto">
        
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4 border-b border-slate-200 pb-4">
            <div>
                <h1 class="text-3xl font-bold text-slate-900 flex items-center">
                    <span class="bg-indigo-700 text-white p-2 rounded mr-3 shadow-sm">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </span>
                    Inventory Ledger / 存貨明細帳
                </h1>
                <p class="text-sm text-slate-500 mt-2 ml-12 font-medium">Account: Raw Material Inventory / 科目名稱：原物料庫存</p>
            </div>
            
            <div class="text-sm font-medium text-slate-500 bg-white px-4 py-2 rounded shadow-sm border border-slate-200">
                <span class="text-indigo-600">Financial View / 財務檢視模式</span>
            </div>
        </div>

        <div class="bg-white p-5 rounded shadow-sm border border-slate-200 mb-6">
            <form action="" method="get" class="flex flex-col md:flex-row gap-4 items-end flex-wrap">
                <div class="w-full md:w-1/4">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Date Range / 交易日期區間</label>
                    <div class="flex items-center space-x-2">
                        <input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                        <span class="text-slate-400 font-bold">~</span>
                        <input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                    </div>
                </div>

                <div class="w-full md:w-1/5">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Material Name / 材料名稱</label>
                    <input type="text" name="mtrl_name" value="<?php echo htmlspecialchars($filter_name); ?>" placeholder="Keywords..." class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                </div>
                
                <div class="w-full md:w-1/5">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Barcode / 條碼</label>
                    <input type="text" name="barcode" value="<?php echo htmlspecialchars($filter_barcode); ?>" placeholder="Barcode..." class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                </div>

                <div class="w-full md:w-1/6">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Transaction Type / 交易類型</label>
                    <select name="issue_type" class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 text-sm bg-white">
                        <option value="">All / 全部</option>
                        <option value="Insert" <?php echo $filter_type === 'Insert' ? 'selected' : ''; ?>>Debit (Insert) / 借方 (入庫)</option>
                        <option value="Inuse" <?php echo $filter_type === 'Inuse' ? 'selected' : ''; ?>>Credit (Inuse) / 貸方 (發料)</option>
                    </select>
                </div>

                <div class="w-full md:w-auto flex space-x-2 mt-2 md:mt-0">
                    <button type="submit" class="bg-indigo-700 hover:bg-indigo-800 text-white font-bold py-2 px-5 rounded shadow-sm transition">
                        Query / 查帳
                    </button>
                    <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2 px-4 rounded shadow-sm transition border border-slate-300 text-center">
                        Reset / 重置
                    </a>
                </div>
            </form>
        </div>

        <?php if ($error_msg): ?>
            <div class="bg-red-50 border-l-4 border-red-500 p-4 mb-6 shadow-sm">
                <p class="text-sm text-red-700 font-bold">Database Error / 資料庫錯誤：<?php echo htmlspecialchars($error_msg); ?></p>
            </div>
        <?php endif; ?>

        <div class="bg-white shadow-sm border-t-4 border-indigo-600 border-x border-b border-slate-300 rounded-b-sm overflow-hidden">
            
            <div class="overflow-x-auto max-h-[700px] overflow-y-auto relative">
                <table class="ledger-table text-sm text-left whitespace-nowrap">
                    <thead>
                        <tr class="text-slate-700">
                            <th rowspan="2" class="px-4 py-3 text-center w-36 font-bold">Date<br><span class="text-xs font-normal text-slate-500">交易時間</span></th>
                            <th rowspan="2" class="px-4 py-3 text-center font-bold">Description (Name / Barcode / Reason)<br><span class="text-xs font-normal text-slate-500">摘要</span></th>
                            <th colspan="2" class="px-4 py-2 text-center font-bold text-indigo-700 w-56">Transaction<br><span class="text-xs font-normal text-indigo-500">異動數量</span></th>
                            <th rowspan="2" class="px-4 py-2 text-right font-bold text-slate-700 w-36">Balance Amount<br><span class="text-xs font-normal text-slate-500">結存總餘額</span></th>
                        </tr>
                        <tr class="text-slate-600 text-xs">
                            <th class="px-4 py-2 text-right w-28 text-green-700 font-bold">Debit (Insert)<br>借方 (入庫)</th>
                            <th class="px-4 py-2 text-right w-28 text-red-700 font-bold">Credit (Inuse)<br>貸方 (發料)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($results) > 0): ?>
                            <?php foreach ($results as $row): 
                                $m = $row['Mtrl_name'];
                                $isDebit = ($row['issue_type'] === 'Insert');
                                $qty = (float)$row['Total_qty'];
                                
                                $debitQty = $isDebit ? number_format($qty, 2) : '';
                                $creditQty = !$isDebit ? number_format($qty, 2) : '';
                                
                                $current_bal = $opening_balances[$m];
                                if ($isDebit) {
                                    $current_bal += $qty;
                                } else {
                                    $current_bal -= $qty;
                                }
                                $opening_balances[$m] = $current_bal; 

                                // 若結存為負數顯示紅色警告
                                $balColorClass = $current_bal < 0 ? 'text-red-600' : 'text-slate-800';

                                $reason = !empty($row['outbound_reason']) ? htmlspecialchars($row['outbound_reason']) : '';
                                $barcode = htmlspecialchars($row['Mtrl_barcode']);
                            ?>
                            <tr class="bg-white even:bg-slate-50 hover:bg-indigo-50/50 transition duration-150">
                                <td class="px-4 py-3 text-center text-slate-600 font-number text-xs leading-relaxed">
                                    <?php echo date('Y-m-d', strtotime($row['lm_time'])); ?><br>
                                    <span class="text-slate-400"><?php echo date('H:i:s', strtotime($row['lm_time'])); ?></span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-800 text-sm truncate max-w-[500px]" title="<?php echo htmlspecialchars($m); ?>">
                                        <?php echo htmlspecialchars($m); ?>
                                    </div>
                                    <div class="text-xs text-slate-500 font-number mt-1"><?php echo $barcode; ?></div>
                                    <?php if ($reason): ?>
                                        <div class="mt-1 text-xs text-indigo-700 bg-indigo-50/80 inline-block px-1.5 py-0.5 rounded border border-indigo-100 truncate max-w-[400px]" title="<?php echo $reason; ?>">
                                            Note / 註: <?php echo $reason; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-right font-number text-sm font-bold text-green-700 bg-green-50/10">
                                    <?php echo $debitQty; ?>
                                </td>
                                <td class="px-4 py-3 text-right font-number text-sm font-bold text-red-600 bg-red-50/10">
                                    <?php echo $creditQty; ?>
                                </td>
                                <td class="px-4 py-3 text-right font-number text-sm font-bold <?php echo $balColorClass; ?>">
                                    <?php echo number_format($current_bal, 2); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="px-4 py-16 text-center bg-white">
                                    <p class="text-slate-400 text-lg font-medium">No ledger entries found / 查無區間內的帳目資料</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</body>
</html>
<?php if(isset($conn)) $conn->close(); ?>