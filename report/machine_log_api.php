<?php
// 檔案位置: report/machine_log_api.php
// 功能: 機況紀錄的 CRUD 介面 (已修正支援區間查詢)

header('Content-Type: application/json');
// 請確認您的 db.php 路徑是否正確，根據您提供的檔案保留原樣
include '../batchapp/db.php'; 

$response = ['status' => 'error', 'message' => ''];

try {
    // 檢查資料庫連線
    if ($conn->connect_error) {
        throw new Exception("DB Connection failed: " . $conn->connect_error);
    }

    // 取得動作指令 (支援 POST 或 GET)
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    // --- 1. 查詢列表 (List) - 修改為支援區間 ---
    if ($action === 'list') {
        // 接收 start 和 end，若前端沒傳，則預設為當天
        $start_date = $_GET['start'] ?? date('Y-m-d');
        $end_date   = $_GET['end']   ?? date('Y-m-d');

        // 修改重點：
        // 1. WHERE log_date BETWEEN ? AND ? (查詢區間)
        // 2. ORDER BY log_date DESC, start_time DESC (最新的日期排上面，同天較晚的時間排上面)
        $sql = "SELECT * FROM machine_manual_logs 
                WHERE log_date BETWEEN ? AND ? 
                ORDER BY log_date DESC, start_time DESC, id DESC";
        
        $stmt = $conn->prepare($sql);
        
        // 修改參數綁定：原本是 's' (一個字串)，現在變成 'ss' (兩個字串：開始日, 結束日)
        $stmt->bind_param('ss', $start_date, $end_date);
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        
        echo json_encode(['status' => 'success', 'data' => $data]);
        exit;
    }

    // --- 2. 儲存 (新增/修改) ---
    if ($action === 'save') {
        $id = $_POST['id'] ?? '';
        $log_date = $_POST['log_date'] ?? date('Y-m-d');
        $eqp_id = $_POST['eqp_id'] ?? '';
        $issue_type = $_POST['issue_type'] ?? 'Fault';
        $description = $_POST['description'] ?? '';
        $start_time = $_POST['start_time'] ?? date('H:i');
        // 結束時間允許為空
        $end_time = !empty($_POST['end_time']) ? $_POST['end_time'] : null;
        $status = $_POST['status'] ?? 'Open';
        $reporter = $_POST['reporter'] ?? '';

        if (empty($eqp_id) || empty($description)) {
            throw new Exception("機台與描述為必填欄位");
        }

        if (!empty($id)) {
            // Update (更新)
            // SQL 語法：根據 ID 更新資料
            $sql = "UPDATE machine_manual_logs SET 
                    log_date=?, eqp_id=?, issue_type=?, description=?, start_time=?, end_time=?, status=?, reporter=? 
                    WHERE id=?";
            $stmt = $conn->prepare($sql);
            // 參數綁定: 8個字串(s) + 1個整數(i)
            $stmt->bind_param('ssssssssi', $log_date, $eqp_id, $issue_type, $description, $start_time, $end_time, $status, $reporter, $id);
        } else {
            // Insert (新增)
            $sql = "INSERT INTO machine_manual_logs (log_date, eqp_id, issue_type, description, start_time, end_time, status, reporter) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            // 參數綁定: 8個字串(s)
            $stmt->bind_param('ssssssss', $log_date, $eqp_id, $issue_type, $description, $start_time, $end_time, $status, $reporter);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => '儲存成功']);
        } else {
            throw new Exception("SQL Error: " . $stmt->error);
        }
        exit;
    }

    // --- 3. 刪除 (Delete) ---
    if ($action === 'delete') {
        $id = $_POST['id'] ?? '';
        if (empty($id)) throw new Exception("Missing ID");
        
        $sql = "DELETE FROM machine_manual_logs WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $id);
        
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => '刪除成功']);
        } else {
            throw new Exception("Delete failed");
        }
        exit;
    }

} catch (Exception $e) {
    // 捕捉錯誤並回傳 JSON 格式的錯誤訊息
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

// 關閉資料庫連線
$conn->close();
?>