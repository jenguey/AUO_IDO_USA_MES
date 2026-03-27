<?php
// get_options.php
// 環境: PHP 8.2, MariaDB 5.5
header('Content-Type: application/json; charset=utf-8');

include '../../batchapp/db.php'; // 確保此路徑正確，$conn 在此建立

if ($conn->connect_error) {
    echo json_encode(['error' => 'Connection failed']);
    exit;
}
$conn->set_charset("utf8");

// 獲取參數並防禦 XSS (雖然後端主要防 SQL Injection)
$params = $_GET;

// 定義允許的欄位，防止 SQL 注入
$allowed_columns = [
    'Mtrl_type', 'Vendor', 'Brand', 'Model', 
    'Spec1', 'Spec2', 'Spec3', 'Spec4', 'Spec5', 
    'Spec6', 'Spec7', 'Spec8', 'Spec9', 'Spec10'
];

$where_conditions = [];

// 動態構建 WHERE 子句 (使用 real_escape_string 因為是動態拼接條件)
foreach ($allowed_columns as $col) {
    // 前端傳來的 key 都是小寫 (例如 mtrl_type)，對應資料庫欄位 (例如 Mtrl_type)
    $key = strtolower($col);
    if (!empty($params[$key])) {
        $safe_val = $conn->real_escape_string($params[$key]);
        $where_conditions[] = "$col = '$safe_val'";
    }
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(' AND ', $where_conditions) : "";
$type = $params['type'] ?? '';

$sql = "";
$column_name = "";

switch ($type) {
    case 'mtrl_type':
        $sql = "SELECT DISTINCT Mtrl_type FROM c_mat_mtrltype";
        $column_name = 'Mtrl_type';
        break;
    case 'vendor':
        $sql = "SELECT DISTINCT Vendor FROM c_mat_mtrltype $where_clause";
        $column_name = 'Vendor';
        break;
    case 'brand':
        $sql = "SELECT DISTINCT Brand FROM c_mat_mtrltype $where_clause";
        $column_name = 'Brand';
        break;
    case 'model':
        $sql = "SELECT DISTINCT Model FROM c_mat_mtrltype $where_clause";
        $column_name = 'Model';
        break;
    case 'spec1': case 'spec2': case 'spec3': case 'spec4': case 'spec5':
    case 'spec6': case 'spec7': case 'spec8': case 'spec9': case 'spec10':
        // spec_column 來自前端，例如 Spec1
        $req_col = $params['spec_column'] ?? 'Spec012';
        // 簡單驗證 req_col 是否安全
        if (!preg_match('/^Spec\d+$/', $req_col)) $req_col = 'Spec1'; 
        
        $sql = "SELECT DISTINCT $req_col FROM c_mat_mtrltype $where_clause";
        $column_name = $req_col;
        break;
    case 'mtrl_name':
        $sql = "SELECT DISTINCT Mtrl_name FROM c_mat_mtrltype $where_clause";
        $column_name = 'Mtrl_name';
        break;
    default:
        echo json_encode([]);
        exit;
}

// 執行查詢
$options = [];
if ($sql) {
    $result = $conn->query($sql);
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            if (!empty($row[$column_name])) {
                $options[] = $row[$column_name];
            }
        }
    }
}

// 移除空白並重新索引
echo json_encode(array_values(array_unique(array_filter($options))));

$conn->close();
?>