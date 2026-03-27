<?php
// c_mat_type.php
// 更新：新增 req_usa 與 req_gen4 (USA/Gen4 專案類型必填) 欄位管理

session_start();

if (!isset($_SESSION['user'])) {
    $_SESSION['user'] = 'default_user';
}

include '../batchapp/db.php';

$lang = [
    'title' => '材料類型建立 / Material Type Creation',
    'mtrl_type' => '材料類型 / Material Type',
    'req_usa' => 'USA 專案必填 / USA Required',
    'req_gen4' => 'Gen4 專案必填 / Gen4 Required',
    'lm_user' => '最後修改人 / Last Modifier',
    'lm_time' => '最後修改時間 / Last Modified Time',
    'actions' => '操作 / Actions',
    'add' => '新增 / Add',
    'update' => '更新 / Update',
    'edit' => '編輯 / Edit',
    'delete' => '刪除 / Delete',
    'confirm_delete' => '確定要刪除這筆資料嗎？ / Are you sure you want to delete this record?',
    'add_success' => '新增成功 / Added successfully',
    'update_success' => '修改成功 / Updated successfully',
    'delete_success' => '刪除成功 / Deleted successfully',
    'no_data' => '0 筆資料 / 0 Records',
    'error' => '錯誤 / Error',
    'search_placeholder' => '搜尋關鍵字 / Search...', 
    'reset_search' => '顯示全部 / Show All',
];

