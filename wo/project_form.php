<?php
// htdocs/wo/project_form.php
include '../batchapp/db.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
// 初始化陣列，加入 project_type，預設為 USA
$project = [
    'id' => 0, 
    'engineering_no' => '', 
    'project_name' => '', 
    'po_number' => '',
    'project_type' => 'USA'
];
$is_edit = false;
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)$_POST['id'];
    $name = trim($_POST['project_name']);
    $po = trim($_POST['po_number']);
    // 接收類型，若無值則預設為 USA
    $type = $_POST['project_type'] ?? 'USA';
    
    if ($po === '') $po = null;

    if ($id > 0) {
        // 更新模式：加入 project_type
        $stmt = $conn->prepare("UPDATE projects SET project_name=?, po_number=?, project_type=? WHERE id=?");
        $stmt->bind_param("sssi", $name, $po, $type, $id);
        if ($stmt->execute()) $message = "✅ Updated successfully / 更新成功";
        else $message = "❌ Update failed / 更新失敗: " . $stmt->error;
    } else {
        // 新增模式：加入 project_type
        $temp_no = uniqid();
        $stmt = $conn->prepare("INSERT INTO projects (engineering_no, project_name, po_number, project_type) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $temp_no, $name, $po, $type);
        
        if ($stmt->execute()) {
            $new_id = $conn->insert_id;
            // 更新為正式流水號: ENG-{ID 補零}
            $official_no = 'ENG-' . str_pad($new_id, 6, '0', STR_PAD_LEFT);
            $conn->query("UPDATE projects SET engineering_no = '$official_no' WHERE id = $new_id");
            
            $message = "✅ Created successfully / 建立成功 (Eng No: $official_no)";
            $id = $new_id;
            $is_edit = true;
            $project['engineering_no'] = $official_no;
        } else {
            $message = "❌ Create failed / 建立失敗: " . $stmt->error;
        }
    }
    // 更新變數以便表單顯示最新資料
    $project['project_name'] = $name;
    $project['po_number'] = $po ?? '';
    $project['project_type'] = $type;
}

// 讀取現有資料
if ($id > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $res = $conn->query("SELECT * FROM projects WHERE id = $id");
    if ($res && $res->num_rows > 0) {
        $project = $res->fetch_assoc();
        // 如果舊資料沒有 project_type，給一個預設值以免報錯
        if (empty($project['project_type'])) $project['project_type'] = 'USA';
        $is_edit = true;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title><?= $is_edit ? 'Edit' : 'Create' ?> Project</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 p-8">
    <div class="max-w-4xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        <h1 class="text-3xl font-bold mb-6 text-gray-800"><?= $is_edit ? 'Edit Project / 編輯專案' : 'Create Project / 建立專案' ?></h1>
        
        <?php if ($message): ?>
            <div class="p-4 mb-4 rounded bg-blue-100 text-blue-700"><?= $message ?></div>
        <?php endif; ?>

        <form method="POST" class="space-y-4">
            <input type="hidden" name="id" value="<?= $project['id'] ?>">
            
            <?php if($is_edit): ?>
            <div>
                <label class="block text-sm font-medium text-gray-700">Engineering No. / 工程編號 (Auto)</label>
                <input type="text" value="<?= htmlspecialchars($project['engineering_no']) ?>" disabled class="mt-1 block w-full bg-gray-100 border border-gray-300 rounded-md p-2 cursor-not-allowed">
            </div>
            <?php endif; ?>

            <div>
                <label class="block text-sm font-medium text-gray-700">Project Type / 類型 <span class="text-red-500">*</span></label>
                <select name="project_type" required class="mt-1 block w-full border border-gray-300 rounded-md p-2 bg-white">
                    <option value="Gen4" <?= $project['project_type'] == 'Gen4' ? 'selected' : '' ?>>Gen4</option>
                    <option value="USA" <?= $project['project_type'] == 'USA' ? 'selected' : '' ?>>USA</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Project Name / 工程名稱 <span class="text-red-500">*</span></label>
                <input type="text" name="project_name" required value="<?= htmlspecialchars($project['project_name']) ?>" class="mt-1 block w-full border border-gray-300 rounded-md p-2 placeholder-gray-400" placeholder="e.g. 友達光電一期太陽能">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">PO Number / PO 號碼 <span class="text-gray-400 text-xs">(Optional / 可後補)</span></label>
                <input type="text" name="po_number" value="<?= htmlspecialchars($project['po_number']) ?>" class="mt-1 block w-full border border-gray-300 rounded-md p-2" placeholder="e.g. PO-2023-001">
            </div>

            <button type="submit" class="w-full bg-indigo-600 text-white py-2 px-4 rounded hover:bg-indigo-700 transition duration-150">
                <?= $is_edit ? 'Save Changes / 儲存' : 'Create Project / 建立' ?>
            </button>
        </form>
        <div class="mt-4 text-center">
            <a href="project_list.php" class="text-indigo-600 hover:underline">Back to List / 返回列表</a>
        </div>
    </div>
</body>
</html>