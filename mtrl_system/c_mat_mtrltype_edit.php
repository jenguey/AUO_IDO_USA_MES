<?php
// c_mat_mtrltype_edit.php
// 啟用會話
session_start();

// 設置預設使用者 (假設 c_mat_mtrltype.php 會更新 lm_user)
$current_user = isset($_SESSION['username']) ? $_SESSION['username'] : 'system';

// 引入資料庫連線
include '../batchapp/db.php';

// $servername, $username, $password, $dbname 應由 db.php 提供
// 以下變數初始化
$conn = null;
$row = null;
$has_stock = false; // 是否有庫存旗標

// 語系定義
$lang = [
    'title' => '編輯物料品項 / Edit Material Item',
    'fetch_error' => '資料讀取失敗 / Data fetch failed',
    'not_found' => '找不到該筆資料 / Record not found',
    'type' => '類型 / Material Type',
    'vendor' => '供應商 / Vendor',
    'brand' => '品牌 / Brand',
    'model' => '型號 / Model',
    'spec' => '規格 / Specification',
    'unit' => '單位 / Unit',
    'max_day' => '最大使用期限(天) / Max Use Day(s)',
    'min_qty' => '最小包裝數量 / Min Pack Qty',
    'save' => '儲存修改 / Save Changes',
    'back' => '返回 / Back',
    'stock_warning' => '警告：此物料尚有庫存，為確保資料一致性，關鍵欄位（廠商、型號、規格等）無法修改。 / Warning: Stock exists. Critical fields are locked to maintain data consistency.',
];

