<?php
// htdocs/wo/el_shortage_monitor.php
// 說明：EL02 缺片監控看板 (基於 Batch Packing 風格)
// 功能：每 30 秒自動刷新，監控數量不足 4 片的 Metal Sheet ID

ini_set('display_errors', 1);
error_reporting(E_ALL);

// ---------------------------------------------------------
// 1. 資料庫連線
// ---------------------------------------------------------
$db_path = '../batchapp/db.php';
if (file_exists($db_path)) {
    include $db_path;
} else {
    // 預防無 DB 檔案時的 Fallback (開發測試用)
    $conn = null;
}

// 設定時區
date_default_timezone_set('Asia/Taipei');

// ---------------------------------------------------------
// 2. 參數設定與 SQL 邏輯
// ---------------------------------------------------------

// 預設日期範圍：預設為 "今天"，方便現場即時監控
// 如果想預設為你提到的 2026-01-01 ~ 2026-02-06，可修改下兩行 default 值
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d');
$end_date   = isset($_GET['end_date'])   ? $_GET['end_date']   : date('Y-m-d');

$shortage_list = [];
$error_msg = '';

if ($conn) {
    try {
        // SQL 邏輯：完全依照你的需求
        // 篩選 el_type = 'EL02', sn_9g 不為空, 且 count < 4
        $sql = "SELECT metal_sheet_id, count(DISTINCT sn_9g) as qty 
                FROM `el_report_data`
                WHERE create_time BETWEEN ? AND ?
                AND el_type = 'EL02'
                AND sn_9g <> ''
                GROUP BY metal_sheet_id
                HAVING qty < 4
                ORDER BY qty ASC, metal_sheet_id DESC"; // 數量越少的排越前面

        // 注意：SQL BETWEEN 的結束時間通常只包含 00:00:00，
        // 若要包含當天全天，建議將結束日期加一天或補上時間 23:59:59
        // 這裡為了精準匹配，將結束日期補上時間字串
        $query_start = $start_date . ' 00:00:00';
        $query_end   = $end_date . ' 23:59:59';

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $query_start, $query_end);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $shortage_list[] = $row;
        }

    } catch (Exception $e) {
        $error_msg = "Database Error: " . $e->getMessage();
    }
} else {
    $error_msg = "Database connection not found.";
}

// 計算最後更新時間
$last_updated = date('Y-m-d H:i:s');
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="refresh" content="30">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EL02 Shortage Monitor</title>
    <script src="../js/tailwindcss.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Arial:wght@400;700&display=swap');
        
        body {
            font-family: Arial, Helvetica, sans-serif;
            background-color: #f3f4f6;
            color: #000;
        }

        /* 模仿 AUO Packing List 的表格風格 */
        .monitor-panel {
            max-width: 1000px;
            margin: 20px auto;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }

        .custom-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        
        .custom-table thead tr {
            background-color: #005087; /* AUO Blue */
            color: white;
            border-bottom: 2px solid #000;
        }

        .custom-table th {
            text-align: center;
            padding: 12px 8px;
            font-weight: bold; 
            font-size: 16px;
        }
        
        .custom-table tbody tr {
            border-bottom: 1px solid #ccc; 
            transition: background-color 0.2s;
        }

        .custom-table td {
            padding: 12px 8px;
            font-size: 16px;
            text-align: center;
            vertical-align: middle;
            color: #000;
            font-weight: bold;
        }

        /* 嚴重缺件 (0-1片) */
        .row-critical {
            background-color: #fee2e2; /* Red 100 */
            color: #b91c1c;
        }
        /* 中度缺件 (2-3片) */
        .row-warning {
            background-color: #fef3c7; /* Amber 100 */
            color: #92400e;
        }

        .logo-text {
            font-weight: 900;
            font-size: 2rem;
            color: #005087; 
        }
    </style>
</head>
<body>

    <div class="monitor-panel">
        
        <div class="flex justify-between items-center mb-6 border-b pb-4">
            <div class="flex items-center gap-4">
                <?php if(file_exists('Picture1.png')): ?>
                    <img src="Picture1.png" alt="AUO" style="height: 40px;">
                <?php else: ?>
                    <div class="logo-text">AUO</div>
                <?php endif; ?>
                <div>
                    <h1 class="text-2xl font-bold text-gray-800">EL02 Shortage Monitor</h1>
                    <p class="text-sm text-gray-500">缺片異常監控 (Target: 4 pcs)</p>
                </div>
            </div>
            <div class="text-right">
                <div class="text-3xl font-mono font-bold text-blue-600">
                    <?php echo count($shortage_list); ?>
                </div>
                <div class="text-xs text-gray-500 uppercase">Alert Count</div>
            </div>
        </div>

        <form method="GET" class="mb-6 flex gap-4 items-end bg-gray-50 p-4 rounded border">
            <div>
                <label class="block text-gray-700 text-sm font-bold mb-1">Start Date</label>
                <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" class="shadow border rounded py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
            </div>
            <div>
                <label class="block text-gray-700 text-sm font-bold mb-1">End Date</label>
                <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" class="shadow border rounded py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
            </div>
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded shadow">
                Update
            </button>
            <div class="ml-auto text-sm text-gray-500 self-center">
                Last Refresh: <span class="font-mono text-black"><?= $last_updated ?></span> (Auto 30s)
            </div>
        </form>

        <?php if ($error_msg): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-4">
                <strong>Error:</strong> <?= htmlspecialchars($error_msg) ?>
            </div>
        <?php endif; ?>

        <div class="overflow-x-auto">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th style="text-align: left; padding-left: 20px;">Metal Sheet ID (Steel ID)</th>
                        <th>Current Qty</th>
                        <th>Shortage</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($shortage_list)): ?>
                        <?php foreach ($shortage_list as $item): ?>
                            <?php 
                                $qty = intval($item['qty']);
                                $missing = 4 - $qty;
                                // 根據數量決定樣式
                                $row_class = ($qty <= 2) ? 'row-critical' : 'row-warning';
                            ?>
                            <tr class="<?= $row_class ?>">
                                <td style="text-align: left; padding-left: 20px;">
                                    <?= htmlspecialchars($item['metal_sheet_id']) ?>
                                </td>
                                <td class="text-xl">
                                    <?= $qty ?> / 4
                                </td>
                                <td class="text-xl font-bold">
                                    -<?= $missing ?>
                                </td>
                                <td>
                                    <?php if($qty == 0): ?>
                                        <span class="bg-red-600 text-white px-2 py-1 rounded text-sm">Empty</span>
                                    <?php else: ?>
                                        <span class="bg-yellow-500 text-white px-2 py-1 rounded text-sm">Incomplete</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="py-10 text-gray-500 bg-white">
                                <div class="flex flex-col items-center justify-center">
                                    <svg class="w-12 h-12 mb-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                    <span class="text-lg">No shortages found within date range.</span>
                                    <span class="text-sm text-gray-400">Good Job!</span>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
    </div>

</body>
</html>