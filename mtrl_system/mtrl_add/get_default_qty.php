<?php
// get_default_qty.php
header('Content-Type: application/json');

include '../../batchapp/db.php';

if ($conn->connect_error) {
    die(json_encode(["error" => "Connection failed"]));
}

$mtrl_name = $_GET['mtrl_name'] ?? '';
$default_qty = 0;

if ($mtrl_name) {
    // 使用 Prepared Statement 防止 SQL Injection
    $stmt = $conn->prepare("SELECT default_qty FROM c_mat_mtrltype WHERE mtrl_name = ?");
    $stmt->bind_param("s", $mtrl_name);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $default_qty = $row['default_qty'];
    }
    $stmt->close();
}

echo json_encode(["default_qty" => $default_qty]);
$conn->close();
?>