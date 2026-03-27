<?php
// htdocs/wo/project_list.php
include '../batchapp/db.php';

$message = '';
$search = $_GET['search'] ?? '';
// 接收日期區間參數 (用於資料庫查詢)
$date_start = $_GET['date_start'] ?? '';
$date_end = $_GET['date_end'] ?? '';

// 刪除邏輯
if (isset($_GET['delete_id'])) {
    $id = (int)$_GET['delete_id'];
    // 檢查是否有關聯工單
    $check = $conn->query("SELECT COUNT(*) FROM work_orders WHERE project_id = $id")->fetch_row()[0];
    if ($check > 0) {
        $message = "❌ Error: Cannot delete project with linked work orders. (中文: 無法刪除尚有關聯工單的專案)";
    } else {
        $conn->query("DELETE FROM projects WHERE id = $id");
        $message = "✅ Success: Project deleted. (中文: 專案已刪除)";
    }
}

// 查詢列表：動態組合搜尋條件
$sql = "SELECT p.*, COUNT(w.id) as wo_count 
        FROM projects p 
        LEFT JOIN work_orders w ON p.id = w.project_id 
        WHERE 1=1"; 

$params = [];
$types = "";

// 處理關鍵字搜尋
if ($search !== '') {
    $sql .= " AND (p.engineering_no LIKE ? 
               OR p.project_name LIKE ? 
               OR p.po_number LIKE ?
               OR p.project_type LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like]);
    $types .= "ssss";
}

// 處理日期區間搜尋 (假設日期欄位名稱為 created_at)
if ($date_start !== '') {
    $sql .= " AND DATE(p.created_at) >= ?";
    $params[] = $date_start;
    $types .= "s";
}

if ($date_end !== '') {
    $sql .= " AND DATE(p.created_at) <= ?";
    $params[] = $date_end;
    $types .= "s";
}

$sql .= " GROUP BY p.id ORDER BY p.id DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) die("SQL Error: " . $conn->error);

// 動態綁定參數
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$projects = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Project List | 專案清單</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 p-8">
    <div class="max-w-7xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-3xl font-bold text-gray-800">Project Management / 專案管理</h1>
            <a href="project_form.php" class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700">+ New Project / 新增專案</a>
        </div>
        
        <?php if ($message): ?>
            <div class="p-4 mb-4 rounded <?= strpos($message, '❌') !== false ? 'bg-red-100 text-red-700' : 'bg-blue-100 text-blue-700' ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="GET" action="project_list.php" class="mb-6 bg-gray-50 p-4 rounded border border-gray-200">
            <div class="flex flex-wrap gap-4 items-end">
                <div class="flex-1 min-w-[200px]">
                    <label class="block text-sm text-gray-600 mb-1">Keyword / 關鍵字</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search Eng No, Project, PO, Type..." class="border p-2 rounded w-full">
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
                        <a href="project_list.php" class="bg-gray-400 hover:bg-gray-500 text-white px-4 py-2 rounded flex items-center transition">Clear / 清除</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Eng. No / 工程編號</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Type / 類型</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Project Name / 工程名稱</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">PO Number / PO號碼</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">WO Count / 工單數</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions / 操作</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($projects)): ?>
                        <tr><td colspan="6" class="p-4 text-center text-gray-500">No projects found / 查無專案</td></tr>
                    <?php else: ?>
                        <?php foreach ($projects as $p): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-indigo-600"><?= htmlspecialchars($p['engineering_no']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <span class="px-2 py-1 rounded text-xs font-bold <?= ($p['project_type'] ?? 'Gen4') === 'USA' ? 'bg-blue-100 text-blue-700' : 'bg-purple-100 text-purple-700' ?>">
                                    <?= htmlspecialchars($p['project_type'] ?? 'Gen4') ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-700 font-bold">
                                <?= htmlspecialchars($p['project_name']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                <?= $p['po_number'] ? htmlspecialchars($p['po_number']) : '<span class="text-gray-400 italic">Pending</span>' ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-center">
                                <?php if($p['wo_count'] > 0): ?>
                                    <span class="bg-gray-200 text-gray-800 py-1 px-2 rounded-full text-xs font-bold"><?= $p['wo_count'] ?></span>
                                <?php else: ?>
                                    <span class="text-gray-300">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                                <a href="project_form.php?id=<?= $p['id'] ?>" class="text-indigo-600 hover:text-indigo-900">Edit/編輯</a>
                                <span class="text-gray-300">|</span>
                                <a href="?delete_id=<?= $p['id'] ?>" onclick="return confirm('Delete this project?\n確定刪除此專案?')" class="text-red-600 hover:text-red-900">Delete/刪除</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="mt-4 text-center">
            <a href="workorder_list.php" class="text-indigo-600 hover:underline">Go to Work Orders / 前往工單列表</a>
        </div>
    </div>
</body>
</html>