<?php
// get_inventory_details.php
// 用途：接收 mtrl_name，回傳該材料目前在庫 (STOCK) 的詳細條碼清單
header('Content-Type: application/json; charset=utf-8');

include '../../batchapp/db.php'; 

if ($conn->connect_error) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}
$conn->set_charset("utf8");

$mtrl_name = $_GET['mtrl_name'] ?? '';

if (empty($mtrl_name)) {
    echo json_encode([]);
    exit;
}

try {
    // 查詢條件：名稱相符 且 狀態為 'N' (在庫/未使用)
    // 您可以根據需求顯示條碼、數量、生產日、有效日、入庫時間
    $sql = "SELECT Mtrl_barcode, Total_qty, Product_date, use_date, lm_time 
            FROM h_dax_mtrl_issue 
            WHERE Mtrl_name = ? AND is_used = 'N' 
            ORDER BY use_date ASC, lm_time ASC";
            
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $mtrl_name);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    
    echo json_encode($data);
    $stmt->close();

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}

$conn->close();
?>