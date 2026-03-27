<?php
// htdocs/wo/workorder_list.php

// 開啟錯誤報告
error_reporting(E_ALL);
ini_set('display_errors', 1);

include '../batchapp/db.php';

// 接收搜尋參數
$search = $_GET['search'] ?? '';
$date_start = $_GET['date_start'] ?? '';
$date_end = $_GET['date_end'] ?? '';

// 刪除邏輯
if (isset($_GET['delete_id'])) {
    $id = (int)$_GET['delete_id'];
    $conn->query("DELETE FROM work_orders WHERE id = $id");
    header("Location: workorder_list.php?msg=deleted");
    exit;
}

// 查詢邏輯：動態組合搜尋條件
// 加上 1=1 方便動態串接 AND 條件
$sql = "SELECT w.*, p.project_name, p.engineering_no, p.project_type 
        FROM work_orders w 
        LEFT JOIN projects p ON w.project_id = p.id 
        WHERE 1=1";

$params = [];
$types = "";

// 處理關鍵字搜尋 (5個欄位)
if ($search !== '') {
    $sql .= " AND (w.order_no LIKE ? 
               OR p.engineering_no LIKE ? 
               OR p.project_name LIKE ?
               OR w.product_name LIKE ?
               OR w.part_no LIKE ?)";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like, $like);
    $types .= "sssss";
}

// 處理日期區間搜尋 (假設工單的建立日期欄位為 created_at)
if ($date_start !== '') {
    $sql .= " AND DATE(w.created_at) >= ?";
    $params[] = $date_start;
    $types .= "s";
}

if ($date_end !== '') {
    $sql .= " AND DATE(w.created_at) <= ?";
    $params[] = $date_end;
    $types .= "s";
}

$sql .= " ORDER BY w.id DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) die("SQL Error: " . $conn->error);

// 動態綁定參數
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$orders = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>Work Order List</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 p-8">
    <div class="max-w-7xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-3xl font-bold text-gray-800">Work Orders / 工單列表</h1>
            <a href="workorder_form.php" class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700">+ New Work Order / 建立工單</a>
        </div>
        
        <?php if(isset($_GET['msg'])): ?>
            <div class="bg-green-100 text-green-700 p-3 rounded mb-4 font-bold">
                <?= $_GET['msg'] === 'deleted' ? 'Deleted successfully / 刪除成功' : 'Saved successfully / 儲存成功' ?>
            </div>
        <?php endif; ?>

        <form method="GET" action="workorder_list.php" class="mb-6 bg-gray-50 p-4 rounded border border-gray-200">
            <div class="flex flex-wrap gap-4 items-end">
                <div class="flex-1 min-w-[250px]">
                    <label class="block text-sm text-gray-600 mb-1">Keyword / 關鍵字</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search Order No, Project, Product Name..." class="border p-2 rounded w-full">
                </div>

                <div>
                    <label class="block text-sm text-gray-600 mb-1">Start Date / 開始日期</label>
                    <input type="date" name="date_start" value="" class="border p-2 rounded w-full">
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">End Date / 結束日期</label>
                    <input type="date" name="date_end" value="" class="border p-2 rounded w-full">
                </div>

                <div class="flex gap-2">
                    <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-2 rounded font-bold transition">Search / 搜尋</button>
                    <?php if($search !== '' || $date_start !== '' || $date_end !== ''): ?>
                        <a href="workorder_list.php" class="bg-gray-400 hover:bg-gray-500 text-white px-4 py-2 rounded flex items-center transition">Clear / 清除</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Order No / 工單號</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Project / 專案</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Product Info / 產品規格</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Plate Type / 版型</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Qty / 數量</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Status / 狀態</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Action</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($orders)): ?>
                        <tr><td colspan="7" class="p-4 text-center text-gray-500">No data found / 查無資料</td></tr>
                    <?php else: ?>
                        <?php foreach ($orders as $o): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2 font-bold text-indigo-600 align-middle">
                                <?= htmlspecialchars($o['order_no']) ?>
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-600 align-middle">
                                <?php if ($o['engineering_no']): ?>
                                    <div class="font-bold text-gray-700"><?= htmlspecialchars($o['project_name']) ?></div>
                                    <div class="text-xs text-gray-400"><?= htmlspecialchars($o['engineering_no']) ?></div>
                                <?php else: ?>
                                    <span class="text-gray-400 italic">-- No Project --</span>
                                <?php endif; ?>
                            </td>
                            
                            <td class="px-4 py-2 text-sm text-gray-600 align-middle">
                                <?php if (!empty($o['product_name'])): ?>
                                    <div class="font-bold text-gray-800"><?= htmlspecialchars($o['product_name']) ?></div>
                                    <?php if(!empty($o['part_no'])): ?>
                                        <div class="text-xs text-blue-600">PN: <?= htmlspecialchars($o['part_no']) ?></div>
                                    <?php endif; ?>
                                    <div class="text-xs text-gray-500 mt-1">
                                        <?php 
                                            // 串接顯示：長度 / 顏色 / 功率，如果沒有值就不顯示對應的分隔線
                                            $specs = [];
                                            // 根據專案類型判斷單位
                                            $unit = (isset($o['project_type']) && $o['project_type'] === 'Gen4') ? 'mm' : 'ft';
                                            
                                            if (!empty($o['length'])) $specs[] = $o['length'] . $unit;
                                            if (!empty($o['color'])) $specs[] = $o['color'];
                                            if (!empty($o['nominal_power'])) $specs[] = $o['nominal_power'] . 'W';
                                            echo htmlspecialchars(implode(' / ', $specs));
                                        ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-gray-300">-</span>
                                <?php endif; ?>
                            </td>

                            <td class="px-4 py-2 text-sm font-bold text-center align-middle">
                                <?= sprintf('%03d', $o['plate_type']) ?>
                            </td>
                            
                             <td class="px-4 py-2 text-sm text-center align-middle">
                                <?= $o['quantity'] ?>
                            </td>
                            <td class="px-4 py-2 align-middle">
                                <span class="px-2 py-1 rounded text-xs text-white 
                                    <?= match($o['status']) { 'Completed' => 'bg-green-500', 'In Progress' => 'bg-blue-500', 'Cancelled' => 'bg-red-500', default => 'bg-yellow-500' } ?>">
                                    <?= $o['status'] ?>
                                </span>
                            </td>
                            <td class="px-4 py-2 text-sm align-middle space-x-2">
                                <a href="workorder_form.php?id=<?= $o['id'] ?>" class="text-indigo-600 hover:text-indigo-900 font-medium">Edit</a>
                                <span class="text-gray-300">|</span>
                                <a href="?delete_id=<?= $o['id'] ?>" onclick="return confirm('Confirm delete?\n確定刪除工單 <?= $o['order_no'] ?>?')" class="text-red-600 hover:text-red-900 font-medium">Del</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <div class="mt-6 flex space-x-4 border-t pt-4">
            <a href="steel_id_print.php" class="text-blue-600 font-bold hover:underline">→ Go to Print / 列印 ID</a>
            <a href="workorder_binding.php" class="text-blue-600 font-bold hover:underline">→ Go to Binding / 綁定材料</a>
            <a href="project_list.php" class="text-gray-500 hover:text-gray-700">Go to Projects / 專案列表</a>
        </div>
    </div>
</body>
</html>