try {
    if (!isset($conn) || $conn->connect_error) {
        if (!isset($conn)) throw new Exception("資料庫連線物件無效 / Invalid database connection object.");
    }
    
    $current_user = $_SESSION['user'];
    $lm_time = date("Y-m-d H:i:s");

    // 1. 刪除資料
    if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        $sql = "DELETE FROM c_mat_type WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            echo '<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Success!</strong><span class="block sm:inline"> ' . $lang['delete_success'] . '</span></div>';
        } else {
            throw new Exception($lang['error'] . ': ' . $stmt->error);
        }
        $stmt->close();
    }

    // 2. 新增/修改資料
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $mtrl_type = trim($_POST['mtrl_type'] ?? '');
        $lm_user = trim($_POST['lm_user'] ?? $current_user);
        
        // 取得 checkbox 值，有勾選為 1，否則為 0
        $req_usa = isset($_POST['req_usa']) ? 1 : 0;
        $req_gen4 = isset($_POST['req_gen4']) ? 1 : 0;

        if (empty($mtrl_type)) {
             echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Error!</strong><span class="block sm:inline"> 材料類型不能為空 / Material Type cannot be empty.</span></div>';
        } elseif (isset($_POST['add'])) {
            // 新增
            $sql = "INSERT INTO c_mat_type (Mtrl_type, req_usa, req_gen4, lm_user, lm_time) VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("siiss", $mtrl_type, $req_usa, $req_gen4, $lm_user, $lm_time);

            if ($stmt->execute()) {
                echo '<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Success!</strong><span class="block sm:inline"> ' . $lang['add_success'] . '</span></div>';
            } else {
                throw new Exception($lang['error'] . ': ' . $stmt->error);
            }
            $stmt->close();

        } elseif (isset($_POST['update']) && is_numeric($_POST['id'])) {
            // 修改
            $id = (int)$_POST['id'];
            $sql = "UPDATE c_mat_type SET Mtrl_type=?, req_usa=?, req_gen4=?, lm_user=?, lm_time=? WHERE id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("siissi", $mtrl_type, $req_usa, $req_gen4, $lm_user, $lm_time, $id);

            if ($stmt->execute()) {
                echo '<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Success!</strong><span class="block sm:inline"> ' . $lang['update_success'] . '</span></div>';
            } else {
                throw new Exception($lang['error'] . ': ' . $stmt->error);
            }
            $stmt->close();
        }
    }

} catch (Exception $e) {
    echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Error!</strong><span class="block sm:inline"> ' . htmlspecialchars($e->getMessage()) . '</span></div>';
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
    <div class="container mx-auto max-w-5xl bg-white p-6 rounded-lg shadow-xl">
        <h1 class="text-3xl font-bold text-center text-gray-800 mb-8"><?php echo $lang['title']; ?></h1>

        <div class="mb-8 p-6 border border-gray-200 rounded-lg bg-gray-50">
            <?php
            $action_label = $lang['add'];
            $form_action = 'add';
            $mtrl_type_val = '';
            $req_usa_val = 0;
            $req_gen4_val = 0;
            $id_val = '';
            $is_edit_mode = false;

            // 3. 顯示編輯表單
            if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
                $is_edit_mode = true;
                $action_label = $lang['update'];
                $form_action = 'update';
                $id = (int)$_GET['edit'];

                try {
                    $sql = "SELECT * FROM c_mat_type WHERE id=?";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("i", $id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $row = $result->fetch_assoc();
                    $stmt->close();

                    if ($row) {
                        $mtrl_type_val = htmlspecialchars($row['Mtrl_type']);
                        $req_usa_val = (int)$row['req_usa'];
                        $req_gen4_val = (int)$row['req_gen4'];
                        $id_val = htmlspecialchars($row['id']);
                    }
                } catch (Exception $e) {
                    echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Error!</strong><span class="block sm:inline"> ' . htmlspecialchars($e->getMessage()) . '</span></div>';
                }
            }
            ?>
            <form method="post" action="" class="space-y-5">
                <?php if ($is_edit_mode): ?>
                    <input type="hidden" name="id" value="<?php echo $id_val; ?>">
                <?php endif; ?>

                <div>
                    <label for="mtrl_type" class="block text-sm font-medium text-gray-700"><?php echo $lang['mtrl_type']; ?></label>
                    <input type="text" name="mtrl_type" id="mtrl_type" value="<?php echo $mtrl_type_val; ?>" placeholder="<?php echo $lang['mtrl_type']; ?>" required class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>
                
                <div class="bg-white p-4 border border-gray-200 rounded-md shadow-sm">
                    <p class="block text-sm font-medium text-gray-700 mb-3">必填規則設定 / Requirement Rules</p>
                    <div class="flex flex-col sm:flex-row gap-6">
                        <div class="flex items-center">
                            <input type="checkbox" name="req_usa" id="req_usa" value="1" <?php echo ($req_usa_val == 1) ? 'checked' : ''; ?> class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded">
                            <label for="req_usa" class="ml-2 block text-sm text-gray-900 font-bold">
                                <?php echo $lang['req_usa']; ?> 
                            </label>
                        </div>
                        <div class="flex items-center">
                            <input type="checkbox" name="req_gen4" id="req_gen4" value="1" <?php echo ($req_gen4_val == 1) ? 'checked' : ''; ?> class="h-4 w-4 text-purple-600 focus:ring-purple-500 border-gray-300 rounded">
                            <label for="req_gen4" class="ml-2 block text-sm text-gray-900 font-bold">
                                <?php echo $lang['req_gen4']; ?> 
                            </label>
                        </div>
                    </div>
                    <p class="mt-2 text-sm text-gray-500">(勾選後，對應專案類型在列印條碼前必須綁定此類型的材料)</p>
                </div>

                <div>
                    <label for="lm_user" class="block text-sm font-medium text-gray-700"><?php echo $lang['lm_user']; ?></label>
                    <input type="text" name="lm_user" id="lm_user" value="<?php echo htmlspecialchars($current_user); ?>" readonly class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-100 text-gray-500 sm:text-sm cursor-not-allowed">
                </div>

                <button type="submit" name="<?php echo $form_action; ?>" class="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                    <?php echo $action_label; ?>
                </button>
            </form>
        </div>

        <h2 class="text-2xl font-semibold text-gray-700 mb-4">資料列表 / Data List</h2>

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
            <?php
            // 4. 顯示資料
            try {
                $sql = "SELECT id, Mtrl_type, req_usa, req_gen4, lm_user, lm_time FROM c_mat_type ORDER BY id DESC";
                $result = $conn->query($sql);

                if ($result->num_rows > 0) {
                    echo '<table class="min-w-full divide-y divide-gray-200" id="dataTable">';
                    echo '<thead>';
                    echo '<tr>
                            <th class="px-6 py-3 bg-green-500 text-left text-xs font-medium text-white uppercase tracking-wider">ID</th>
                            <th class="px-6 py-3 bg-green-500 text-left text-xs font-medium text-white uppercase tracking-wider">' . $lang['mtrl_type'] . '</th>
                            <th class="px-6 py-3 bg-green-500 text-left text-xs font-medium text-white uppercase tracking-wider">USA 規則</th>
                            <th class="px-6 py-3 bg-green-500 text-left text-xs font-medium text-white uppercase tracking-wider">Gen4 規則</th>
                            <th class="px-6 py-3 bg-green-500 text-left text-xs font-medium text-white uppercase tracking-wider">' . $lang['lm_user'] . '</th>
                            <th class="px-6 py-3 bg-green-500 text-left text-xs font-medium text-white uppercase tracking-wider">' . $lang['actions'] . '</th>
                          </tr>';
                    echo '</thead>';
                    echo '<tbody class="bg-white divide-y divide-gray-200">';

                    while($row = $result->fetch_assoc()) {
                        // 處理必填顯示樣式 (依據專案類型給予不同的視覺顏色)
                        $usa_badge = ($row["req_usa"] == 1) 
                            ? '<span class="bg-blue-100 text-blue-800 text-xs font-bold px-2 py-1 rounded">USA 必填</span>' 
                            : '<span class="bg-gray-100 text-gray-500 text-xs px-2 py-1 rounded">選填</span>';
                            
                        $gen4_badge = ($row["req_gen4"] == 1) 
                            ? '<span class="bg-purple-100 text-purple-800 text-xs font-bold px-2 py-1 rounded">Gen4 必填</span>' 
                            : '<span class="bg-gray-100 text-gray-500 text-xs px-2 py-1 rounded">選填</span>';

                        echo '<tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">' . htmlspecialchars($row["id"]) . '</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-700">' . htmlspecialchars($row["Mtrl_type"]) . '</td>
                                <td class="px-6 py-4 whitespace-nowrap">' . $usa_badge . '</td>
                                <td class="px-6 py-4 whitespace-nowrap">' . $gen4_badge . '</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    ' . htmlspecialchars($row["lm_user"]) . '<br>
                                    <span class="text-xs text-gray-400">' . htmlspecialchars($row["lm_time"]) . '</span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <a href="?edit=' . $row["id"] . '" class="text-indigo-600 hover:text-indigo-900 mr-4">' . $lang['edit'] . '</a>
                                    <a href="?delete=' . $row["id"] . '" onclick="return confirm(\'' . $lang['confirm_delete'] . '\');" class="text-red-600 hover:text-red-900">' . $lang['delete'] . '</a>
                                </td>
                              </tr>';
                    }
                    echo '</tbody>';
                    echo '</table>';
                } else {
                    echo '<p class="p-4 text-gray-500">' . $lang['no_data'] . '</p>';
                }
                $conn->close();

            } catch (Exception $e) {
                echo '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert"><strong class="font-bold">Error!</strong><span class="block sm:inline"> ' . htmlspecialchars($e->getMessage()) . '</span></div>';
            }
            ?>
        </div>
    </div>
    <script>
    function filterTable() {
        var input = document.getElementById("searchInput");
        var filter = input.value.toUpperCase();
        var table = document.getElementById("dataTable");
        var tr = table.getElementsByTagName("tr");
        for (var i = 1; i < tr.length; i++) {
            var rowContent = tr[i].textContent || tr[i].innerText;
            if (rowContent.toUpperCase().indexOf(filter) > -1) {
                tr[i].style.display = "";
            } else {
                tr[i].style.display = "none";
            }
        }
    }
    function resetSearch() {
        document.getElementById("searchInput").value = "";
        filterTable();
    }
    </script>
</body>
</html>