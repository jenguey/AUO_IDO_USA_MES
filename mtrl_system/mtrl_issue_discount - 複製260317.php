<?php
date_default_timezone_set("Asia/Taipei");
header('Content-Type: application/json');

// --- PHP 8.2 優化: 設置 MySQLi 錯誤報告 ---
// 啟用例外處理，取代傳統的錯誤檢查
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
// 關閉直接顯示錯誤，防止污染 JSON
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// 資料庫連接設置 (請注意：在實際 QTS 環境中，這些資訊應從安全配置中獲取)
// 由於您使用了 include '../batchapp/db.php';，我假設連接參數在 db.php 中。
// 為了程式碼的完整性，我保留了您的原連接參數，但將其註釋掉，
// 假設 db.php 提供了 $conn 變數或必要的連接資訊。
/*
$servername = '192.168.0.150';
$dbname = 'ido';
$username = 'pv_power';
$password = 'pv$power';
*/

// 包含資料庫連接程式碼 (假設它建立了一個 $conn 連接物件)
include '../batchapp/db.php'; 

try {
    // 創建連接 (如果 db.php 沒有建立 $conn，則使用原參數)
    // 由於您要求使用 include '../batchapp/db.php';，我假設連接已在此處建立，
    // 否則，請在 db.php 中實作連接邏輯。
    // 如果 db.php 僅包含連接參數，請取消註釋下方代碼並替換為實際參數：
    // $conn = new mysqli($servername, $username, $password, $dbname);
    
    // 由於我無法得知 db.php 的內容，為確保程式碼執行，我將預設使用您的舊連接邏輯（但優化為 Try-Catch）
    //$conn = new mysqli('192.168.1.150', 'pv_power', 'pv$power', 'ido');

    // 檢查連接
    if ($conn->connect_error) {
        throw new Exception("資料庫連接失敗 / DB Connection Failed: " . $conn->connect_error);
    }

    // 設定 UTF-8
    $conn->query("SET NAMES utf8mb4"); // 採用 utf8mb4 更好的支援中文和 Emoji
    $conn->autocommit(false); // 開始事務處理

    // 獲取表單數據
    $mtrl_barcodes_input = $_POST["Mtrl_barcode"] ?? '';
    // 將輸入的條碼分割成陣列，過濾空行並去重
    $mtrl_barcodes = array_unique(array_filter(explode("\n", str_replace("\r", "", $mtrl_barcodes_input))));

    if (empty($mtrl_barcodes)) {
        echo json_encode(['success' => false, 'message' => "請輸入材料條碼 / Please enter material barcodes."]);
        exit;
    }

    // 當前日期時間
    $current_date = date('Y-m-d');
    $current_time = date('Y-m-d H:i:s');

    $ok = 0;
    $ng_messages = [];

    foreach ($mtrl_barcodes as $mtrl_barcode) {
        $mtrl_barcode = trim($mtrl_barcode);
        if (empty($mtrl_barcode)) continue;

        try {
            // --- 1. 查詢上一筆相同材料條碼的記錄 ---
            $sql = "SELECT Product_date, Remain_qty, mtrl_name, use_date, total_qty 
                    FROM h_dax_mtrl_issue 
                    WHERE Mtrl_barcode = ? 
                    ORDER BY lm_time DESC 
                    LIMIT 1";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $mtrl_barcode);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($row = $result->fetch_assoc()) {
                $total_qty = (int)$row['total_qty']; // 確保為整數
                $product_date = $row['Product_date'];
                $prev_remain_qty = (int)$row['Remain_qty']; // 確保為整數
                $new_remain_qty = $prev_remain_qty - $total_qty;

                $mtrl_name = $row['mtrl_name'];
                $use_date = $row['use_date'];
            } else {
                // 如果找不到記錄，表示這是未知的條碼或初始狀態，應視為失敗或要求手動輸入數量 (此處按原邏輯保留為失敗處理)
                $ng_messages[] = "材料 $mtrl_barcode / Mtrl $mtrl_barcode 找不到發料依據 / Issue basis not found.";
                continue; // 處理下一條條碼
            }

            // 剩餘數量不足
            if ($new_remain_qty < 0) {
                $ng_messages[] = "材料 $mtrl_barcode / Mtrl $mtrl_barcode 發料失敗: 剩餘數量不足 ({$prev_remain_qty} - {$total_qty} < 0) / Issue Failed: Insufficient Remaining Qty.";
                continue; // 處理下一條條碼
            }

            // --- 2. 插入新記錄 (發料 Inuse) ---
            $sql = "INSERT INTO h_dax_mtrl_issue 
                    (mtrl_name, use_date, Mtrl_barcode, Total_qty, mfg_date, Product_date, Remain_qty, issue_type, lm_user, lm_time, is_used) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'Inuse', 'system', ?, 'I')";
            $stmt_insert = $conn->prepare($sql);
            $stmt_insert->bind_param("sssissis", 
                $mtrl_name, $use_date, $mtrl_barcode, $total_qty, 
                $current_date, $product_date, $new_remain_qty, $current_time);
            
            if (!$stmt_insert->execute()) {
                 throw new Exception("材料 $mtrl_barcode / Mtrl $mtrl_barcode 插入發料記錄失敗 / Failed to insert issue record.");
            }

            // --- 3. 更新 is_used 狀態 ---
            // 檢查當前條碼的最新剩餘數量 (理論上應該是 $new_remain_qty)
            if ($new_remain_qty == 0) {
                // 如果剩餘數量為 0，則將所有相同條碼的記錄標記為 'Y' (已用完)
                $sql_update = "UPDATE h_dax_mtrl_issue SET is_used='Y' WHERE Mtrl_barcode=?";
                $stmt_update_used = $conn->prepare($sql_update);
                $stmt_update_used->bind_param("s", $mtrl_barcode);
                $stmt_update_used->execute();
            }

            // --- 4. 取得最小 limit_use_date ---
            $mix_use_date_Q = "SELECT MIN(use_date) as min_date  
                               FROM h_dax_mtrl_issue
                               WHERE mtrl_name = ? AND is_used IN ('N','I')";
            $stmt_date = $conn->prepare($mix_use_date_Q);
            $stmt_date->bind_param("s", $mtrl_name);
            $stmt_date->execute();
            $result_min_date = $stmt_date->get_result();
            // 如果有庫存，則取最小使用日期，否則使用當前日期
            $limit_use_date_1 = $current_date; 
            if ($row1 = $result_min_date->fetch_assoc()) {
                 if ($row1['min_date'] !== null) {
                    $limit_use_date_1 = $row1['min_date'];
                 }
            }

            // --- 5. 更新 h_mat_summary WIP (增加發料數量) ---
            $sql_summary = "SELECT qty FROM h_mat_summary WHERE mtrl_name=? AND mtrl_type='WIP' FOR UPDATE"; // 加上 FOR UPDATE 鎖定
            $stmt_sum_wip = $conn->prepare($sql_summary);
            $stmt_sum_wip->bind_param("s", $mtrl_name);
            $stmt_sum_wip->execute();
            $result_sum_wip = $stmt_sum_wip->get_result();

            if ($row_sum_wip = $result_sum_wip->fetch_assoc()) {
                $new_qty = (int)$row_sum_wip['qty'] + $total_qty;
                $sql_update = "UPDATE h_mat_summary SET qty=?, lm_time=?, limit_use_date=? WHERE mtrl_name=? AND mtrl_type='WIP'";
                $stmt_update_wip = $conn->prepare($sql_update);
                $stmt_update_wip->bind_param("isss", $new_qty, $current_time, $limit_use_date_1, $mtrl_name);
                $stmt_update_wip->execute();
            } else {
                $sql_insert = "INSERT INTO h_mat_summary (mtrl_name, qty, limit_use_date, lm_time, mtrl_type) VALUES (?, ?, ?, ?, 'WIP')";
                $stmt_insert_wip = $conn->prepare($sql_insert);
                $stmt_insert_wip->bind_param("siss", $mtrl_name, $total_qty, $limit_use_date_1, $current_time);
                $stmt_insert_wip->execute();
            }

            // --- 6. 更新 h_mat_summary STOCK (減少發料數量) ---
            $sql_summary_stock = "SELECT qty FROM h_mat_summary WHERE mtrl_name=? AND mtrl_type='STOCK' FOR UPDATE"; // 加上 FOR UPDATE 鎖定
            $stmt_sum_stock = $conn->prepare($sql_summary_stock);
            $stmt_sum_stock->bind_param("s", $mtrl_name);
            $stmt_sum_stock->execute();
            $result_sum_stock = $stmt_sum_stock->get_result();

            if ($row_sum_stock = $result_sum_stock->fetch_assoc()) {
                $new_qty = (int)$row_sum_stock['qty'] - $total_qty;
                
                // 檢查庫存數量是否足夠
                if ($new_qty < 0) {
                     // 庫存不足，回滾本次操作，並記錄失敗訊息
                     $ng_messages[] = "材料 $mtrl_barcode / Mtrl $mtrl_barcode 庫存不足 (STOCK -{$total_qty} < 0) / Insufficient STOCK Qty.";
                     throw new Exception("STOCK QTY < 0"); // 觸發內部錯誤跳出
                }
                
                $sql_update = "UPDATE h_mat_summary SET qty=?, lm_time=?, limit_use_date=? WHERE mtrl_name=? AND mtrl_type='STOCK'";
                $stmt_update_stock = $conn->prepare($sql_update);
                $stmt_update_stock->bind_param("isss", $new_qty, $current_time, $limit_use_date_1, $mtrl_name);
                $stmt_update_stock->execute();
            } else {
                // 如果 STOCK 記錄不存在，但要發料，表示庫存為 0，應視為失敗
                $ng_messages[] = "材料 $mtrl_barcode / Mtrl $mtrl_barcode 庫存記錄不存在 / STOCK record not found.";
                continue; // 處理下一條條碼
            }
            
            $ok++;

        } catch (Exception $e) {
            // 處理單一條碼的內部錯誤（如 SQL 執行失敗、STOCK < 0）
            if (strpos($e->getMessage(), "STOCK QTY < 0") === false) {
                 $ng_messages[] = "材料 $mtrl_barcode / Mtrl $mtrl_barcode 處理錯誤 / Processing Error: " . $e->getMessage();
            }
            // 由於採用了 autocommit(false)，這裡不需回滾，但在發生致命錯誤時應回滾整個事務。
        }

    } // foreach

    // 最終回傳 JSON
    if (empty($ng_messages)) {
        $conn->commit(); // 所有條碼處理成功，提交事務
        echo json_encode(['success' => true, 'message' => "所有材料發料成功 ({$ok} 筆) / All materials issued successfully ({$ok} records)."]);
    } else {
        $conn->rollback(); // 任何條碼處理失敗，回滾整個事務
        $final_message = "部分或全部發料失敗 (成功 {$ok} 筆, 失敗 " . count($ng_messages) . " 筆) / Partial or total issue failure (OK {$ok}, NG " . count($ng_messages) . "):\n- " . implode("\n- ", $ng_messages);
        echo json_encode(['success' => false, 'message' => $final_message]);
    }

} catch (Exception $e) {
    // 處理致命錯誤（如資料庫連線失敗）
    if (isset($conn) && !$conn->connect_error) {
        $conn->rollback();
    }
    error_log("Fatal Error in mtrl_issue_discount.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => "系統致命錯誤 / Fatal System Error: " . $e->getMessage()]);
} finally {
    // 關閉所有準備好的語句和連接
    if (isset($stmt)) $stmt->close();
    if (isset($stmt_insert)) $stmt_insert->close();
    if (isset($stmt_update_used)) $stmt_update_used->close();
    if (isset($stmt_date)) $stmt_date->close();
    if (isset($stmt_sum_wip)) $stmt_sum_wip->close();
    if (isset($stmt_update_wip)) $stmt_update_wip->close();
    if (isset($stmt_insert_wip)) $stmt_insert_wip->close();
    if (isset($stmt_sum_stock)) $stmt_sum_stock->close();
    if (isset($stmt_update_stock)) $stmt_update_stock->close();
    if (isset($conn) && !$conn->connect_error) {
        $conn->close();
    }
}
?>