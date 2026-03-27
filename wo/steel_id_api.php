<?php
/**
 * steel_id_api.php
 * 環境: PHP 8.2.27, MariaDB 5.5.68
 * 功能: 產生條碼並驗證所有必填材料是否已綁定 (依據 USA/Gen4 專案類型動態卡控)
 */

include '../batchapp/db.php';

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);

function send_json($success, $data_or_message) {
    echo json_encode([
        'success' => $success,
        $success ? 'steel_ids' : 'message' => $data_or_message
    ]);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        send_json(false, 'Method Not Allowed');
    }

    $input_json = file_get_contents('php://input');
    $data = json_decode($input_json, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        send_json(false, 'Invalid JSON format');
    }

    if (!isset($data['action']) || $data['action'] !== 'generate') {
        send_json(false, 'Invalid action');
    }
    
    $work_order_id = filter_var($data['work_order_id'] ?? null, FILTER_VALIDATE_INT);
    $count = filter_var($data['count'] ?? null, FILTER_VALIDATE_INT);

    if ($work_order_id === false || $count === false || $count <= 0 || $count > 100) {
        send_json(false, 'Invalid parameters');
    }

    // ============================================================
    // [NEW] 嚴格檢查：根據專案類型 (USA 或 Gen4) 判斷對應的必填材料
    // ============================================================
    
    // 1. 取得該工單所屬的專案類型 (project_type)
    $project_type = 'USA'; // 預設值防呆
    $sql_ptype = "SELECT p.project_type 
                  FROM work_orders w 
                  LEFT JOIN projects p ON w.project_id = p.id 
                  WHERE w.id = ?";
    $stmt_ptype = $conn->prepare($sql_ptype);
    if ($stmt_ptype) {
        $stmt_ptype->bind_param('i', $work_order_id);
        $stmt_ptype->execute();
        $result_ptype = $stmt_ptype->get_result();
        if ($row_ptype = $result_ptype->fetch_assoc()) {
            if (!empty($row_ptype['project_type'])) {
                $project_type = $row_ptype['project_type'];
            }
        }
        $stmt_ptype->close();
    } else {
        throw new Exception("Project Type Query Error: " . $conn->error);
    }

    // 2. 依據專案類型，決定要檢查哪個必填欄位
    // 如果是 Gen4 就檢查 req_gen4 欄位，否則 (包含 USA) 檢查 req_usa 欄位
    $req_column = ($project_type === 'Gen4') ? 'req_gen4' : 'req_usa';
    
    // 3. 獲取該專案類型被標記為 "必填" 的材料類型名稱
    $required_types = [];
    $sql_req = "SELECT Mtrl_type FROM c_mat_type WHERE {$req_column} = 1";
    $result_req = $conn->query($sql_req);
    if ($result_req) {
        while ($row = $result_req->fetch_assoc()) {
            $required_types[] = $row['Mtrl_type'];
        }
    }

    // 4. 如果該專案類型有設定必填項目，才進行綁定比對
    if (!empty($required_types)) {
        // 查詢該工單目前已綁定了哪些類型
        $bound_types = [];
        $sql_bound = "SELECT DISTINCT material_type FROM material_bindings WHERE work_order_id = ?";
        
        $stmt_bound = $conn->prepare($sql_bound);
        if ($stmt_bound) {
            $stmt_bound->bind_param('i', $work_order_id);
            $stmt_bound->execute();
            $result_bound = $stmt_bound->get_result();
            while ($row = $result_bound->fetch_assoc()) {
                $bound_types[] = $row['material_type'];
            }
            $stmt_bound->close();
        } else {
            throw new Exception("Check Binding SQL Error: " . $conn->error);
        }

        // 比對：找出「在必填清單中」但「不在已綁定清單中」的項目
        $missing_types = [];
        foreach ($required_types as $req) {
            if (!in_array($req, $bound_types)) {
                $missing_types[] = $req;
            }
        }

        // 如果有缺漏，阻止列印並回傳詳細錯誤 (包含提示專案類型)
        if (!empty($missing_types)) {
            $missing_str = implode(', ', $missing_types);
            $err_msg = sprintf(
                "Missing Required Materials for [%s] project! Please bind: [ %s ] first. / 此 [%s] 專案缺少必填材料，請先綁定： %s",
                $project_type, $missing_str, $project_type, $missing_str
            );
            send_json(false, $err_msg);
        }
    }
    // ============================================================
    // [END NEW] 檢查結束
    // ============================================================

    // 5. 準備 ID 格式參數
    $date_part = date('ymd'); 
    $prefix_pattern = "Z1P{$date_part}US"; 
    
    // 6. 開始交易
    $conn->begin_transaction();

    // 找出最大流水號
    $sql_check = "SELECT steel_id_no FROM steel_ids WHERE steel_id_no LIKE ? ORDER BY steel_id_no DESC LIMIT 1 FOR UPDATE";
    $stmt_check = $conn->prepare($sql_check);
    $like_param = $prefix_pattern . '%';
    $stmt_check->bind_param('s', $like_param);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    $current_max_seq = 0;
    if ($row = $result_check->fetch_assoc()) {
        $suffix = substr($row['steel_id_no'], -4);
        if (is_numeric($suffix)) {
            $current_max_seq = (int)$suffix;
        }
    }
    $stmt_check->close();

    // 7. 寫入 DB
    $generated_ids = [];
    $sql_insert = "INSERT INTO steel_ids (work_order_id, steel_id_no) VALUES (?, ?)";
    $stmt_insert = $conn->prepare($sql_insert);
    $insert_steel_id = '';
    $stmt_insert->bind_param('is', $work_order_id, $insert_steel_id);

    for ($i = 1; $i <= $count; $i++) {
        $next_seq = $current_max_seq + $i;
        $seq_str = str_pad((string)$next_seq, 4, '0', STR_PAD_LEFT);
        $insert_steel_id = $prefix_pattern . $seq_str;
        
        if (!$stmt_insert->execute()) {
            throw new Exception("Insert Error: " . $stmt_insert->error);
        }
        $generated_ids[] = $insert_steel_id;
    }

    $stmt_insert->close();
    $conn->commit();

    send_json(true, $generated_ids);

} catch (Exception $e) {
    if (isset($conn) && $conn->connect_errno === 0) {
        $conn->rollback();
    }
    error_log("Steel ID API Error: " . $e->getMessage());
    http_response_code(500);
    send_json(false, "Internal Server Error: " . $e->getMessage());
}
?>