<?php
// get_inventory_details.php
// 用途：接收 mtrl_name，回傳該材料的「進出流水帳 (Inventory Ledger)」明細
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
    // 查詢條件：名稱相符的所有進出紀錄 (不再限制 is_used = 'N')
    // 新增：擷取 issue_type(進出類型)、outbound_reason(用途)、target_work_order(工單)
    $sql = "SELECT Mtrl_barcode, Total_qty, Product_date, use_date, lm_time, 
                   issue_type, is_used, outbound_reason, target_work_order
            FROM h_dax_mtrl_issue 
            WHERE Mtrl_name = ? 
            ORDER BY lm_time DESC"; // 改為依異動時間由新到舊排序
            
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