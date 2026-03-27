<?php
// ==========================================
// Batch App: Auto Hold from Inspection Report & EL Report
// 排程執行：自動掃描 NG 品並寫入 Defect Logs
// ==========================================

// 引入資料庫連線
require_once 'db.php'; 

echo "[".date('Y-m-d H:i:s')."] Starting Auto Hold Batch Job...\n";

try {
    $inserted_count = 0;
    $skipped_count = 0;

    // ------------------------------------------
    // 準備 Prepared Statements (檢查與新增，共用)
    // ------------------------------------------
    $check_sql = "SELECT id FROM defect_logs 
                  WHERE steel_id = ? 
                  AND created_at >= ?";
    $check_stmt = $conn->prepare($check_sql);
    
    $insert_sql = "INSERT INTO defect_logs 
                   (steel_id, station_type, defect_code, note) 
                   VALUES (?, ?, 'AUTOHOLD', 'System Auto-Hold by batch job')";
    $insert_stmt = $conn->prepare($insert_sql);

    if (!$check_stmt || !$insert_stmt) {
        throw new Exception("Error preparing statements: " . $conn->error);
    }


    // ==========================================
    // Part 1: 處理 inspenction_report (原有邏輯)
    // ==========================================
    echo " -> Processing inspenction_report...\n";
    $sql_select_1 = "SELECT Steel_ID, EQP_ID, MAX(Create_Time) AS latest_report_time 
                   FROM inspenction_report 
                   WHERE EQP_ID IN ('Z1PMASM001', 'Z1PMCLH001') 
                   AND Status02 = 'Steel' 
                   AND Inspenction_Reasult = 'NG'
                   GROUP BY Steel_ID, EQP_ID";

    $result_1 = $conn->query($sql_select_1);

    if (!$result_1) {
        throw new Exception("Error executing query 1: " . $conn->error);
    }

    while ($row = $result_1->fetch_assoc()) {
        $steel_id = trim($row['Steel_ID']);
        $eqp_id = trim($row['EQP_ID']);
        $report_time = $row['latest_report_time']; 

        if (empty($steel_id)) continue;

        $check_stmt->bind_param("ss", $steel_id, $report_time);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows > 0) {
            $skipped_count++;
        } else {
            $station_type = ($eqp_id === 'Z1PMCLH001') ? 'CLH' : 'ASM';
            $insert_stmt->bind_param("ss", $steel_id, $station_type);
            
            if ($insert_stmt->execute()) {
                $inserted_count++;
                echo "   -> [SUCCESS] Steel ID: {$steel_id} AUTO-HOLD at Station: {$station_type}. (NG time: {$report_time})\n";
            } else {
                echo "   -> [ERROR] Failed to insert Steel ID: {$steel_id}. Error: " . $insert_stmt->error . "\n";
            }
        }
        $check_stmt->free_result(); 
    }


    // ==========================================
    // Part 2: 處理 el_report_data (修正 GEN4_EL02 邏輯)
    // ==========================================
    echo " -> Processing el_report_data...\n";
    // 修正：將 EL_Type 條件改為 'GEN4_EL02'
    $sql_select_2 = "SELECT metal_sheet_id AS Steel_ID, MAX(create_time) AS latest_report_time 
                     FROM el_report_data 
                     WHERE el_result = 'NG' 
                     AND EL_Type = 'GEN4_EL02'
                     GROUP BY metal_sheet_id";

    $result_2 = $conn->query($sql_select_2);

    if (!$result_2) {
        throw new Exception("Error executing query 2: " . $conn->error);
    }

    while ($row = $result_2->fetch_assoc()) {
        $steel_id = trim($row['Steel_ID']);
        $report_time = $row['latest_report_time']; 

        if (empty($steel_id)) continue;

        $check_stmt->bind_param("ss", $steel_id, $report_time);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows > 0) {
            $skipped_count++;
        } else {
            // 修正：將站點類型同步改為 GEN4_EL02
            $station_type = 'GEN4_EL02'; 
            $insert_stmt->bind_param("ss", $steel_id, $station_type);
            
            if ($insert_stmt->execute()) {
                $inserted_count++;
                echo "   -> [SUCCESS] Steel ID: {$steel_id} AUTO-HOLD at Station: {$station_type}. (NG time: {$report_time})\n";
            } else {
                echo "   -> [ERROR] Failed to insert Steel ID: {$steel_id}. Error: " . $insert_stmt->error . "\n";
            }
        }
        $check_stmt->free_result(); 
    }

    // 關閉 statements
    $check_stmt->close();
    $insert_stmt->close();

    echo "[".date('Y-m-d H:i:s')."] Batch Job Completed.\n";
    echo "Summary: Inserted = {$inserted_count}, Skipped (Already processed) = {$skipped_count}\n";

} catch (Exception $e) {
    echo "[".date('Y-m-d H:i:s')."] System Error: " . $e->getMessage() . "\n";
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>