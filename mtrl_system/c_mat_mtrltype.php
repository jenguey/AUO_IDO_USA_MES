<?php
// 啟用會話 (假設用於 lm_user)
session_start();

// 設置預設使用者
$current_user = isset($_SESSION['username']) ? $_SESSION['username'] : 'system';

// 引入資料庫連線
include '../batchapp/db.php';

// $servername = '192.168.1.150'; 
// $dbname = 'ido'; 
// $username = 'pv_power'; 
// $password = 'pv$power'; 

try {
    // 重新建立 PDO 連線以確保連線參數正確，但在實際應用中應統一管理
    $conn = new PDO("mysql:host=$servername;dbname=$dbname;charset=utf8mb4", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
            <strong class="font-bold">連線失敗 / Connection Failed:</strong>
            <span class="block sm:inline">' . htmlspecialchars($e->getMessage()) . '</span>
          </div>';
    $conn = null;
    exit;
}

// 語系定義
$lang = [
    'title' => '材料品項建立 / Material Item Creation',
    'add' => '新增 / Add',
    'edit' => '編輯 / Edit',
    'delete' => '刪除 / Delete',
    'confirm_delete' => '確定要刪除此筆資料嗎？ / Are you sure you want to delete this record?',
    'type' => '類型 / Material Type',
    'vendor' => '供應商 / Vendor',
    'brand' => '品牌 / Brand',
    'model' => '型號 / Model',
    'spec' => '規格 / Specification',
    'unit' => '單位 / Unit',
    'max_day' => '最大使用期限(天) / Max Use Day(s)',
    'min_qty' => '最小包裝數量 / Min Pack Qty',
    'actions' => '操作 / Actions',
    'add_success' => '資料新增成功 / Data added successfully',
    'add_fail' => '新增失敗 / Add failed',
    'edit_success' => '資料修改成功 / Data updated successfully',
    'edit_fail' => '修改失敗 / Update failed',
    'delete_success' => '資料刪除成功 / Data deleted successfully',
    'delete_fail' => '刪除失敗 / Delete failed',
    'select_mtrl' => '請選擇材料 / Please select material',
    'no_mtrl' => '沒有可用的材料 / No materials available',
    'search_placeholder' => '搜尋關鍵字 (供應商, 型號, 規格...) / Search...', // 新增語系
    'reset_search' => '顯示全部 / Show All', // 新增語系
];

// --- 輔助函數：組合物料名稱 ---
function generate_mtrl_name(array $post_data, string $unit): string {
    $mtrl_name = $post_data['vendor'] . "_" . $post_data['brand'] . "_" . $post_data['model'];
    for ($i = 1; $i <= 10; $i++) {
        $spec_key = 'spec' . $i;
        if (!empty($post_data[$spec_key])) {
            $mtrl_name .= "_" . $post_data[$spec_key];
        }
    }
    $mtrl_name .= "_" . $unit;
    return $mtrl_name;
}

// --- 資料庫操作邏輯 ---
if ($conn) {
    // 處理新增/修改資料
    if(isset($_POST['action'])) {
        $action = $_POST['action'];
        try {
            // 基礎資料收集
            $Mtrl_type = $_POST['mtrl_type'] ?? '';
            $Vendor = $_POST['vendor'] ?? '';
            $Brand = $_POST['brand'] ?? '';
            $Model = $_POST['model'] ?? '';
            $Unit = $_POST['unit'] ?? '';
            $Max_use_day = (int)($_POST['max_use_day'] ?? 0);
            $Default_qty = (int)($_POST['default_qty'] ?? 0);
            $Lm_user = $current_user; 
            $Mtrl_name = generate_mtrl_name($_POST, $Unit);

            $specs = [];
            for ($i = 1; $i <= 10; $i++) {
                $specs[':spec' . $i] = $_POST['spec' . $i] ?? '';
            }

            $bind_params = [
                ':mtrl_type' => $Mtrl_type,
                ':vendor' => $Vendor,
                ':brand' => $Brand,
                ':model' => $Model,
                ':unit' => $Unit,
                ':max_use_day' => $Max_use_day,
                ':default_qty' => $Default_qty,
                ':lm_user' => $Lm_user,
                ':mtrl_name' => $Mtrl_name,
            ] + $specs;

            if ($action == 'add') {
                // 新增
                $sql = "INSERT INTO c_mat_mtrltype (Mtrl_type, Vendor, Brand, Model, Spec1, Spec2, Spec3, Spec4, Spec5, Spec6, Spec7, Spec8, Spec9, Spec10, Unit, Max_use_day, lm_user, default_qty, mtrl_name, lm_time) 
                        VALUES (:mtrl_type, :vendor, :brand, :model, :spec1, :spec2, :spec3, :spec4, :spec5, :spec6, :spec7, :spec8, :spec9, :spec10, :unit, :max_use_day, :lm_user, :default_qty, :mtrl_name, NOW())";
                $stmt = $conn->prepare($sql);
                $stmt->execute($bind_params);
                echo '<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Success!</strong><span class="block sm:inline"> ' . $lang['add_success'] . '</span></div>';

            } elseif ($action == 'edit' && isset($_POST['id'])) {
                // 修改
                $bind_params[':id'] = (int)$_POST['id'];
                $sql = "UPDATE c_mat_mtrltype SET 
                            Mtrl_type = :mtrl_type, Vendor = :vendor, Brand = :brand, Model = :model,
                            Spec1 = :spec1, Spec2 = :spec2, Spec3 = :spec3, Spec4 = :spec4, Spec5 = :spec5, 
                            Spec6 = :spec6, Spec7 = :spec7, Spec8 = :spec8, Spec9 = :spec9, Spec10 = :spec10, 
                            Unit = :unit, Max_use_day = :max_use_day, lm_user = :lm_user, 
                            mtrl_name = :mtrl_name, default_qty = :default_qty, lm_time = NOW()
                        WHERE id = :id";
                $stmt = $conn->prepare($sql);
                $stmt->execute($bind_params);
                echo '<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Success!</strong><span class="block sm:inline"> ' . $lang['edit_success'] . '</span></div>';
            }

        } catch(PDOException $e) {
            $error_msg = ($action == 'add') ? $lang['add_fail'] : $lang['edit_fail'];
            echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                    <strong class="font-bold">' . $error_msg . ':</strong>
                    <span class="block sm:inline">' . htmlspecialchars($e->getMessage()) . '</span>
                  </div>';
        }
    }

    // 處理刪除資料
    if(isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
        try {
            $sql = "DELETE FROM c_mat_mtrltype WHERE id = :id";
            $stmt = $conn->prepare($sql);
            $stmt->execute([':id' => $_GET['id']]);
            echo '<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Success!</strong><span class="block sm:inline"> ' . $lang['delete_success'] . '</span></div>';
        } catch(PDOException $e) {
            echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                    <strong class="font-bold">' . $lang['delete_fail'] . ':</strong>
                    <span class="block sm:inline">' . htmlspecialchars($e->getMessage()) . '</span>
                  </div>';
        }
    }
}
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

<div class="container mx-auto max-w-7xl bg-white p-6 rounded-lg shadow-xl">
    <h2 class="text-3xl font-bold text-gray-800 mb-6 border-b pb-2"><?php echo $lang['title']; ?></h2>
    
    <div class="p-6 bg-gray-50 rounded-lg shadow-md mb-8">
        <h3 class="text-xl font-semibold text-gray-700 mb-4"><?php echo $lang['add']; ?></h3>
        <form method="post" action="" class="space-y-4">
            <input type="hidden" name="action" value="add">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                
                <div>
                    <label for="mtrl_type" class="block text-sm font-medium text-gray-700"><?php echo $lang['type']; ?></label>
                    <select id="mtrl_type" name="mtrl_type" required class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                        <option value=""><?php echo $lang['select_mtrl']; ?></option>
                        <?php
                        try {
                            // 這裡維持原有的 mysqli 邏輯以讀取下拉選單
                            $conn_select = new mysqli($servername, $username, $password, $dbname);
                            if ($conn_select->connect_error) {
                                throw new Exception("Select Link Error: " . $conn_select->connect_error);
                            }
                            $sql = "SELECT DISTINCT mtrl_type FROM c_mat_type ORDER BY mtrl_type";
                            $conn_select->set_charset("utf8mb4");
                            $result = $conn_select->query($sql);

                            if ($result && $result->num_rows > 0) {
                                while($row = $result->fetch_assoc()) {
                                    echo "<option value='" . htmlspecialchars($row["mtrl_type"]) . "'>" . htmlspecialchars($row["mtrl_type"]) . "</option>";
                                }
                            } else {
                                echo "<option value='' disabled>" . $lang['no_mtrl'] . "</option>";
                            }
                            $conn_select->close();
                        } catch (Exception $e) {
                             echo "<option value='' disabled>Error: " . htmlspecialchars($e->getMessage()) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700"><?php echo $lang['vendor']; ?></label>
                    <input type="text" name="vendor" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm" required>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700"><?php echo $lang['brand']; ?></label>
                    <input type="text" name="brand" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm" required>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700"><?php echo $lang['model']; ?></label>
                    <input type="text" name="model" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm" required>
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
                        <input type="text" name="spec<?php echo $i; ?>" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm" <?php echo ($i === 1) ? 'required' : ''; ?>>
                    </div>
                <?php endfor; ?>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700"><?php echo $lang['unit']; ?></label>
                    <input type="text" name="unit" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm" required>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700"><?php echo $lang['max_day']; ?></label>
                    <input type="number" name="max_use_day" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm" required min="0">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700"><?php echo $lang['min_qty']; ?></label>
                    <input type="number" name="default_qty" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm" min="0">
                </div>
            </div>
            
            <div class="pt-4 col-span-full">
                <button type="submit" class="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                    <?php echo $lang['add']; ?>
                </button>
            </div>
        </form>
    </div>

    <h3 class="text-2xl font-semibold text-gray-700 mb-4">資料列表 / Data List</h3>
    
    <div class="flex flex-col sm:flex-row gap-4 mb-4">
        <div class="flex-grow">
            <input type="text" id="searchInput" onkeyup="filterTable()" placeholder="<?php echo $lang['search_placeholder']; ?>" 
                   class="w-full px-4 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-green-500 focus:border-green-500 sm:text-sm">
        </div>
        <div>
            <button onclick="resetSearch()" class="w-full sm:w-auto px-4 py-2 bg-gray-500 text-white rounded-md hover:bg-gray-600 focus:outline-none shadow-sm text-sm">
                <?php echo $lang['reset_search']; ?>
            </button>
        </div>
    </div>

    <div class="overflow-x-auto shadow-md sm:rounded-lg">
        <table class="min-w-full divide-y divide-gray-200" id="dataTable">
            <thead class="bg-green-500">
                <tr>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider">ID</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider"><?php echo $lang['type']; ?></th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider"><?php echo $lang['vendor']; ?></th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider"><?php echo $lang['brand']; ?></th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider"><?php echo $lang['model']; ?></th>
                   
                    <?php for($i = 1; $i <= 10; $i++): ?>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider">
                        <?php 
                        echo $lang['spec'] . $i; 
                        if ($i == 1) echo '(友達PN)';
                        if ($i == 2) echo '(壹東PN)';
                        ?>
                    </th>
                    <?php endfor; ?>
                    
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider"><?php echo $lang['unit']; ?></th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider"><?php echo $lang['max_day']; ?></th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider"><?php echo $lang['min_qty']; ?></th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider"><?php echo $lang['actions']; ?></th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php
                if ($conn) {
                    try {
                        $sql = "SELECT id, Mtrl_type, Vendor, Brand, Model, Spec1, Spec2, Spec3, Spec4, Spec5, Spec6, Spec7, Spec8, Spec9, Spec10, Unit, Max_use_day, default_qty FROM c_mat_mtrltype ORDER BY lm_time DESC";
                        $stmt = $conn->query($sql);
                        
                        if ($stmt->rowCount() > 0) {
                            while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                echo "<tr>";
                                echo "<td class='px-3 py-2 whitespace-nowrap text-sm text-gray-900'>" . htmlspecialchars($row['id']) . "</td>";
                                echo "<td class='px-3 py-2 whitespace-nowrap text-sm text-gray-500'>" . htmlspecialchars($row['Mtrl_type']) . "</td>";
                                echo "<td class='px-3 py-2 whitespace-nowrap text-sm text-gray-500'>" . htmlspecialchars($row['Vendor']) . "</td>";
                                echo "<td class='px-3 py-2 whitespace-nowrap text-sm text-gray-500'>" . htmlspecialchars($row['Brand']) . "</td>";
                                echo "<td class='px-3 py-2 whitespace-nowrap text-sm text-gray-500'>" . htmlspecialchars($row['Model']) . "</td>";
                                for($i = 1; $i <= 10; $i++) {
                                    echo "<td class='px-3 py-2 whitespace-nowrap text-sm text-gray-500'>" . htmlspecialchars($row['Spec'.$i]) . "</td>";
                                }
                                echo "<td class='px-3 py-2 whitespace-nowrap text-sm text-gray-500'>" . htmlspecialchars($row['Unit']) . "</td>";
                                echo "<td class='px-3 py-2 whitespace-nowrap text-sm text-gray-500'>" . htmlspecialchars($row['Max_use_day']) . "</td>";
                                echo "<td class='px-3 py-2 whitespace-nowrap text-sm text-gray-500'>" . htmlspecialchars($row['default_qty']) . "</td>";
                                echo "<td class='px-3 py-2 whitespace-nowrap text-sm font-medium'>
                                          <button class='text-indigo-600 hover:text-indigo-900 mr-2' onclick='editItem(" . $row['id'] . ")'>" . $lang['edit'] . "</button>
                                          <button class='text-red-600 hover:text-red-900' onclick='deleteItem(" . $row['id'] . ")'>" . $lang['delete'] . "</button>
                                      </td>";
                                echo "</tr>";
                            }
                        } else {
                            echo '<tr><td colspan="19" class="px-6 py-4 text-center text-gray-500">無資料 / No data available</td></tr>';
                        }

                    } catch(PDOException $e) {
                        echo '<tr><td colspan="19" class="px-6 py-4 text-center text-red-500">查詢資料庫失敗: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                    }
                }
                ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    const lang = <?php echo json_encode($lang); ?>; 

    function editItem(id) {
        if(confirm(lang.edit + '?')) {
            window.location.href = 'c_mat_mtrltype_edit.php?id=' + id;
        }
    }

    function deleteItem(id) {
        if(confirm(lang.confirm_delete)) {
            window.location.href = '?action=delete&id=' + id;
        }
    }

    // --- 新增：搜尋功能 ---
    function filterTable() {
        // 取得輸入框的值並轉為小寫
        var input = document.getElementById("searchInput");
        var filter = input.value.toUpperCase();
        
        // 取得表格和所有列
        var table = document.getElementById("dataTable");
        var tr = table.getElementsByTagName("tr");

        // 循環所有列，隱藏不符合搜尋條件的列
        // 從索引 1 開始，因為索引 0 是標題列 (thead)
        for (var i = 1; i < tr.length; i++) {
            // 取得該列所有的單元格文字
            var rowContent = tr[i].textContent || tr[i].innerText;
            
            if (rowContent.toUpperCase().indexOf(filter) > -1) {
                tr[i].style.display = ""; // 顯示符合的列
            } else {
                tr[i].style.display = "none"; // 隱藏不符合的列
            }
        }
    }

    // --- 新增：重置功能 ---
    function resetSearch() {
        document.getElementById("searchInput").value = ""; // 清空輸入框
        filterTable(); // 重新執行篩選 (此時為空值，即顯示全部)
    }
</script>

</body>
</html>