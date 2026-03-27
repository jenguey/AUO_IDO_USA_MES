<?php
// --- cancel_packing.php : 取消打包/刪除裝箱單 (含出貨檢查版) ---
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

$search_pl_no = get_param('search_pl_no');
$action = get_param('action');
$msg = '';
$msg_type = ''; // success or error
$found_data = null;

// --- 處理刪除邏輯 ---
if ($action === 'delete' && $search_pl_no && $conn) {
    $conn->begin_transaction();
    try {
        // 1. 檢查該單號是否存在
        $stmt_check = $conn->prepare("SELECT id, packing_list_no FROM packing_lists WHERE packing_list_no = ?");
        $stmt_check->bind_param("s", $search_pl_no);
        $stmt_check->execute();
        $res_check = $stmt_check->get_result();
        
        if ($row = $res_check->fetch_assoc()) {
            $pl_id = $row['id'];
            $pl_no_db = $row['packing_list_no'];
            
            // --- [新增防護]：檢查是否已經被裝車出貨 ---
            // 檢查 shipment_details 表中是否有此單號
            $check_ship_sql = "SELECT s.shipment_no 
                               FROM shipment_details sd
                               JOIN shipments s ON sd.shipment_id = s.id
                               WHERE sd.packing_list_no = ? 
                               LIMIT 1";
            $stmt_ship = $conn->prepare($check_ship_sql);
            $stmt_ship->bind_param("s", $pl_no_db);
            $stmt_ship->execute();
            $res_ship = $stmt_ship->get_result();

            if ($ship_row = $res_ship->fetch_assoc()) {
                // 如果找到關聯，拋出異常，禁止刪除
                throw new Exception("⛔ 無法刪除！此裝箱單已包含在出貨單 **{$ship_row['shipment_no']}** 中。<br>請先刪除出貨單或修改出貨內容，才可取消此打包。");
            }
            $stmt_ship->close();
            // -------------------------------------------

            // 2. 刪除明細 (packing_list_details)
            $stmt_del_details = $conn->prepare("DELETE FROM packing_list_details WHERE packing_list_id = ?");
            $stmt_del_details->bind_param("i", $pl_id);
            $stmt_del_details->execute();
            
            // 3. 刪除主表 (packing_lists)
            $stmt_del_main = $conn->prepare("DELETE FROM packing_lists WHERE id = ?");
            $stmt_del_main->bind_param("i", $pl_id);
            $stmt_del_main->execute();

            $conn->commit();
            
            $msg = "✅ 成功刪除裝箱單：<strong>{$search_pl_no}</strong>，相關 Steel ID 已釋放可重新打包。";
            $msg_type = 'success';
            $search_pl_no = ''; // 清空搜尋欄
        } else {
            throw new Exception("找不到該單號，可能已被刪除。");
        }
        $stmt_check->close();
    } catch (Exception $e) {
        $conn->rollback();
        // 顯示錯誤訊息
        $msg = $e->getMessage();
        $msg_type = 'error';
    }
}

