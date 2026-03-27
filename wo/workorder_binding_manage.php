<?php
// 文件路徑: USA/wo/workorder_binding_manage.php
// 功能: 查詢工單綁定狀況，並允許刪除錯誤的綁定記錄 (下拉選單版)

include '../batchapp/db.php';

$message = '';
$wo_info = null;
$bindings = [];
$wo_no = $_GET['wo_no'] ?? '';
$wo_no = trim($wo_no);

// --- 1. 預先撈取所有工單供下拉選單使用 ---
$wo_options = [];
try {
    $sql_list = "SELECT order_no, status FROM work_orders ORDER BY id DESC";
    $res_list = $conn->query($sql_list);
    if ($res_list) {
        while ($row = $res_list->fetch_assoc()) {
            $wo_options[] = $row;
        }
    }
} catch (Exception $e) {
    $message = "❌ Error loading work orders: " . $e->getMessage();
}

// --- 2. 處理刪除請求 (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    try {
        $binding_id = intval($_POST['binding_id']);
        $current_wo_no = $_POST['current_wo_no'];
        
        if ($binding_id > 0) {
            $sql_del = "DELETE FROM material_bindings WHERE id = ?";
            $stmt_del = $conn->prepare($sql_del);
            $stmt_del->bind_param('i', $binding_id);
            
            if ($stmt_del->execute()) {
                $message = "✅ Success: Binding record deleted. (中文: 成功刪除綁定記錄。)";
            } else {
                throw new Exception("Delete failed: " . $stmt_del->error);
            }
            $stmt_del->close();
        }
        
        // 刪除後保持在當前工單頁面
        $wo_no = $current_wo_no;
        
    } catch (Exception $e) {
        $message = "❌ Error: " . $e->getMessage();
    }
}

