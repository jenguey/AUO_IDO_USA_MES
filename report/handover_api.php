<?php
// -------------------------------------------------------------------------
// 每日交接本 API (Handover API)
// 檔案位置: report/handover_api.php
// 功能: 處理交接紀錄的列表查詢、新增/修改、刪除
// -------------------------------------------------------------------------

// 設定回傳格式為 JSON
header('Content-Type: application/json; charset=utf-8');

// 引入資料庫連線 (請確認路徑是否正確，參考您之前的檔案是 ../batchapp/db.php)
include '../batchapp/db.php'; 

// 取得前端傳來的 action (使用 $_REQUEST 讓 GET 和 POST 都能接收)
$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';

// 準備回傳的陣列格式
$response = ['status' => 'error', 'message' => '未知的操作'];

try {
    switch ($action) {
        
        // ==========================================
        // 1. 讀取列表 (List)
        // ==========================================
        case 'list':
            $start = isset($_GET['start']) ? $_GET['start'] : date('Y-m-01');
            $end = isset($_GET['end']) ? $_GET['end'] : date('Y-m-d');
            
            // 使用預處理語句查詢日期區間內的資料，依照日期與ID降冪排序
            $sql = "SELECT id, report_date, shift_type, category, note_content, status, author, created_at, updated_at 
                    FROM handover_logs 
                    WHERE report_date >= ? AND report_date <= ? 
                    ORDER BY report_date DESC, id DESC";
                    
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('ss', $start, $end);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            $stmt->close();
            
            $response = [
                'status' => 'success',
                'data' => $data
            ];
            break;

        // ==========================================
        // 2. 儲存紀錄 (Save - 包含新增與修改)
        // ==========================================
        case 'save':
            $id = isset($_POST['id']) ? trim($_POST['id']) : '';
            $report_date = isset($_POST['report_date']) ? $_POST['report_date'] : '';
            $shift_type = isset($_POST['shift_type']) ? $_POST['shift_type'] : '';
            $category = isset($_POST['category']) ? $_POST['category'] : '';
            $status = isset($_POST['status']) ? $_POST['status'] : '';
            $note_content = isset($_POST['note_content']) ? $_POST['note_content'] : '';
            $author = isset($_POST['author']) ? trim($_POST['author']) : '';
            
            // 基本驗證
            if (empty($report_date) || empty($author) || empty($note_content)) {
                $response['message'] = '日期、填寫人員或交接內容不可為空';
                break;
            }

            if (empty($id)) {
                // [新增模式] INSERT
                $sql = "INSERT INTO handover_logs (report_date, shift_type, category, note_content, status, author, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, NOW())";
                $stmt = $conn->prepare($sql);
                // 注意：note_content 是大字串 (LONGTEXT)，使用 's' (string) 綁定即可
                $stmt->bind_param('ssssss', $report_date, $shift_type, $category, $note_content, $status, $author);
                
                if ($stmt->execute()) {
                    $response = ['status' => 'success', 'message' => '新增成功', 'insert_id' => $stmt->insert_id];
                } else {
                    $response['message'] = '新增失敗: ' . $stmt->error;
                }
                $stmt->close();

            } else {
                // [編輯模式] UPDATE
                $sql = "UPDATE handover_logs 
                        SET report_date = ?, shift_type = ?, category = ?, note_content = ?, status = ?, author = ? 
                        WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('ssssssi', $report_date, $shift_type, $category, $note_content, $status, $author, $id);
                
                if ($stmt->execute()) {
                    $response = ['status' => 'success', 'message' => '更新成功'];
                } else {
                    $response['message'] = '更新失敗: ' . $stmt->error;
                }
                $stmt->close();
            }
            break;

        // ==========================================
        // 3. 刪除紀錄 (Delete)
        // ==========================================
        case 'delete':
            $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
            
            if ($id <= 0) {
                $response['message'] = '無效的 ID';
                break;
            }

            $sql = "DELETE FROM handover_logs WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('i', $id);
            
            if ($stmt->execute()) {
                $response = ['status' => 'success', 'message' => '刪除成功'];
            } else {
                $response['message'] = '刪除失敗: ' . $stmt->error;
            }
            $stmt->close();
            break;

        default:
            $response['message'] = '無效的 Action 請求';
            break;
    }

} catch (Exception $e) {
    // 捕捉任何異常並回傳
    $response = [
        'status' => 'error',
        'message' => '系統發生錯誤: ' . $e->getMessage()
    ];
}

// 輸出 JSON 結果
echo json_encode($response);
// 確保結束腳本
exit;
?>