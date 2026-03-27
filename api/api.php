<?php
// 文件路徑: USA/api.php
// 功能: 提供外部系統抓取資料的標準 API 介面 (RESTful style GET)

// 1. 設定標頭 (Headers)
// 允許跨網域存取 (CORS)，若只限內部使用可拿掉 Access-Control-Allow-Origin
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET");

// 2. 引入資料庫連線
// 請確認路徑是否正確，假設此檔案在 USA/ 目錄下
include 'batchapp/db.php'; 

// 3. 設定 API 金鑰 (簡易驗證機制)
// ⚠️ 建議修改此字串，外部呼叫時必須帶上此 key
define('API_SECRET_KEY', 'MySecretKey123456');

// 初始化回應結構
$response = [
    'status' => 'error',
    'message' => '',
    'data' => null
];

try {
    // 4. 安全驗證
    $api_key = $_GET['api_key'] ?? '';
    if ($api_key !== API_SECRET_KEY) {
        http_response_code(401); // Unauthorized
        throw new Exception("Invalid or missing API Key.");
    }

    // 5. 獲取請求動作 (Action) 與 參數
    $action = $_GET['action'] ?? '';
    
    // 根據 action 決定要抓什麼資料
    switch ($action) {

        // --- 新增功能範例：查詢某日產量 (by date) ---
        case 'get_daily_production':
            // 1. 接收參數 (日期)，若沒傳則預設今天
            $date = $_GET['date'] ?? date('Y-m-d');
            
            // 2. 設定時間範圍 (當天 00:00:00 ~ 23:59:59)
            $start_time = "$date 00:00:00";
            $end_time = "$date 23:59:59";

            // 3. 準備 SQL (這裡以 inspenction_report 為例)
            $sql = "SELECT COUNT(Steel_ID) as total_count 
                    FROM inspenction_report 
                    WHERE Create_Time BETWEEN ? AND ?";
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('ss', $start_time, $end_time);
            $stmt->execute();
            $result = $stmt->get_result();
            $data = $result->fetch_assoc();

            // 4. 回傳結果
            $response['status'] = 'success';
            $response['data'] = [
                'date' => $date,
                'production_count' => $data['total_count']
            ];
            $stmt->close();
            break;
        
        // 案例 A: 查詢工單資訊 (by order_no)
        case 'get_work_order':
            $order_no = $_GET['order_no'] ?? '';
            if (empty($order_no)) throw new Exception("Missing parameter: order_no");

            $sql = "SELECT id, order_no, project_id, quantity, status, created_at FROM work_orders WHERE order_no = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('s', $order_no);
            $stmt->execute();
            $result = $stmt->get_result();
            $data = $result->fetch_assoc();
            
            if ($data) {
                $response['status'] = 'success';
                $response['data'] = $data;
            } else {
                throw new Exception("Work Order not found.");
            }
            $stmt->close();
            break;

        // 案例 B: 查詢浪板檢測結果 (by Steel_ID) - 配合新資料表結構
        case 'get_steel_info':
            $steel_id = $_GET['steel_id'] ?? '';
            if (empty($steel_id)) throw new Exception("Missing parameter: steel_id");

            // 查詢 inspenction_report (注意您的資料表拼寫)
            // 這裡使用您更新後的 Steel_ID 欄位
            $sql = "SELECT 
                        Create_Time, 
                        EQP_ID, 
                        Module_ID, 
                        Steel_ID, 
                        Inspenction_Reasult, 
                        Inspenction_Reasult_Module_No 
                    FROM inspenction_report 
                    WHERE Steel_ID = ? 
                    ORDER BY Create_Time DESC 
                    LIMIT 1";
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('s', $steel_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $data = $result->fetch_assoc();

            if ($data) {
                $response['status'] = 'success';
                $response['data'] = $data;
            } else {
                throw new Exception("Steel ID inspection record not found.");
            }
            $stmt->close();
            break;

        // 案例 C: 查詢最近的報警紀錄 (Alarm)
        case 'get_recent_alarms':
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
            
            // 使用新欄位 Report_Type01
            $sql = "SELECT Create_Time, EQP_ID, Data_01, Data_02 
                    FROM alarm_report 
                    WHERE Report_Type01 = 'EQP_Alarm' 
                    ORDER BY Create_Time DESC LIMIT ?";
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('i', $limit);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $alarms = [];
            while ($row = $result->fetch_assoc()) {
                $alarms[] = $row;
            }
            
            $response['status'] = 'success';
            $response['data'] = $alarms;
            $stmt->close();
            break;

        default:
            throw new Exception("Unknown action: " . htmlspecialchars($action));
    }

} catch (Exception $e) {
    // 錯誤處理
    $response['status'] = 'error';
    $response['message'] = $e->getMessage();
}

// 6. 輸出 JSON
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>