// --- 處理搜尋邏輯 ---
if ($search_pl_no && $conn && empty($msg)) { 
    $sql_pl = "
        SELECT pl.id, pl.packing_list_no, pl.total_steel_count, pl.created_at, w.order_no
        FROM packing_lists pl
        LEFT JOIN work_orders w ON pl.work_order_id = w.id
        WHERE pl.packing_list_no = ?
    ";
    $stmt = $conn->prepare($sql_pl);
    $stmt->bind_param("s", $search_pl_no);
    $stmt->execute();
    $res = $stmt->get_result();
    
    if ($pl_row = $res->fetch_assoc()) {
        $pl_id = $pl_row['id'];
        
        // 撈取 Steel IDs 供確認
        $sql_details = "SELECT steel_id_no FROM packing_list_details WHERE packing_list_id = ?";
        $stmt_d = $conn->prepare($sql_details);
        $stmt_d->bind_param("i", $pl_id);
        $stmt_d->execute();
        $res_d = $stmt_d->get_result();
        
        $steel_ids = [];
        while ($row_d = $res_d->fetch_assoc()) {
            $steel_ids[] = $row_d['steel_id_no'];
        }
        
        $found_data = [
            'info' => $pl_row,
            'steel_ids' => $steel_ids
        ];
        $stmt_d->close();
    } else {
        $msg = "⚠️ 找不到單號： " . htmlspecialchars($search_pl_no);
        $msg_type = 'error';
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cancel Packing List</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; background-color: #f3f4f6; }
    </style>
</head>
<body class="p-4">

<div class="max-w-3xl mx-auto bg-white p-6 rounded-lg shadow-xl mb-8">
    <div class="flex justify-between items-center border-b pb-4 mb-4">
        <h1 class="text-2xl font-bold text-red-700">🗑️ 取消打包 / Cancel Packing</h1>
        <div class="space-x-4">
            <a href="batch_packing.php" class="text-indigo-600 underline hover:text-indigo-800">
                &larr; Back to Packing
            </a>
        </div>
    </div>
    
    <?php if ($msg): ?>
        <div class="<?php echo $msg_type === 'success' ? 'bg-green-100 border-green-400 text-green-700' : 'bg-red-100 border-red-400 text-red-700'; ?> border px-4 py-3 rounded relative mb-6">
            <span class="block sm:inline"><?php echo $msg; ?></span>
        </div>
    <?php endif; ?>

    <form method="GET" action="" class="mb-6">
        <label class="block text-sm font-bold text-gray-700 mb-2">輸入要取消的 Packing List No:</label>
        <div class="flex gap-2">
            <input type="text" name="search_pl_no" value="<?php echo htmlspecialchars($search_pl_no ?? ''); ?>" 
                   class="flex-1 border border-gray-300 rounded p-2 focus:ring focus:ring-red-300" 
                   placeholder="PL-202XXXXX-XXXX" required>
            <button type="submit" class="bg-gray-600 text-white px-6 py-2 rounded hover:bg-gray-700 font-bold shadow">
                🔍 搜尋單據
            </button>
        </div>
    </form>
    
    <?php if ($found_data): 
        $info = $found_data['info'];
        $ids = $found_data['steel_ids'];
    ?>
        <div class="border-t pt-4">
            <div class="bg-red-50 border border-red-200 rounded p-4 mb-4">
                <h3 class="font-bold text-lg text-red-800 mb-2">⚠️ 確認刪除此裝箱單？</h3>
                <p class="text-sm text-red-600 mb-4">
                    刪除後，該單號將失效，且下列 <strong><?php echo count($ids); ?></strong> 筆 Steel ID 將被釋放，可重新進行打包。
                </p>
                
                <div class="grid grid-cols-2 gap-4 text-sm mb-4">
                    <div><span class="font-bold">單號：</span> <?php echo htmlspecialchars($info['packing_list_no']); ?></div>
                    <div><span class="font-bold">工單：</span> <?php echo htmlspecialchars($info['order_no'] ?? 'N/A'); ?></div>
                    <div><span class="font-bold">建立時間：</span> <?php echo htmlspecialchars($info['created_at']); ?></div>
                    <div><span class="font-bold">總數量：</span> <?php echo htmlspecialchars($info['total_steel_count']); ?></div>
                </div>

                <form method="POST" action="" onsubmit="return confirm('確定要永久刪除此裝箱單嗎？(Are you sure?)');">
                    <input type="hidden" name="search_pl_no" value="<?php echo htmlspecialchars($info['packing_list_no']); ?>">
                    <input type="hidden" name="action" value="delete">
                    <button type="submit" class="w-full bg-red-600 text-white py-3 rounded hover:bg-red-700 font-bold shadow-lg text-lg">
                        🚨 確認取消 / DELETE
                    </button>
                </form>
            </div>

            <div class="bg-gray-50 p-4 rounded border border-gray-200">
                <h4 class="font-bold text-gray-700 mb-2">包含的項目 (<?php echo count($ids); ?>):</h4>
                <div class="max-h-60 overflow-y-auto bg-white border border-gray-300 rounded p-2">
                    <ul class="grid grid-cols-2 md:grid-cols-3 gap-2 text-sm text-gray-600">
                        <?php foreach ($ids as $id): ?>
                            <li class="border-b border-gray-100 py-1"><?php echo htmlspecialchars($id); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>