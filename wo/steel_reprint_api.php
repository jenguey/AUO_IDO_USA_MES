<?php
/**
 * steel_reprint_api.php
 * 環境: PHP 8.2.27, MariaDB 5.5.68
 * 功能: 驗證浪板條碼是否存在，用於重印功能
 */

include '../batchapp/db.php';

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);

function send_json($success, $message) {
    echo json_encode(['success' => $success, 'message' => $message]);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        send_json(false, 'Method Not Allowed');
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $steel_id = trim($input['steel_id'] ?? '');

    if (empty($steel_id)) {
        send_json(false, 'Empty Steel ID / 條碼為空');
    }

    // 檢查資料庫中是否存在此條碼
    // 注意：這裡只檢查存在性，不限制工單狀態，因為可能是完工後補印
    $sql = "SELECT id FROM steel_ids WHERE steel_id_no = ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    
    if (!$stmt) {
        throw new Exception("DB Prepare Error: " . $conn->error);
    }

    $stmt->bind_param('s', $steel_id);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        send_json(true, 'Valid ID');
    } else {
        send_json(false, 'ID Not Found / 找不到此條碼紀錄');
    }

    $stmt->close();

} catch (Exception $e) {
    error_log("Reprint API Error: " . $e->getMessage());
    send_json(false, "System Error: " . $e->getMessage());
}
?>