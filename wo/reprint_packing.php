<?php
// --- reprint_packing.php : 自動抓取工單資訊版 ---
// 修改日期：2026/02/24 (加入 Gen4 中文化顯示)
// 修改日期：2026/03/10 (優化：Gen4 模式下長度/顏色/功率改為靠右對齊)

ini_set('display_errors', 1);
error_reporting(E_ALL);

// 導入資料庫連線
$db_path = '../batchapp/db.php';
if (file_exists($db_path)) {
    include $db_path;
} else {
    $conn = null;
}

// 設定時區
date_default_timezone_set('Asia/Taipei');

function get_param(string $key, $default = null)
{
    return isset($_REQUEST[$key]) ? trim($_REQUEST[$key]) : $default;
}

// 接收參數
$search_pl_no = get_param('search_pl_no');

// 預設變數 (若未搜尋或搜尋失敗時的預設值)
$manual_inputs = [
    'product'   => '',
    'part_no'   => '',
    'length'    => '',
    'color'     => '',
    'power'     => '',
    'unit'      => 'ft' // 預設單位
];

$found_data = null;
$error_message = '';

if ($search_pl_no && $conn) {
    // 1. 搜尋 Packing List 主表
    $sql_pl = "
        SELECT pl.id, pl.packing_list_no, pl.total_steel_count, pl.created_at,
               w.order_no, w.product_name, w.part_no, w.length, w.color, w.nominal_power,
               p.project_type
        FROM packing_lists pl
        LEFT JOIN work_orders w ON pl.work_order_id = w.id
        LEFT JOIN projects p ON w.project_id = p.id
        WHERE pl.packing_list_no = ?
    ";
    $stmt = $conn->prepare($sql_pl);
    $stmt->bind_param("s", $search_pl_no);
    $stmt->execute();
    $res = $stmt->get_result();
    
    if ($pl_row = $res->fetch_assoc()) {
        // 2. 搜尋內容細項 (依 scan_sequence 排序)
        $pl_id = $pl_row['id'];
        $sql_details = "
            SELECT steel_id_no 
            FROM packing_list_details 
            WHERE packing_list_id = ? 
            ORDER BY scan_sequence ASC, id ASC
        ";
        $stmt_d = $conn->prepare($sql_details);
        $stmt_d->bind_param("i", $pl_id);
        $stmt_d->execute();
        $res_d = $stmt_d->get_result();
        
        $steel_ids = [];
        while ($row_d = $res_d->fetch_assoc()) {
            $steel_ids[] = trim($row_d['steel_id_no']);
        }
        
        $found_data = [
            'info' => $pl_row,
            'steel_ids' => $steel_ids
        ];

        // --- 自動帶入工單資訊 ---
        $manual_inputs['product'] = $pl_row['product_name'];
        $manual_inputs['part_no'] = $pl_row['part_no'];
        $manual_inputs['length']  = $pl_row['length'];
        $manual_inputs['color']   = $pl_row['color'];
        $manual_inputs['power']   = $pl_row['nominal_power'];
        $manual_inputs['unit']    = (isset($pl_row['project_type']) && $pl_row['project_type'] === 'Gen4') ? 'mm' : 'ft';

        $stmt_d->close();
    } else {
        $error_message = "❌ 找不到單號： " . htmlspecialchars($search_pl_no);
    }
    $stmt->close();
}

