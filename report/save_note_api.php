<?php
// 檔案位置: report/save_note_api.php
// 功能: 接收交接本內容並儲存 (支援 Insert 或 Update)

header('Content-Type: application/json');
include '../batchapp/db.php'; // 確保路徑正確指向您的 db.php

$response = ['status' => 'error', 'message' => ''];

try {
    // 1. 檢查連線
    if ($conn->connect_error) {
        throw new Exception("DB Connection failed: " . $conn->connect_error);
    }

    // 2. 接收 JSON 資料
    $input = json_decode(file_get_contents('php://input'), true);
    
    $date = $input['date'] ?? '';
    $shift = $input['shift'] ?? 'All';
    $content = $input['content'] ?? '';
    $author = $input['author'] ?? ''; // 預留欄位

    if (empty($date)) {
        throw new Exception("缺少日期參數");
    }

    // 3. 執行 Insert 或 Update (使用 ON DUPLICATE KEY UPDATE)
    // 這樣如果當天該班別已經有紀錄，就會變成更新，否則新增
    $sql = "INSERT INTO shift_notes (report_date, shift_type, note_content, author, updated_at) 
            VALUES (?, ?, ?, ?, NOW()) 
            ON DUPLICATE KEY UPDATE 
            note_content = VALUES(note_content), 
            author = VALUES(author), 
            updated_at = NOW()";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("SQL Prepare failed: " . $conn->error);
    }

    $stmt->bind_param('ssss', $date, $shift, $content, $author);

    if ($stmt->execute()) {
        $response['status'] = 'success';
        $response['message'] = '儲存成功';
        $response['timestamp'] = date('Y-m-d H:i:s');
    } else {
        throw new Exception("Execute failed: " . $stmt->error);
    }
    
    $stmt->close();

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
$conn->close();
?>