// 建立 PDO 連線
try {
    $conn = new PDO("mysql:host=$servername;dbname=$dbname;charset=utf8mb4", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
            <strong class="font-bold">連線失敗 / Connection Failed:</strong>
            <span class="block sm:inline">' . htmlspecialchars($e->getMessage()) . '</span>
          </div>';
    exit;
}

// 獲取要編輯的資料
if(isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id = (int)$_GET['id'];
    try {
        // 1. 查詢物料基本資料
        $stmt = $conn->prepare("SELECT * FROM c_mat_mtrltype WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if(!$row) {
            echo '<div class="bg-yellow-100 border border-yellow-400 text-yellow-700 px-4 py-3 rounded relative mb-4" role="alert">
                    <strong class="font-bold">Warning!</strong>
                    <span class="block sm:inline">' . $lang['not_found'] . '</span>
                  </div>';
            exit;
        }

        // // 2. [新增] 檢查是否還有庫存 (h_mat_summary)
        // // 只有當庫存大於 0 時才鎖定
        // if (!empty($row['mtrl_name'])) {
        //     $stmt_stock = $conn->prepare("SELECT SUM(qty) as total_qty FROM h_mat_summary WHERE mtrl_name = :mname AND mtrl_type = 'STOCK'");
        //     $stmt_stock->execute([':mname' => $row['mtrl_name']]);
        //     $stock_res = $stmt_stock->fetch(PDO::FETCH_ASSOC);
        //     if ($stock_res && $stock_res['total_qty'] > 0) {
        //         $has_stock = true;
        //     }
        // }


        // 2. [加強版] 檢查是否還有庫存 (h_mat_summary)
        if (!empty($row['Mtrl_name'])) {
            // 使用 TRIM() 忽略前後空白，提高比對成功率
            $stmt_stock = $conn->prepare("SELECT SUM(qty) as total_qty FROM h_mat_summary WHERE TRIM(mtrl_name) = TRIM(:mname) AND mtrl_type = 'STOCK'");
            $stmt_stock->execute([':mname' => $row['Mtrl_name']]);
            $stock_res = $stmt_stock->fetch(PDO::FETCH_ASSOC);
            
            // // --- 除錯模式 (Debug) 開始: 請在問題解決後註解掉 ---
            // $debug_qty = $stock_res ? $stock_res['total_qty'] : 0;
            // $name_len = strlen($row['Mtrl_name']);
            // echo "<div style='background:#ffecec; border:2px solid red; padding:10px; margin:10px; color:red; font-weight:bold;'>";
            // echo "[除錯模式 Debug Mode]<br>";
            // echo "目標名稱 (Target Name): " . htmlspecialchars($row['Mtrl_name']) . "<br>";
            // echo "名稱長度 (Length): " . $name_len . "<br>";
            // echo "資料庫庫存 (Qty Found): " . ($debug_qty ? $debug_qty : '0 (Not Found)') . "<br>";
            // echo "</div>";
            // // --- 除錯模式 結束 ---

            if ($stock_res && $stock_res['total_qty'] > 0) {
                $has_stock = true;
            }
        }

    } catch(PDOException $e) {
        echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                <strong class="font-bold">Error!</strong>
                <span class="block sm:inline">' . $lang['fetch_error'] . ': ' . htmlspecialchars($e->getMessage()) . '</span>
              </div>';
        exit;
    }
} else {
    echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
            <strong class="font-bold">Error!</strong>
            <span class="block sm:inline">缺少 ID 參數 / Missing ID parameter.</span>
          </div>';
    exit;
}

// 定義唯讀樣式 (灰色背景 + 禁止游標)
$readonly_class = "bg-gray-200 text-gray-500 cursor-not-allowed";
$normal_class = "bg-white focus:ring-green-500 focus:border-green-500";

// 如果有庫存，關鍵欄位套用唯讀樣式
$input_attr = $has_stock ? "readonly" : "";
$input_css = $has_stock ? $readonly_class : $normal_class;
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $lang['title']; ?></title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 p-4 sm:p-8">

<div class="container mx-auto max-w-4xl bg-white p-6 rounded-lg shadow-xl">
    <h2 class="text-3xl font-bold text-gray-800 mb-6 border-b pb-2"><?php echo $lang['title']; ?></h2>
    
    <?php if($has_stock): ?>
    <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6" role="alert">
        <p class="font-bold">限制修改 / Restricted</p>
        <p><?php echo $lang['stock_warning']; ?></p>
    </div>
    <?php endif; ?>

    <form method="post" action="c_mat_mtrltype.php" class="space-y-6">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" value="<?php echo htmlspecialchars($row['id'] ?? ''); ?>">
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            
            <div>
                <label class="block text-sm font-medium text-gray-700"><?php echo $lang['type']; ?></label>
                <input type="text" name="mtrl_type" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-200 text-gray-600 cursor-not-allowed sm:text-sm" required readonly
                       value="<?php echo htmlspecialchars($row['Mtrl_type'] ?? ''); ?>">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700"><?php echo $lang['vendor']; ?></label>
                <input type="text" name="vendor" 
                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm sm:text-sm <?php echo $input_css; ?>" 
                       required <?php echo $input_attr; ?>
                       value="<?php echo htmlspecialchars($row['Vendor'] ?? ''); ?>">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700"><?php echo $lang['brand']; ?></label>
                <input type="text" name="brand" 
                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm sm:text-sm <?php echo $input_css; ?>" 
                       required <?php echo $input_attr; ?>
                       value="<?php echo htmlspecialchars($row['Brand'] ?? ''); ?>">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700"><?php echo $lang['model']; ?></label>
                <input type="text" name="model" 
                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm sm:text-sm <?php echo $input_css; ?>" 
                       required <?php echo $input_attr; ?>
                       value="<?php echo htmlspecialchars($row['Model'] ?? ''); ?>">
            </div>
            
            <?php for($i = 1; $i <= 10; $i++): ?>
            <div>
                <label class="block text-sm font-medium text-gray-700">
                    <?php 
                    echo $lang['spec'] . $i; 
                    if ($i == 1) echo '(友達PN)';
                    if ($i == 2) echo '(壹東PN)';
                    ?>
                </label>
                <input type="text" name="spec<?php echo $i; ?>" 
                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm sm:text-sm <?php echo $input_css; ?>" 
                       <?php echo ($i === 1) ? 'required' : ''; ?> <?php echo $input_attr; ?>
                       value="<?php echo htmlspecialchars($row['Spec'.$i] ?? ''); ?>">
            </div>
            <?php endfor; ?>

            <div>
                <label class="block text-sm font-medium text-gray-700"><?php echo $lang['unit']; ?></label>
                <input type="text" name="unit" 
                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm sm:text-sm <?php echo $input_css; ?>" 
                       required <?php echo $input_attr; ?>
                       value="<?php echo htmlspecialchars($row['Unit'] ?? ''); ?>">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700"><?php echo $lang['max_day']; ?></label>
                <input type="number" name="max_use_day" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm" required min="0"
                       value="<?php echo htmlspecialchars($row['Max_use_day'] ?? ''); ?>">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700"><?php echo $lang['min_qty']; ?></label>
                <input type="number" name="default_qty" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm" required min="0"
                       value="<?php echo htmlspecialchars($row['default_qty'] ?? ''); ?>">
            </div>

        </div>
        
        <div class="flex justify-end space-x-3 pt-4">
            <a href="c_mat_mtrltype.php" class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md shadow-sm text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                <?php echo $lang['back']; ?>
            </a>
            <button type="submit" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                <?php echo $lang['save']; ?>
            </button>
        </div>
    </form>
</div>

</body>
</html>