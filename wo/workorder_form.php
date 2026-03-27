<?php

// 開啟錯誤報告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// htdocs/wo/workorder_form.php
include '../batchapp/db.php';

$id = $_GET['id'] ?? null;
$order = null;
$projects = [];

// 1. 讀取專案列表 (供下拉選單使用)，新增 project_type
$p_sql = "SELECT id, project_name, engineering_no, project_type FROM projects ORDER BY id DESC";
$p_result = $conn->query($p_sql);
while($row = $p_result->fetch_assoc()) {
    $projects[] = $row;
}

// 2. 如果是編輯模式，讀取舊資料
if ($id) {
    $stmt = $conn->prepare("SELECT * FROM work_orders WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
}

// 3. 處理表單提交 (新增或更新)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $project_id = !empty($_POST['project_id']) ? $_POST['project_id'] : NULL;
    $order_no = $_POST['order_no'];
    $plate_type = $_POST['plate_type'];
    $quantity = $_POST['quantity'];
    $status = $_POST['status'];
    
    // 接收產品規格欄位
    $product_name = $_POST['product_name'] ?? '';
    $part_no = $_POST['part_no'] ?? '';
    $length = $_POST['length'] ?? '';
    $color = $_POST['color'] ?? '';
    $nominal_power = $_POST['nominal_power'] ?? '';
    // 新增：模組數/浪板
    $modules_per_sheet = $_POST['modules_per_sheet'] ?? '';

    if ($id) {
        // 更新 (Update) - 共 12 個參數
        $sql = "UPDATE work_orders SET 
                project_id=?, order_no=?, plate_type=?, quantity=?, status=?,
                product_name=?, part_no=?, length=?, color=?, nominal_power=?,
                modules_per_sheet=?
                WHERE id=?";
        $stmt = $conn->prepare($sql);
        // 參數對應: i (int), s (string)... 
        $stmt->bind_param("isiisssssssi", 
            $project_id, $order_no, $plate_type, $quantity, $status,
            $product_name, $part_no, $length, $color, $nominal_power,
            $modules_per_sheet, $id
        );
    } else {
        // 新增 (Insert) - 共 11 個欄位
        $sql = "INSERT INTO work_orders 
                (project_id, order_no, plate_type, quantity, status, product_name, part_no, length, color, nominal_power, modules_per_sheet) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isiisssssss", 
            $project_id, $order_no, $plate_type, $quantity, $status,
            $product_name, $part_no, $length, $color, $nominal_power,
            $modules_per_sheet
        );
    }

    // 使用 try...catch 捕捉錯誤
    try {
        $stmt->execute();
        header("Location: workorder_list.php?msg=saved");
        exit;
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() == 1062) {
            $error = "儲存失敗：工單號碼 (Order No) '" . htmlspecialchars($order_no) . "' 已經存在。";
        } else {
            $error = "資料庫發生錯誤：" . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>Work Order Form</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 p-8">
    <div class="max-w-2xl mx-auto bg-white p-8 rounded-lg shadow-md">
        <h2 class="text-2xl font-bold mb-6 text-gray-800"><?= $id ? 'Edit Work Order / 編輯工單' : 'Create Work Order / 建立工單' ?></h2>
        
        <?php if(isset($error)): ?>
            <div class="bg-red-100 text-red-700 p-3 rounded mb-4"><?= $error ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-gray-700 text-sm font-bold mb-2">Project / 專案</label>
                    <select name="project_id" id="project_id" onchange="updateLengthUnit()" class="w-full border p-2 rounded bg-gray-50">
                        <option value="" data-type="">-- Select Project --</option>
                        <?php foreach($projects as $p): ?>
                            <option value="<?= $p['id'] ?>" data-type="<?= htmlspecialchars($p['project_type'] ?? '') ?>" <?= ($order['project_id'] ?? '') == $p['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p['engineering_no'] . ' - ' . $p['project_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-bold mb-2">Order No / 工單號 *</label>
                    <input type="text" name="order_no" value="<?= htmlspecialchars($_POST['order_no'] ?? $order['order_no'] ?? '') ?>" class="w-full border p-2 rounded" required>
                </div>
            </div>

            <div class="border-t border-b border-gray-200 py-4 my-4 bg-gray-50 p-4 rounded">
                <h3 class="text-lg font-semibold text-blue-700 mb-3">Product Spec / 產品規格 (Packing Info)</h3>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 text-sm font-bold mb-2">Product Name / 產品名稱</label>
                        <input type="text" name="product_name" value="<?= htmlspecialchars($_POST['product_name'] ?? $order['product_name'] ?? '') ?>" class="w-full border p-2 rounded" placeholder="e.g. PM024NB8">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-bold mb-2">Part No. / 料號</label>
                        <input type="text" name="part_no" value="<?= htmlspecialchars($_POST['part_no'] ?? $order['part_no'] ?? '') ?>" class="w-full border p-2 rounded" placeholder="e.g. 9G.M2N01.002">
                    </div>
                    <div>
                        <label id="length_label" class="block text-gray-700 text-sm font-bold mb-2">Length / 長度</label>
                        <input type="text" name="length" value="<?= htmlspecialchars($_POST['length'] ?? $order['length'] ?? '') ?>" class="w-full border p-2 rounded" placeholder="e.g. 27.582 or 8406">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-bold mb-2">Color / 顏色</label>
                        <input type="text" name="color" value="<?= htmlspecialchars($_POST['color'] ?? $order['color'] ?? '') ?>" class="w-full border p-2 rounded" placeholder="e.g. W">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-bold mb-2">Modules per Sheet / 模組數/浪板</label>
                        <input type="text" name="modules_per_sheet" value="<?= htmlspecialchars($_POST['modules_per_sheet'] ?? $order['modules_per_sheet'] ?? '') ?>" class="w-full border p-2 rounded" placeholder="e.g. 10">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-bold mb-2">Nominal Power (W) / 功率</label>
                        <input type="text" name="nominal_power" value="<?= htmlspecialchars($_POST['nominal_power'] ?? $order['nominal_power'] ?? '') ?>" class="w-full border p-2 rounded" placeholder="e.g. 780">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                <div>
                    <label class="block text-gray-700 text-sm font-bold mb-2">Plate Type / 版型 (000-999)</label>
                    <input type="number" 
                           name="plate_type" 
                           value="<?= sprintf('%03d', $_POST['plate_type'] ?? $order['plate_type'] ?? 0) ?>" 
                           min="0" 
                           max="999" 
                           class="w-full border p-2 rounded"
                           onchange="formatPlateType(this)">
                </div>

                <div>
                    <label class="block text-gray-700 text-sm font-bold mb-2">Qty / 數量</label>
                    <input type="number" name="quantity" value="<?= htmlspecialchars($_POST['quantity'] ?? $order['quantity'] ?? '0') ?>" class="w-full border p-2 rounded">
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-bold mb-2">Status / 狀態</label>
                    <?php $current_status = $_POST['status'] ?? $order['status'] ?? ''; ?>
                    <select name="status" class="w-full border p-2 rounded">
                        <option value="Pending" <?= $current_status == 'Pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="In Progress" <?= $current_status == 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="Completed" <?= $current_status == 'Completed' ? 'selected' : '' ?>>Completed</option>
                    </select>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <a href="workorder_list.php" class="bg-gray-500 text-white px-4 py-2 rounded hover:bg-gray-600">Cancel</a>
                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">Save Work Order</button>
            </div>
        </form>
    </div>

<script>
function formatPlateType(input) {
    let val = parseInt(input.value);
    if (isNaN(val)) val = 0;
    if (val > 999) val = 999;
    if (val < 0) val = 0;
    input.value = val.toString().padStart(3, '0');
}

function updateLengthUnit() {
    const select = document.getElementById('project_id');
    if (!select) return;
    const selectedOption = select.options[select.selectedIndex];
    const type = selectedOption.getAttribute('data-type');
    const label = document.getElementById('length_label');
    
    if (type === 'Gen4') {
        label.innerText = 'Length (mm) / 長度';
    } else if (type === 'USA') {
        label.innerText = 'Length (ft) / 長度';
    } else {
        label.innerText = 'Length / 長度';
    }
}
document.addEventListener('DOMContentLoaded', updateLengthUnit);
</script>
</body>
</html>