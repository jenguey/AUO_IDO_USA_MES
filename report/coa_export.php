<?php
// -------------------------------------------------------------------------
// [修正版 v9] COA 匯出 - AUO 格式 (新增多筆 Shipping No 查詢與匯出欄位)
// 修正重點：
// 1. 恢復 SN_9G 為必要條件
// 2. 以 SN_9B (匯流排條碼) 為基準，只抓取"有 SN_9G"且"時間最新"的一筆
// 3. 於報表末端加上 SN_9G、裝箱單、裝車單、車號
// 4. [新增] 支援多筆 Shipping No (SN_9B) 查詢，並新增 Shipping Pallet No, Carton No 欄位
// -------------------------------------------------------------------------

ob_start();
include '../batchapp/db.php';

// --- 取得工單選單資料 ---
$wo_options = [];
$wo_query = "SELECT DISTINCT order_no FROM work_orders where status = 'In Progress' ORDER BY id DESC ";
$wo_result = $conn->query($wo_query);
if ($wo_result) {
    while ($row = $wo_result->fetch_assoc()) {
        $wo_options[] = $row['order_no'];
    }
}

if (isset($_POST['action']) && $_POST['action'] === 'export') {
    
    ob_end_clean(); 
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=AUO_COA_Report_' . date('Ymd_His') . '.csv');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM
    
    // Header (新增最後2個欄位：Shipping Pallet No, Carton No)
    $headers = [
        'Shipping Date', 'Invoice No', 'Brand', 'Model Name', 'Part No', 
        'Serial No (9B)', 'Power', 'Pmax(W)', 'Vmpp(V)', 'Impp(A)', 
        'Voc(V)', 'Isc(A)', 'F.F.', 'Container No', 'Bill of loading no.', 
        'Inv no.', 'Metal Sheet ID', 'Total Length(mm)', 'Color',
        'SN_9G', 'Packing List No', 'Shipment No', 'Vehicle No',
        'Shipping Pallet No', 'Carton No'
    ];
    fputcsv($output, $headers);

    $filter_type = $_POST['filter_type'] ?? 'date';
    $sql = "";
    $params = [];
    $types = "";

    // 選取欄位 (新增 t2.`shipping pallet no`, t2.`carton no`)
    $select_cols = "
        DISTINCT
        DATE_FORMAT(t1.create_time, '%Y-%m-%d') as shipping_date,
        wo.order_no as invoice_no,
        'AUO' as brand,
        wo.product_name as model_name,
        wo.part_no,
        t1.sn_9b,
        wo.nominal_power as power,
        t2.PMAX_VALUE,
        t2.VMP,
        t2.IMP,
        t2.VOC,
        t2.ICS,
        t2.FF,
        t2.container_no as container_no,
        t2.bill_of_loading_no as bl_no,
        t2.inv_no as inv_no_2,
        t1.metal_sheet_id,
        wo.length,
        wo.color,
        t1.sn_9g,
        pl.packing_list_no,
        s.shipment_no,
        s.vehicle_no,
        t2.`shipping pallet no`,
        t2.`carton no`
    ";

    /**
     * [品質控管邏輯]
     * 只有當有檢測報告且為 NG，或有 Defect 且被 Hold 時才過濾。
     */
    $join_quality_controls = "
        LEFT JOIN (
            SELECT t.STEEL_ID, t.Inspenction_Reasult
            FROM inspenction_report t
            INNER JOIN (
                SELECT STEEL_ID, MAX(Create_Time) as max_time
                FROM inspenction_report
                GROUP BY STEEL_ID
            ) tm ON t.STEEL_ID = tm.STEEL_ID AND t.Create_Time = tm.max_time
        ) ir ON t1.metal_sheet_id = ir.STEEL_ID

        LEFT JOIN (
            SELECT d.steel_id, d.final_rejudge
            FROM defect_logs d
            INNER JOIN (
                SELECT steel_id, MAX(id) as max_id
                FROM defect_logs
                GROUP BY steel_id
            ) dm ON d.steel_id = dm.steel_id AND d.id = dm.max_id
        ) dl ON t1.metal_sheet_id = dl.steel_id
    ";

    $where_quality_controls = "
        AND (ir.Inspenction_Reasult IS NULL OR ir.Inspenction_Reasult != 'NG')
        AND (dl.steel_id IS NULL OR dl.final_rejudge = 'Un-hold')
    ";

    /**
     * [核心邏輯]
     * 1. 內層子查詢：先找出每個 SN_9B 最新的一筆時間，但【前提是該筆資料必須有 SN_9G】。
     */
    $base_query = "
        FROM `el_report_data` AS t1
        
        INNER JOIN (
            SELECT sn_9b, MAX(create_time) as max_test_time
            FROM el_report_data
            WHERE sn_9g <> '' AND sn_9g IS NOT NULL 
            GROUP BY sn_9b
        ) t1_latest ON t1.sn_9b = t1_latest.sn_9b AND t1.create_time = t1_latest.max_test_time

        LEFT JOIN `glass_info_f` AS t2 ON t1.sn_9b = t2.`shipping no`
        
        LEFT JOIN `steel_ids` AS si ON t1.metal_sheet_id = si.steel_id_no COLLATE utf8mb4_unicode_ci
        LEFT JOIN `work_orders` AS wo ON si.work_order_id = wo.id
        
        LEFT JOIN `packing_list_details` AS pld ON si.steel_id_no = pld.steel_id_no COLLATE utf8mb4_unicode_ci
        LEFT JOIN `packing_lists` AS pl ON pld.packing_list_id = pl.id
        LEFT JOIN `shipment_details` AS sd ON pl.packing_list_no = sd.packing_list_no COLLATE utf8mb4_unicode_ci
        LEFT JOIN `shipments` AS s ON sd.shipment_id = s.id
        
        $join_quality_controls
    ";

    try {
        // 共用的 WHERE 條件：t1 本身也必須有 SN_9G (雙重保險)
        $common_where = "AND t1.sn_9g <> '' AND t1.sn_9g IS NOT NULL";

        if ($filter_type === 'date') {
            $start_date = $_POST['start_date'] ?? '';
            $end_date = $_POST['end_date'] ?? '';
            if (empty($start_date) || empty($end_date)) throw new Exception("請選擇日期");
            
            $start_time = $start_date . " 00:00:00";
            $end_time = $end_date . " 23:59:59";

            $sql = "SELECT $select_cols $base_query 
                    WHERE t1.create_time BETWEEN ? AND ? 
                    $common_where
                    $where_quality_controls 
                    ORDER BY t1.create_time ASC";
            $params = [$start_time, $end_time];
            $types = "ss";

        } elseif ($filter_type === 'work_order') {
            $order_no = $_POST['order_no'] ?? '';
            if (empty($order_no)) throw new Exception("請選擇工單");

            $sql = "SELECT $select_cols $base_query 
                    WHERE wo.order_no = ?
                    $common_where
                    $where_quality_controls 
                    ORDER BY t1.create_time ASC";
            $params = [$order_no];
            $types = "s";

        } elseif ($filter_type === 'shipment') {
            $shipment_no = trim($_POST['shipment_no'] ?? '');
            if (empty($shipment_no)) throw new Exception("請輸入出車單號");

            $subquery_shipment = "
                SELECT pld.steel_id_no
                FROM shipments s
                JOIN shipment_details sd ON s.id = sd.shipment_id
                JOIN packing_lists pl ON sd.packing_list_no = pl.packing_list_no
                JOIN packing_list_details pld ON pl.id = pld.packing_list_id
                WHERE s.shipment_no = ?
            ";

            $sql = "SELECT $select_cols $base_query 
                    WHERE t1.metal_sheet_id COLLATE utf8mb4_unicode_ci IN ($subquery_shipment)
                    $common_where
                    $where_quality_controls 
                    ORDER BY t1.create_time ASC";
            $params = [$shipment_no];
            $types = "s";
            
        } elseif ($filter_type === 'shipping_no') {
            // [新增] 依多筆 Shipping No 查詢
            $shipping_nos_raw = trim($_POST['shipping_nos'] ?? '');
            if (empty($shipping_nos_raw)) throw new Exception("請輸入至少一筆 Shipping No");

            // 支援使用換行、逗號或空白分隔
            $shipping_nos_array = preg_split('/[\s,]+/', $shipping_nos_raw);
            $shipping_nos_array = array_filter($shipping_nos_array); // 移除空字串

            if (empty($shipping_nos_array)) throw new Exception("無效的 Shipping No 格式");

            // 產生 prepared statement 用的 ? 佔位符
            $placeholders = implode(',', array_fill(0, count($shipping_nos_array), '?'));

            // 這裡使用 t1.sn_9b 因為它與 t2.`shipping no` 已在 $base_query JOIN，查 t1.sn_9b 效率較好
            $sql = "SELECT $select_cols $base_query 
                    WHERE t1.sn_9b IN ($placeholders)
                    $common_where
                    $where_quality_controls 
                    ORDER BY t1.create_time ASC";
            
            $params = array_values($shipping_nos_array);
            $types = str_repeat("s", count($params));
        }

        if (!empty($sql)) {
            $stmt = $conn->prepare($sql);
            if ($params) $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                // (新增寫入最後兩個欄位：shipping pallet no, carton no)
                fputcsv($output, [
                    $row['shipping_date'], $row['invoice_no'], $row['brand'], $row['model_name'],
                    $row['part_no'], $row['sn_9b'], $row['power'], $row['PMAX_VALUE'],
                    $row['VMP'], $row['IMP'], $row['VOC'], $row['ICS'], $row['FF'],
                    $row['container_no'], $row['bl_no'], $row['inv_no_2'],
                    $row['metal_sheet_id'], $row['length'], $row['color'],
                    $row['sn_9g'], $row['packing_list_no'], $row['shipment_no'], $row['vehicle_no'],
                    $row['shipping pallet no'], $row['carton no']
                ]);
            }
            $stmt->close();
        }

    } catch (Exception $e) {
        fputcsv($output, ['Error: ' . $e->getMessage()]);
    }
    
    fclose($output);
    exit; 
}
ob_end_flush();
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>COA 資料匯出 (AUO Format)</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>.card-shadow { box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06); }</style>
</head>
<body class="bg-gray-100 min-h-screen p-6 font-sans text-gray-800">

    <div class="max-w-3xl mx-auto mt-10">
        <div class="bg-white rounded-lg card-shadow overflow-hidden">
            <div class="bg-gradient-to-r from-blue-600 to-blue-800 px-6 py-4 flex justify-between items-center">
                <div>
                    <h1 class="text-xl font-bold text-white flex items-center">
                        <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        COA 資料匯出 (AUO Format)
                    </h1>
                    <p class="text-blue-200 text-sm mt-1">匯出良品資料 (SN_9G 為必要條件)</p>
                </div>
                <a href="import_steel.php" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded hover:bg-gray-50 transition shadow-sm font-medium text-sm whitespace-nowrap">匯入資料</a>
            </div>

            <form action="" method="POST" class="p-8">
                <input type="hidden" name="action" value="export">

                <div class="mb-6">
                    <label class="block text-sm font-bold text-gray-700 mb-3">請選擇匯出方式：</label>
                    <div class="flex flex-col space-y-3 sm:flex-row sm:space-y-0 sm:space-x-6 flex-wrap">
                        <label class="inline-flex items-center cursor-pointer">
                            <input type="radio" name="filter_type" value="date" checked onclick="toggleMode('date')" class="form-radio h-5 w-5 text-blue-600">
                            <span class="ml-2">📅 依時間區間</span>
                        </label>
                        <label class="inline-flex items-center cursor-pointer">
                            <input type="radio" name="filter_type" value="work_order" onclick="toggleMode('work_order')" class="form-radio h-5 w-5 text-blue-600">
                            <span class="ml-2">📋 依工單編號</span>
                        </label>
                        <label class="inline-flex items-center cursor-pointer mt-2 sm:mt-0">
                            <input type="radio" name="filter_type" value="shipment" onclick="toggleMode('shipment')" class="form-radio h-5 w-5 text-blue-600">
                            <span class="ml-2">🚚 依出車單號</span>
                        </label>
                        <label class="inline-flex items-center cursor-pointer mt-2 sm:mt-0">
                            <input type="radio" name="filter_type" value="shipping_no" onclick="toggleMode('shipping_no')" class="form-radio h-5 w-5 text-blue-600">
                            <span class="ml-2">📦 依 Shipping No (多筆)</span>
                        </label>
                    </div>
                </div>

                <div class="border-t border-gray-200 my-6"></div>

                <div id="block_date" class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">起始日期 (From)</label>
                            <input type="date" name="start_date" value="<?php echo date('Y-m-d'); ?>" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">結束日期 (To)</label>
                            <input type="date" name="end_date" value="<?php echo date('Y-m-d'); ?>" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:outline-none">
                        </div>
                    </div>
                </div>

                <div id="block_work_order" class="hidden space-y-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1">選擇工單 (Order No)</label>
                        <div class="relative">
                            <select name="order_no" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:outline-none appearance-none bg-white">
                                <option value="" disabled selected>-- 請選擇工單 --</option>
                                <?php foreach ($wo_options as $wo): ?>
                                    <option value="<?php echo htmlspecialchars($wo); ?>"><?php echo htmlspecialchars($wo); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/></svg>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="block_shipment" class="hidden space-y-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1">出車單號 (Shipment No)</label>
                        <div class="relative">
                            <input type="text" name="shipment_no" 
                                   placeholder="請輸入或掃描出車單號"
                                   class="w-full border border-gray-300 rounded-md px-3 py-2 pl-10 focus:ring-2 focus:ring-blue-500 focus:outline-none">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center px-3 text-gray-500">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="block_shipping_no" class="hidden space-y-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Shipping No (支援多筆，請以換行、空白或逗號分隔)</label>
                        <textarea name="shipping_nos" rows="4" 
                                  placeholder="例如：&#10;SN001&#10;SN002&#10;SN003" 
                                  class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:outline-none"></textarea>
                    </div>
                </div>

                <div class="mt-8">
                    <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-4 rounded-lg shadow transition duration-200 flex justify-center items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                        下載 AUO 格式 CSV
                    </button>
                </div>
            </form>
        </div>
        <div class="text-center mt-6 text-gray-400 text-sm">&copy; COA Report Generator</div>
    </div>

    <script>
        function toggleMode(mode) {
            document.getElementById('block_date').classList.add('hidden');
            document.getElementById('block_work_order').classList.add('hidden');
            document.getElementById('block_shipment').classList.add('hidden');
            document.getElementById('block_shipping_no').classList.add('hidden'); // 隱藏新區塊

            if (mode === 'date') {
                document.getElementById('block_date').classList.remove('hidden');
            } else if (mode === 'work_order') {
                document.getElementById('block_work_order').classList.remove('hidden');
            } else if (mode === 'shipment') {
                document.getElementById('block_shipment').classList.remove('hidden');
                setTimeout(() => document.querySelector('input[name="shipment_no"]').focus(), 100);
            } else if (mode === 'shipping_no') {
                // 顯示新區塊並對焦
                document.getElementById('block_shipping_no').classList.remove('hidden');
                setTimeout(() => document.querySelector('textarea[name="shipping_nos"]').focus(), 100);
            }
        }
    </script>
</body>
</html>