<?php
// el_manual_input.php
// 功能: 人員手動補登 SN_9G 與 SN_9B
// 風格: 參考 project_form.php (Indigo 色系 / Shadow-XL)

// 1. 設定錯誤顯示
ini_set('display_errors', 1);
error_reporting(E_ALL);

// 2. 引用資料庫連線 (同層目錄)
require_once '../batchapp/db.php'; 

$message = "";
$msg_type = ""; // success or error

// 3. 處理表單提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $operator = isset($_POST['operator']) ? trim($_POST['operator']) : '';
    $sn_9b = isset($_POST['sn_9b']) ? trim($_POST['sn_9b']) : '';
    $sn_9g = isset($_POST['sn_9g']) ? trim($_POST['sn_9g']) : '';

    if (empty($operator) || empty($sn_9b) || empty($sn_9g)) {
        $message = "❌ All fields are required / 所有欄位皆為必填";
        $msg_type = "error";
    } else {
        if ($stmt = $conn->prepare("INSERT INTO el_manual_log (operator, sn_9b, sn_9g) VALUES (?, ?, ?)")) {
            $stmt->bind_param("sss", $operator, $sn_9b, $sn_9g);
            
            if ($stmt->execute()) {
                $message = "✅ Created successfully / 建立成功 (SN_9B: $sn_9b)";
                $msg_type = "success";
            } else {
                $message = "❌ Create failed / 建立失敗: " . $stmt->error;
                $msg_type = "error";
            }
            $stmt->close();
        } else {
            $message = "❌ DB Error: " . $conn->error;
            $msg_type = "error";
        }
    }
}

// 4. 讀取當天最新的 10 筆紀錄
$today = date('Y-m-d');
$logs = [];
$sql_log = "SELECT * FROM el_manual_log WHERE DATE(scan_time) = '$today' ORDER BY id DESC LIMIT 10";
$result = $conn->query($sql_log);
if ($result) {
    while($row = $result->fetch_assoc()) {
        $logs[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manual Input EL Data</title>
    
    <script src="../js/tailwindcss.js"></script>
</head>
<body class="bg-gray-100 p-8">
    
    <div class="max-w-4xl mx-auto bg-white p-6 rounded-lg shadow-xl">
        <h1 class="text-3xl font-bold mb-6 text-gray-800">EL Manual Input / 缺漏資料補登</h1>
        
        <?php if ($message): ?>
            <div class="p-4 mb-4 rounded <?php echo $msg_type == 'success' ? 'bg-blue-100 text-blue-700' : 'bg-red-100 text-red-700'; ?>">
                <?= $message ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" id="scanForm" class="space-y-4">
            
            <div>
                <label class="block text-sm font-medium text-gray-700">Operator / 操作人員 <span class="text-red-500">*</span></label>
                <input type="text" name="operator" id="operator" required 
                       class="mt-1 block w-full border border-gray-300 rounded-md p-2 placeholder-gray-400 focus:ring-indigo-500 focus:border-indigo-500" 
                       placeholder="e.g. 12345 / Name">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">SN_9B (Glass ID) <span class="text-red-500">*</span></label>
                <input type="text" name="sn_9b" id="sn_9b" required autocomplete="off"
                       class="mt-1 block w-full border border-gray-300 rounded-md p-2 placeholder-gray-400 focus:ring-indigo-500 focus:border-indigo-500" 
                       placeholder="Scan SN_9B here...">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">SN_9G (Data) <span class="text-red-500">*</span></label>
                <input type="text" name="sn_9g" id="sn_9g" required autocomplete="off"
                       class="mt-1 block w-full border border-gray-300 rounded-md p-2 placeholder-gray-400 focus:ring-indigo-500 focus:border-indigo-500" 
                       placeholder="Scan SN_9G here...">
            </div>

            <button type="submit" class="w-full bg-indigo-600 text-white py-2 px-4 rounded hover:bg-indigo-700 transition duration-150 font-bold">
                Save Record / 儲存資料
            </button>
        </form>

        <div class="mt-8 border-t border-gray-200 pt-6">
            <h2 class="text-xl font-bold mb-4 text-gray-800">Recent Logs / 今日最新補登 (Top 10)</h2>
            
            <div class="bg-gray-50 rounded-md border border-gray-200 overflow-hidden">
                <?php if (empty($logs)): ?>
                    <div class="p-4 text-center text-gray-500 text-sm">No records today / 尚無今日資料</div>
                <?php else: ?>
                    <ul class="divide-y divide-gray-200">
                        <?php foreach ($logs as $log): ?>
                            <li class="p-4 flex justify-between items-center hover:bg-white transition duration-150">
                                <div>
                                    <div class="flex items-center">
                                        <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-indigo-100 text-indigo-800 mr-2">
                                            SN_9B
                                        </span>
                                        <span class="text-indigo-600 font-mono font-medium text-lg">
                                            <?= htmlspecialchars($log['sn_9b']) ?>
                                        </span>
                                    </div>
                                    <div class="mt-1 text-sm text-gray-500 ml-1">
                                        ↳ 9G: <?= htmlspecialchars($log['sn_9g']) ?>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm font-medium text-gray-900">
                                        <?= htmlspecialchars($log['operator']) ?>
                                    </div>
                                    <div class="text-xs text-gray-500">
                                        <?= date('H:i:s', strtotime($log['scan_time'])) ?>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="mt-4 text-center">
            <a href="../index.php" class="text-indigo-600 hover:underline">Back to Home / 返回首頁</a>
        </div>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const opInput = document.getElementById('operator');
            const sn9bInput = document.getElementById('sn_9b');

            // 1. 檢查 LocalStorage 是否有存操作人員
            const savedOp = localStorage.getItem('el_operator_name');
            if (savedOp) {
                opInput.value = savedOp;
                // 如果有人員名稱，焦點直接跳到 SN_9B
                sn9bInput.focus();
            } else {
                opInput.focus();
            }

            // 2. 當表單送出時，儲存操作人員名稱
            document.getElementById('scanForm').addEventListener('submit', function() {
                if (opInput.value) {
                    localStorage.setItem('el_operator_name', opInput.value);
                }
            });
        });
    </script>
</body>
</html>