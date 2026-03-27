<?php
// PHP 8.2 & MariaDB 5.5.68 (使用 MySQLi 連線)
// 程式用途：根據預設的 'STOCK' 庫存類型獲取所有材料類型。
include '../../batchapp/db.php'; 

// 檢查資料庫連線是否為 mysqli 物件且無錯誤
if (!isset($conn) || $conn->connect_error) {
    header('Content-Type: application/json');
    http_response_code(500);
    // 輸出更通用的錯誤訊息，避免暴露連線細節
    echo json_encode(["error" => "Database connection failed or not available."]);
    exit;
}

// 庫存類型固定為 'STOCK'
$stockType = 'STOCK';
$result = [];

try {
    // 準備 SQL 查詢
    $sql = "SELECT DISTINCT b.mtrl_type 
            FROM h_mat_summary a 
            LEFT JOIN c_mat_mtrltype b ON a.mtrl_name = b.mtrl_name 
            WHERE a.mtrl_type = ? AND b.mtrl_type IS NOT NULL";
    
    // 使用 MySQLi 預備語句
    $stmt = $conn->prepare($sql);
    
    if ($stmt === false) {
        throw new Exception("Prepare failed: " . $conn->error);
    }

    // 綁定參數 (s: string)
    $stmt->bind_param('s', $stockType);
    $stmt->execute();
    
    // 獲取結果集
    $res = $stmt->get_result();
    
    // 遍歷結果並放入陣列
    while ($row = $res->fetch_assoc()) {
        $result[] = $row['mtrl_type'];
    }
    
    $stmt->close();
    
    // 返回JSON格式的結果
    header('Content-Type: application/json');
    echo json_encode($result);
    
} catch(Exception $e) {
    // 錯誤處理
    header('Content-Type: application/json');
    http_response_code(500); 
    error_log("DB Error in get_mtrl_types.php: " . $e->getMessage());
    echo json_encode(["error" => "Query failed: " . $e->getMessage()]);
}

// $conn 在 db.php 中創建，通常不在這裡關閉。
?>