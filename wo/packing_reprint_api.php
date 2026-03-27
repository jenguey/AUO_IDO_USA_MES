<?php
/**
 * packing_reprint_api.php
 * 功能: 驗證 Packing List No 並回傳標籤所需資訊
 */

include '../batchapp/db.php'; // 請確認路徑是否需調整

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);

function send_json($success, $data_or_msg) {
    if ($success) {
        echo json_encode(['success' => true, 'data' => $data_or_msg]);
    } else {
        echo json_encode(['success' => false, 'message' => $data_or_msg]);
    }
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        send_json(false, 'Method Not Allowed');
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $pl_no = trim($input['packing_list_no'] ?? '');

    if (empty($pl_no)) {
        send_json(false, 'Please enter Packing List No. / 請輸入單號');
    }

    // 查詢 Packing List 及其關聯的工單資訊
    // 我們需要 工單號 (Order No) 和 總數量 (Total Count) 印在標籤上
    $sql = "
        SELECT 
            pl.packing_list_no,
            pl.total_steel_count,
            DATE_FORMAT(pl.created_at, '%Y-%m-%d') as created_date,
            w.order_no,
            p.project_name
        FROM packing_lists pl
        LEFT JOIN work_orders w ON pl.work_order_id = w.id
        LEFT JOIN projects p ON w.project_id = p.id
        WHERE pl.packing_list_no = ?
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("DB Prepare Error: " . $conn->error);
    }

    $stmt->bind_param('s', $pl_no);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        // 回傳標籤需要的資料
        send_json(true, [
            'pl_no' => $row['packing_list_no'],
            'order_no' => $row['order_no'] ?? 'N/A',
            'qty' => $row['total_steel_count'],
            'date' => $row['created_date'],
            'project' => $row['project_name'] ?? ''
        ]);
    } else {
        send_json(false, 'Packing List Not Found / 找不到此裝箱單');
    }

    $stmt->close();

} catch (Exception $e) {
    error_log("Packing Reprint API Error: " . $e->getMessage());
    send_json(false, "System Error: " . $e->getMessage());
}
?>