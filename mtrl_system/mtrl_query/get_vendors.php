<?php
// PHP 8.2 & MariaDB 5.5.68 (使用 MySQLi 連線)
// 程式用途：根據預設庫存類型 'STOCK' 和選擇的材料類型獲取廠商列表。
include '../../batchapp/db.php'; 

// 檢查資料庫連線是否為 mysqli 物件且無錯誤
if (!isset($conn) || $conn->connect_error) {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(["error" => "Database connection failed or not available."]);
    exit;
}

// 庫存類型固定為 'STOCK'
$stockType = 'STOCK';
$mtrlType = $_GET['mtrl_type'] ?? '';

// 檢查材料類型參數是否有效
if (empty($mtrlType)) {
    header('Content-Type: application/json');
    echo json_encode([]);
    exit;
}

$result = [];

try {
    // 準備 SQL 查詢 (需要兩個參數)
    $sql = "SELECT DISTINCT b.vendor 
            FROM h_mat_summary a 
            LEFT JOIN c_mat_mtrltype b ON a.mtrl_name = b.mtrl_name 
            WHERE a.mtrl_type = ? AND b.mtrl_type = ? AND b.vendor IS NOT NULL";
    
    // 使用 MySQLi 預備語句
    $stmt = $conn->prepare($sql);
    
    if ($stmt === false) {
        throw new Exception("Prepare failed: " . $conn->error);
    }

    // 綁定參數 (ss: string, string)
    $stmt->bind_param('ss', $stockType, $mtrlType);
    $stmt->execute();
    
    // 獲取結果集
    $res = $stmt->get_result();
    
    // 遍歷結果並放入陣列
    while ($row = $res->fetch_assoc()) {
        $result[] = $row['vendor'];
    }
    
    $stmt->close();
    
    // 返回JSON格式的結果
    header('Content-Type: application/json');
    echo json_encode($result);
    
} catch(Exception $e) {
    // 錯誤處理
    header('Content-Type: application/json');
    http_response_code(500); 
    error_log("DB Error in get_vendors.php: " . $e->getMessage());
    echo json_encode(["error" => "Query failed: " . $e->getMessage()]);
}
?>