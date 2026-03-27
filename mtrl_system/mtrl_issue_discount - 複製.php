<?php
date_default_timezone_set("Asia/Taipei");
header('Content-Type: application/json');

// --- PHP 8.2 優化: 設置 MySQLi 錯誤報告 ---
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

include '../batchapp/db.php'; 

try {
    if ($conn->connect_error) {
        throw new Exception("資料庫連接失敗 / DB Connection Failed: " . $conn->connect_error);
    }

    $conn->query("SET NAMES utf8mb4"); 
    $conn->autocommit(false); // 開始事務處理

    // 獲取表單數據
    $mtrl_barcodes_input = $_POST["Mtrl_barcode"] ?? '';
    $mtrl_barcodes = array_unique(array_filter(explode("\n", str_replace("\r", "", $mtrl_barcodes_input))));

    // --- 新增：接收出庫註解與關聯工單 ---
    $outbound_reason = trim($_POST["outbound_reason"] ?? '');
    $target_work_order = trim($_POST["target_work_order"] ?? '');

    if (empty($mtrl_barcodes)) {
        echo json_encode(['success' => false, 'message' => "請輸入材料條碼 / Please enter material barcodes."]);
        exit;
    }

    // --- 新增：後端資料驗證 (防呆) ---
    if (empty($outbound_reason)) {
        echo json_encode(['success' => false, 'message' => "請選擇出庫註解 (用途) / Please select issue reason."]);
        exit;
    }
    if (in_array($outbound_reason, ['1.領出生產', '2.領出測機']) && empty($target_work_order)) {
        echo json_encode(['success' => false, 'message' => "選擇「生產」或「測機」時，必須填寫關聯工單號碼！"]);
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
                $total_qty = (int)$row['total_qty']; 
                $product_date = $row['Product_date'];
                $prev_remain_qty = (int)$row['Remain_qty']; 
                $new_remain_qty = $prev_remain_qty - $total_qty;

                $mtrl_name = $row['mtrl_name'];
                $use_date = $row['use_date'];
            } else {
                $ng_messages[] = "材料 $mtrl_barcode 找不到發料依據 / Issue basis not found.";
                continue; 
            }

            // 剩餘數量不足
            if ($new_remain_qty < 0) {
                $ng_messages[] = "材料 $mtrl_barcode 發料失敗: 剩餘數量不足 ({$prev_remain_qty} - {$total_qty} < 0)";
                continue; 
            }

            // --- 2. 插入新記錄 (發料 Inuse) ---
            // 修改：加入 outbound_reason 與 target_work_order 欄位
            $sql = "INSERT INTO h_dax_mtrl_issue 
                    (mtrl_name, use_date, Mtrl_barcode, Total_qty, mfg_date, Product_date, Remain_qty, issue_type, lm_user, lm_time, is_used, outbound_reason, target_work_order) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'Inuse', 'system', ?, 'I', ?, ?)";
            $stmt_insert = $conn->prepare($sql);
            // 綁定參數由 "sssissis" 改為 "sssississs" (增加兩個 string)
            $stmt_insert->bind_param("sssississs", 
                $mtrl_name, $use_date, $mtrl_barcode, $total_qty, 
                $current_date, $product_date, $new_remain_qty, $current_time, 
                $outbound_reason, $target_work_order);
            
            if (!$stmt_insert->execute()) {
                 throw new Exception("材料 $mtrl_barcode 插入發料記錄失敗 / Failed to insert issue record.");
            }

            // --- 3. 更新 is_used 狀態 ---
            if ($new_remain_qty == 0) {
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
            
            $limit_use_date_1 = $current_date; 
            if ($row1 = $result_min_date->fetch_assoc()) {
                 if ($row1['min_date'] !== null) {
                    $limit_use_date_1 = $row1['min_date'];
                 }
            }

            // --- 5. 更新 h_mat_summary WIP (增加發料數量) ---
            $sql_summary = "SELECT qty FROM h_mat_summary WHERE mtrl_name=? AND mtrl_type='WIP' FOR UPDATE"; 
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
            $sql_summary_stock = "SELECT qty FROM h_mat_summary WHERE mtrl_name=? AND mtrl_type='STOCK' FOR UPDATE"; 
            $stmt_sum_stock = $conn->prepare($sql_summary_stock);
            $stmt_sum_stock->bind_param("s", $mtrl_name);
            $stmt_sum_stock->execute();
            $result_sum_stock = $stmt_sum_stock->get_result();

            if ($row_sum_stock = $result_sum_stock->fetch_assoc()) {
                $new_qty = (int)$row_sum_stock['qty'] - $total_qty;
                
                if ($new_qty < 0) {
                     $ng_messages[] = "材料 $mtrl_barcode 庫存不足 (STOCK -{$total_qty} < 0)";
                     throw new Exception("STOCK QTY < 0"); 
                }
                
                $sql_update = "UPDATE h_mat_summary SET qty=?, lm_time=?, limit_use_date=? WHERE mtrl_name=? AND mtrl_type='STOCK'";
                $stmt_update_stock = $conn->prepare($sql_update);
                $stmt_update_stock->bind_param("isss", $new_qty, $current_time, $limit_use_date_1, $mtrl_name);
                $stmt_update_stock->execute();
            } else {
                $ng_messages[] = "材料 $mtrl_barcode 庫存記錄不存在 / STOCK record not found.";
                continue; 
            }
            
            $ok++;

        } catch (Exception $e) {
            if (strpos($e->getMessage(), "STOCK QTY < 0") === false) {
                 $ng_messages[] = "材料 $mtrl_barcode 處理錯誤: " . $e->getMessage();
            }
        }
    } 

    // 最終回傳 JSON
    if (empty($ng_messages)) {
        $conn->commit(); 
        echo json_encode(['success' => true, 'message' => "所有材料發料成功 ({$ok} 筆) / All materials issued successfully ({$ok} records)."]);
    } else {
        $conn->rollback(); 
        $final_message = "部分或全部發料失敗 (成功 {$ok} 筆, 失敗 " . count($ng_messages) . " 筆):\n- " . implode("\n- ", $ng_messages);
        echo json_encode(['success' => false, 'message' => $final_message]);
    }

} catch (Exception $e) {
    if (isset($conn) && !$conn->connect_error) {
        $conn->rollback();
    }
    error_log("Fatal Error in mtrl_issue_discount.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => "系統致命錯誤 / Fatal System Error: " . $e->getMessage()]);
} finally {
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