<?php
// 檔案: api_get_glass_info.php
include '../../batchapp/db.php'; 

header('Content-Type: application/json');

// 取得前端傳來的 carton no (條碼)
$carton_no = $_GET['carton_no'] ?? '';

if (empty($carton_no)) {
    echo json_encode(['error' => 'Missing carton no']);
    exit;
}

if (!isset($conn) || $conn->connect_error) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

try {
    // 執行查詢，注意 carton no 中間有空白，必須使用反引號 ` `
    // 原本的寫法：$sql = "SELECT * FROM `glass_info_f` WHERE `carton no` = ?";
    // 修改為：
    $sql = "SELECT `glass id`, `shipping no` FROM `glass_info_f` WHERE `carton no` = ?";
    $stmt = $conn->prepare($sql);
    
    if (!$stmt) {
        throw new Exception($conn->error);
    }
    
    $stmt->bind_param('s', $carton_no);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    
    $stmt->close();
    echo json_encode($data);

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}

if(isset($conn)) $conn->close();
?>