// 獲取最近紀錄
$recent_lists = [];
if ($conn) {
    $sql_recent = "SELECT packing_list_no, created_at FROM packing_lists ORDER BY id DESC LIMIT 10";
    $res_recent = $conn->query($sql_recent);
    if ($res_recent) {
        while($row = $res_recent->fetch_assoc()) {
            $recent_lists[] = $row;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Packing List Reprint</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="../js/JsBarcode.all.min.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Arial:wght@400;700&display=swap');
        
        body {
            font-family: Arial, Helvetica, sans-serif;
            background-color: #f3f4f6;
            color: #000;
        }

        .packing-list-page {
            width: 210mm;
            min-height: 297mm;
            background: white;
            margin: 0 auto 20px auto;
            padding: 10mm 15mm;
            box-sizing: border-box;
            position: relative;
        }

        .custom-table {
            width: 100%;
            border-collapse: separate; 
            border-spacing: 0; 
            margin-top: 15px;
            border: none !important;
        }
        
        .custom-table thead th {
            border-top: 2px solid #000;
            border-bottom: 2px solid #000;
            text-align: center;
            padding: 12px 4px;
            font-weight: normal; 
            font-size: 14px;
            vertical-align: top;
            color: #000;
        }
        
        .custom-table tbody td {
            border: none !important; 
            padding: 0 !important;   
            vertical-align: top;
            color: #000;
        }

        .cell-content {
            padding: 10px 4px; 
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 45px;
            width: 100%; 
        }

        /* 對齊樣式 */
        .cell-content-left {
            justify-content: flex-start;
            padding-left: 10px;
            font-weight: bold;
        }

        /* Gen4 新增靠右對齊樣式 */
        .custom-table .text-right {
            justify-content: flex-end;
            padding-right: 15px;
        }
        .custom-table .th-right {
            text-align: right !important;
            padding-right: 15px !important;
        }

        .custom-table th:first-child { text-align: left; padding-left: 10px; }
        .custom-table th:last-child { text-align: center; }

        @media print {
            @page { margin: 0; size: A4 portrait; }
            html, body { background-color: white !important; height: auto !important; }
            .print-hidden { display: none !important; }
            .packing-list-page { box-shadow: none !important; border: none !important; height: auto !important; background-color: white !important; }
        }

        .logo-img { max-height: 40px; font-weight: 900; font-size: 2rem; color: #005087; }
    </style>
    <script>
        function renderBarcodes() {
             document.querySelectorAll('.barcode-render').forEach(element => {
                if(element.dataset.value) {
                    JsBarcode(element, element.dataset.value, {
                        format: "CODE128", displayValue: false, lineColor: "#000", width: 1.5, height: 25, margin: 0
                    });
                }
            });
             document.querySelectorAll('.barcode-pl-render').forEach(element => {
                if(element.dataset.value) {
                    JsBarcode(element, element.dataset.value, {
                        format: "CODE128", displayValue: false, lineColor: "#000", width: 1.8, height: 45, margin: 0
                    });
                }
            });
        }
        document.addEventListener('DOMContentLoaded', renderBarcodes);
    </script>
</head>
<body class="p-4">

<div class="max-w-4xl mx-auto bg-white p-6 rounded-lg shadow-xl print-hidden mb-8">
    <div class="flex justify-between items-center border-b pb-2 mb-4">
        <h1 class="text-2xl font-bold text-gray-800">🖨️ 重印 / Reprint Packing List</h1>
        <a href="batch_packing.php" class="text-indigo-600 underline hover:text-indigo-800">&larr; 回到打包頁面</a>
    </div>
    
    <?php if ($error_message): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?php echo $error_message; ?></div>
    <?php endif; ?>

    <form method="GET" action="" class="space-y-6">
        <div class="bg-blue-50 p-4 rounded border border-blue-200">
            <label class="block text-sm font-bold text-gray-700 mb-2">輸入 Packing List No 查詢:</label>
            <div class="flex gap-2">
                <input type="text" name="search_pl_no" value="<?php echo htmlspecialchars($search_pl_no ?? ''); ?>" 
                       class="flex-1 border border-gray-300 rounded p-2 focus:ring focus:ring-blue-300" placeholder="PL-...">
                <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded hover:bg-blue-700 font-bold shadow">🔍 搜尋</button>
            </div>
            
            <?php if (!empty($recent_lists)): ?>
                <div class="mt-3 text-sm text-gray-600">
                    <span class="font-bold">最近建立: </span>
                    <?php foreach ($recent_lists as $rec): ?>
                        <a href="?search_pl_no=<?php echo $rec['packing_list_no']; ?>" class="text-blue-500 underline ml-2 hover:text-blue-700">
                            <?php echo $rec['packing_list_no']; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($found_data): ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 bg-gray-50 p-4 rounded border border-gray-200">
             <div class="md:col-span-3 text-xs text-gray-500 mb-1 font-bold">✓ 系統已自動抓取工單資訊 (唯讀)</div>
             <div>
                <label class="block text-sm">Product</label>
                <input type="text" readonly value="<?php echo htmlspecialchars($manual_inputs['product']); ?>" class="mt-1 w-full border border-gray-300 bg-gray-100 rounded p-2 text-gray-600">
             </div>
             <div>
                <label class="block text-sm">Part No.</label>
                <input type="text" readonly value="<?php echo htmlspecialchars($manual_inputs['part_no']); ?>" class="mt-1 w-full border border-gray-300 bg-gray-100 rounded p-2 text-gray-600">
             </div>
             <div>
                <label class="block text-sm">Length (<?php echo htmlspecialchars($manual_inputs['unit']); ?>)</label>
                <input type="text" readonly value="<?php echo htmlspecialchars($manual_inputs['length']); ?>" class="mt-1 w-full border border-gray-300 bg-gray-100 rounded p-2 text-gray-600">
             </div>
             <div>
                <label class="block text-sm">Color</label>
                <input type="text" readonly value="<?php echo htmlspecialchars($manual_inputs['color']); ?>" class="mt-1 w-full border border-gray-300 bg-gray-100 rounded p-2 text-gray-600">
             </div>
             <div>
                <label class="block text-sm">Power</label>
                <input type="text" readonly value="<?php echo htmlspecialchars($manual_inputs['power']); ?>" class="mt-1 w-full border border-gray-300 bg-gray-100 rounded p-2 text-gray-600">
             </div>
        </div>
        <?php endif; ?>
    </form>
    
    <?php if ($found_data): ?>
        <div class="mt-6 text-center">
            <button onclick="window.print()" class="bg-green-600 text-white px-8 py-3 rounded-lg shadow-lg hover:bg-green-700 font-bold text-lg flex items-center justify-center mx-auto gap-2">🖨️ 列印 (Print)</button>
        </div>
    <?php endif; ?>
</div>

<?php if ($found_data): 
    $info = $found_data['info'];
    $ids = $found_data['steel_ids'];
    $total_items = count($ids); 
    
    $is_gen4 = (isset($info['project_type']) && $info['project_type'] === 'Gen4');
    
    $txt_title   = $is_gen4 ? '裝箱單' : 'Packing list';
    $txt_pl_no   = $is_gen4 ? '裝箱單號' : 'Packing List No';
    $txt_id      = $is_gen4 ? '浪板(ID)' : 'Roof Panel ID';
    $txt_barcode = $is_gen4 ? '條碼(Barcode)' : 'Barcode';
    $txt_length  = $is_gen4 ? '長度' : 'Length';
    $txt_color   = $is_gen4 ? '烤漆顏色' : 'Color';
    $txt_power   = $is_gen4 ? '額定功率' : 'Nominal<br>Power';
    $unit        = $manual_inputs['unit'];

    // 動態對齊 Class
    $align_class = $is_gen4 ? 'text-right' : '';
    $th_align_class = $is_gen4 ? 'th-right' : '';
?>
    <div class="packing-list-page shadow-lg text-black">
        
        <div class="mb-4">
            <?php if(file_exists('Picture1.png')): ?>
                <img src="Picture1.png" alt="AUO" style="height: 45px;">
            <?php else: ?>
                <div class="logo-img">AUO</div>
            <?php endif; ?>
        </div>

        <div class="text-center mb-8"><h1 class="text-2xl font-bold"><?php echo $txt_title; ?></h1></div>

        <div class="flex justify-between items-end mb-4">
            <div class="text-base leading-relaxed">
                <div>Product: <?php echo htmlspecialchars($manual_inputs['product']); ?></div>
                <div>Part No.: <?php echo htmlspecialchars($manual_inputs['part_no']); ?></div>
                <div>Quantity: <?php echo number_format($info['total_steel_count']); ?></div>
            </div>
        </div>
        
        <div class="flex justify-between items-end mb-4">
            <div class="flex items-start">
                <span class="mr-4 mt-2"><?php echo $txt_pl_no; ?>:</span>
                <div class="flex flex-col items-center">
                    <svg class="barcode-pl-render" data-value="<?php echo htmlspecialchars($info['packing_list_no']); ?>"></svg>
                    <div class="font-bold text-lg mt-1 tracking-wide"><?php echo htmlspecialchars($info['packing_list_no']); ?></div>
                </div>
            </div>
        </div>

        <table class="custom-table">
            <thead>
                <tr>
                    <th style="width: 28%;"><?php echo $txt_id; ?></th>
                    <th style="width: 30%;"><?php echo $txt_barcode; ?></th>
                    <th style="width: 14%;" class="<?php echo $th_align_class; ?>"><?php echo $txt_length; ?><br>(<?php echo htmlspecialchars($unit); ?>)</th>
                    <th style="width: 10%;" class="<?php echo $th_align_class; ?>"><?php echo $txt_color; ?></th>
                    <th style="width: 18%;" class="<?php echo $th_align_class; ?>"><?php echo $txt_power; ?><br>(W)</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                foreach ($ids as $i => $steel_id): 
                    $div_style = ($i === $total_items - 1) ? "" : "border-bottom: 1px solid #ccc;";
                ?>
                    <tr>
                        <td>
                            <div class="cell-content cell-content-left" style="<?php echo $div_style; ?>">
                                <?php echo htmlspecialchars($steel_id); ?>
                            </div>
                        </td>
                        <td>
                            <div class="cell-content" style="<?php echo $div_style; ?>">
                                <svg class="barcode-render" data-value="<?php echo htmlspecialchars($steel_id); ?>"></svg>
                            </div>
                        </td>
                        <td>
                            <div class="cell-content <?php echo $align_class; ?>" style="<?php echo $div_style; ?>">
                                <?php echo htmlspecialchars($manual_inputs['length']); ?>
                            </div>
                        </td>
                        <td>
                            <div class="cell-content <?php echo $align_class; ?>" style="<?php echo $div_style; ?>">
                                <?php echo htmlspecialchars($manual_inputs['color']); ?>
                            </div>
                        </td>
                        <td>
                            <div class="cell-content <?php echo $align_class; ?>" style="<?php echo $div_style; ?>">
                                <?php echo htmlspecialchars($manual_inputs['power']); ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    </div>
<?php endif; ?>

</body>
</html>