// --- 3. 處理查詢請求 (GET or after POST) ---
if (!empty($wo_no)) {
    try {
        // 獲取工單資訊
        $sql_wo = "SELECT * FROM work_orders WHERE order_no = ?";
        $stmt_wo = $conn->prepare($sql_wo);
        $stmt_wo->bind_param('s', $wo_no);
        $stmt_wo->execute();
        $res_wo = $stmt_wo->get_result();
        
        if ($res_wo->num_rows > 0) {
            $wo_info = $res_wo->fetch_assoc();
            $wo_id = $wo_info['id'];
            
            // 獲取該工單的綁定列表
            $sql_bind = "SELECT * FROM material_bindings WHERE work_order_id = ? ORDER BY bind_time DESC";
            $stmt_bind = $conn->prepare($sql_bind);
            $stmt_bind->bind_param('i', $wo_id);
            $stmt_bind->execute();
            $res_bind = $stmt_bind->get_result();
            
            while ($row = $res_bind->fetch_assoc()) {
                $bindings[] = $row;
            }
            $stmt_bind->close();
        } else {
            if (empty($message)) {
                $message = "⚠️ Work Order '{$wo_no}' not found.";
            }
        }
        $stmt_wo->close();
        
    } catch (Exception $e) {
        $message = "❌ System Error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Binding Management / 綁料管理</title>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <script>
        function confirmDelete(barcode) {
            return confirm("Are you sure you want to delete material: " + barcode + "?\n(確定要刪除材料: " + barcode + " 嗎？)");
        }
    </script>
</head>
<body class="bg-gray-100 p-4 md:p-8 font-sans">
    <div class="max-w-5xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        
        <div class="mb-6 border-b pb-4 flex justify-between items-center">
            <h1 class="text-2xl font-bold text-gray-800 flex items-center">
                <svg class="w-8 h-8 mr-2 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                Binding Management / 綁料管理
            </h1>
            <a href="workorder_binding.php<?php echo $wo_no ? '?wo_no='.urlencode($wo_no) : ''; ?>" class="text-indigo-600 hover:text-indigo-800 font-medium text-sm flex items-center">
                &larr; Back to Binding (返回綁料)
            </a>
        </div>

        <?php if ($message): ?>
            <div class="p-4 mb-6 text-sm rounded-lg border-l-4 <?php 
                if (strpos($message, '✅') !== false) echo 'bg-green-50 border-green-500 text-green-700';
                else if (strpos($message, '❌') !== false) echo 'bg-red-50 border-red-500 text-red-700';
                else echo 'bg-yellow-50 border-yellow-500 text-yellow-700';
            ?>">
                <?php echo nl2br(htmlspecialchars($message)); ?>
            </div>
        <?php endif; ?>

        <form method="GET" action="workorder_binding_manage.php" class="bg-gray-50 p-6 rounded-lg mb-8 shadow-inner border border-gray-200">
            <label for="wo_no" class="block text-sm font-medium text-gray-700 mb-2">
                Select Work Order / 選擇工單
            </label>
            <div class="flex gap-4">
                <div class="relative flex-grow">
                    <select name="wo_no" id="wo_no" onchange="this.form.submit()"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3 border text-lg appearance-none bg-white">
                        <option value="" disabled <?php echo empty($wo_no) ? 'selected' : ''; ?>>-- Please Select Work Order / 請選擇工單 --</option>
                        
                        <?php foreach ($wo_options as $opt): ?>
                            <option value="<?php echo htmlspecialchars($opt['order_no']); ?>" 
                                <?php echo ($wo_no === $opt['order_no']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($opt['order_no']); ?> 
                                <?php if($opt['status']) echo " ({$opt['status']})"; ?>
                            </option>
                        <?php endforeach; ?>
                        
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-gray-500">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </div>
                </div>
                
                <button type="submit" class="px-6 py-3 border border-transparent text-lg font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700">
                    Query / 查詢
                </button>
            </div>
        </form>

        <?php if ($wo_info): ?>
            <div class="bg-blue-50 p-4 rounded-lg border border-blue-200 mb-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <span class="text-xs text-blue-500 uppercase font-bold">Work Order No.</span>
                        <div class="text-xl font-bold text-blue-900"><?php echo htmlspecialchars($wo_info['order_no']); ?></div>
                    </div>
                    <div>
                        <span class="text-xs text-blue-500 uppercase font-bold">Quantity</span>
                        <div class="text-xl font-bold text-blue-900"><?php echo number_format($wo_info['quantity']); ?></div>
                    </div>
                    <div>
                         <span class="text-xs text-blue-500 uppercase font-bold">Status</span>
                         <div class="text-xl font-bold text-blue-900"><?php echo htmlspecialchars($wo_info['status']); ?></div>
                    </div>
                </div>
            </div>

            <h2 class="text-xl font-semibold text-gray-700 mb-4 flex justify-between items-center">
                <span>Bound Materials / 已綁定材料清單</span>
                <span class="bg-gray-200 text-gray-700 px-3 py-1 rounded-full text-sm"><?php echo count($bindings); ?> items</span>
            </h2>

            <div class="overflow-x-auto border border-gray-200 rounded-lg shadow-sm">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Material Barcode</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Material Name</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Bind Time</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($bindings)): ?>
                            <tr>
                                <td colspan="4" class="px-6 py-10 text-center text-gray-500 italic">
                                    No materials bound yet. / 尚未綁定任何材料。
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($bindings as $bind): ?>
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900 font-mono"><?php echo htmlspecialchars($bind['material_barcode']); ?></div>
                                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($bind['material_type'] ?? '-'); ?></div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm text-gray-900"><?php echo htmlspecialchars($bind['material_name'] ?? 'N/A'); ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-500"><?php echo date('Y-m-d H:i:s', strtotime($bind['bind_time'])); ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <form method="POST" action="workorder_binding_manage.php" onsubmit="return confirmDelete('<?php echo htmlspecialchars($bind['material_barcode']); ?>');" class="inline">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="binding_id" value="<?php echo $bind['id']; ?>">
                                        <input type="hidden" name="current_wo_no" value="<?php echo htmlspecialchars($wo_no); ?>">
                                        <button type="submit" class="text-red-600 hover:text-red-900 bg-red-50 hover:bg-red-100 px-3 py-1 rounded border border-red-200 transition-colors">
                                            Delete / 刪除
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </div>
</body>
</html>