<?php
// USA/report/material_anomaly_input.php
include '../batchapp/db.php'; 

$message = '';
$msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $record_date = $_POST['record_date'] ?? date('Y-m-d');
    $material_type = $_POST['material_type'] ?? '';
    $used_qty = intval($_POST['used_qty'] ?? 0);
    $ng_qty = intval($_POST['ng_qty'] ?? 0);
    $creator = 'Operator'; // 實際環境可替換為登入帳號

    if (!empty($record_date) && !empty($material_type)) {
        // 使用 ON DUPLICATE KEY UPDATE 確保同一天同一材料只會有一筆最新紀錄
        $sql = "INSERT INTO material_anomaly_log (record_date, material_type, used_qty, ng_qty, creator) 
                VALUES (?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE used_qty = VALUES(used_qty), ng_qty = VALUES(ng_qty), created_at = NOW()";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssiis", $record_date, $material_type, $used_qty, $ng_qty, $creator);
        
        if ($stmt->execute()) {
            $message = "[$record_date] 的 $material_type 異常數據已成功儲存！";
            $msgType = "success";
        } else {
            $message = "儲存失敗: " . $conn->error;
            $msgType = "error";
        }
        $stmt->close();
    } else {
        $message = "請完整填寫日期與材料種類。";
        $msgType = "error";
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>來料異常數據輸入 / Material Anomaly Input</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 p-8">
    <div class="max-w-md mx-auto bg-white p-6 rounded-lg shadow-md">
        <h2 class="text-2xl font-bold mb-6 text-gray-800 border-b pb-2">來料異常數據輸入 (Daily Key-in)</h2>
        
        <?php if ($message): ?>
            <div class="mb-4 p-3 rounded <?php echo $msgType === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-bold mb-2">紀錄日期 (Date)</label>
                <input type="date" name="record_date" value="<?php echo date('Y-m-d'); ?>" required 
                       class="w-full border rounded px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-bold mb-2">材料種類 (Material Type)</label>
                <select name="material_type" required class="w-full border rounded px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">請選擇...</option>
                    <option value="Br (支架)">Br (支架)</option>
                    <option value="Sheet (浪板)">Sheet (浪板)</option>
                    <option value="Module (模組)">Module (模組)</option>
                </select>
            </div>

            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-bold mb-2">已投入數量 (Used Qty / 良品)</label>
                <input type="number" name="used_qty" min="0" value="0" required 
                       class="w-full border rounded px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="mb-6">
                <label class="block text-gray-700 text-sm font-bold mb-2">異常數量 (NG Qty)</label>
                <input type="number" name="ng_qty" min="0" value="0" required 
                       class="w-full border rounded px-3 py-2 border-red-300 focus:outline-none focus:ring-2 focus:ring-red-500 bg-red-50">
            </div>

            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded transition duration-150">
                儲存數據 / Save
            </button>
        </form>
        <div class="mt-4 text-center">
            <a href="material_anomaly_report.php" class="text-sm text-blue-600 hover:underline">前往查看異常統計報表 &rarr;</a>
        </div>
    </div>
</body>
</html>