<?php
// table_status.php
// 資料表更新狀態總覽 (Table Update Summary)
// 修改記錄 1: 將 file_move_log 拆分為 4 個特定來源進行監控
// 修改記錄 2: 排序改為依照「項目名稱」排序 (ORDER BY Table_Name ASC)

// 連接資料庫
include '../batchapp/db.php';

// ==========================================================
// 1. 定義查詢各表最後更新時間的 SQL
//    (針對 ido_s.sql 結構，選取每張表特定的時間欄位)
// ==========================================================

$sql = "
SELECT 'module_summary_etl' AS Table_Name, MAX(updated_at) AS Last_Update_Time, 'updated_at' AS Column_Used FROM module_summary_etl
UNION ALL
SELECT 'steel_material_usage', MAX(updated_at), 'updated_at' FROM steel_material_usage
UNION ALL
SELECT 'material_bindings', MAX(bind_time), 'bind_time' FROM material_bindings
UNION ALL
SELECT 'defect_logs', MAX(created_at), 'created_at' FROM defect_logs
UNION ALL
SELECT 'el_report_data', MAX(imported_at), 'imported_at' FROM el_report_data
UNION ALL
-- --- file_move_log 拆分區域 Start ---
SELECT 'file_move_log (Kistler_2)', MAX(move_date), 'move_date' FROM file_move_log WHERE source_path LIKE '%KistlerDataFile_2%'
UNION ALL
SELECT 'file_move_log (Kistler_1)', MAX(move_date), 'move_date' FROM file_move_log WHERE source_path LIKE '%KistlerDataFile_1%'
UNION ALL
SELECT 'file_move_log (EL01)', MAX(move_date), 'move_date' FROM file_move_log WHERE source_path LIKE '%EL01_PIC_LOCAL%'
UNION ALL
SELECT 'file_move_log (EL02)', MAX(move_date), 'move_date' FROM file_move_log WHERE source_path LIKE '%EL02_PIC_LOCAL%'
-- --- file_move_log 拆分區域 End ---
UNION ALL
SELECT 'packing_lists', MAX(created_at), 'created_at' FROM packing_lists
UNION ALL
SELECT 'packing_list_details', MAX(detail_created_at), 'detail_created_at' FROM packing_list_details
UNION ALL
SELECT 'shipments', MAX(created_at), 'created_at' FROM shipments
UNION ALL
SELECT 'work_orders', MAX(created_at), 'created_at' FROM work_orders
UNION ALL
SELECT 'projects', MAX(created_at), 'created_at' FROM projects
UNION ALL
SELECT 'steel_ids', MAX(print_time), 'print_time' FROM steel_ids
UNION ALL
SELECT 'alarm_report', MAX(Create_Time), 'Create_Time' FROM alarm_report
UNION ALL
SELECT 'dispenser_report', MAX(Create_Time), 'Create_Time' FROM dispenser_report
UNION ALL
SELECT 'hourly_data_assembliing', MAX(Create_Time), 'Create_Time' FROM hourly_data_assembliing
UNION ALL
SELECT 'hourly_data_clinch', MAX(Create_Time), 'Create_Time' FROM hourly_data_clinch
UNION ALL
SELECT 'inspenction_report', MAX(Create_Time), 'Create_Time' FROM inspenction_report
UNION ALL
SELECT 'move_report', MAX(Create_Time), 'Create_Time' FROM move_report
UNION ALL
SELECT 'status_report', MAX(Create_Time), 'Create_Time' FROM status_report
UNION ALL
SELECT 'c_mat_mtrltype', MAX(lm_time), 'lm_time' FROM c_mat_mtrltype
UNION ALL
SELECT 'c_mat_type', MAX(lm_time), 'lm_time' FROM c_mat_type
UNION ALL
SELECT 'h_dax_mtrl_issue', MAX(lm_time), 'lm_time' FROM h_dax_mtrl_issue
UNION ALL
SELECT 'h_mat_summary', MAX(lm_time), 'lm_time' FROM h_mat_summary
UNION ALL
SELECT 'h_stk_packing', MAX(lm_time), 'lm_time' FROM h_stk_packing
ORDER BY Table_Name ASC
";

$result = $conn->query($sql);

// 輔助函數：計算時間差
function time_elapsed_string($datetime, $full = false) {
    if (empty($datetime)) return '無資料';
    
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;

    $string = array(
        'y' => '年',
        'm' => '個月',
        'w' => '週',
        'd' => '天',
        'h' => '小時',
        'i' => '分鐘',
        's' => '秒',
    );
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v;
        } else {
            unset($string[$k]);
        }
    }

    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' 前' : '剛剛';
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DB Table Update Summary</title>
    <style>
        body { font-family: "Microsoft JhengHei", "Segoe UI", Arial, sans-serif; background-color: #eaeff2; margin: 20px; }
        .container { max-width: 95%; margin: 0 auto; background: #fff; padding: 25px; box-shadow: 0 2px 12px rgba(0,0,0,0.1); border-radius: 8px; }
        
        h1 { color: #333; border-bottom: 3px solid #007bff; padding-bottom: 15px; margin-bottom: 25px; display: flex; align-items: center; }
        h1 span { font-size: 0.6em; color: #777; margin-left: 15px; font-weight: normal; }

        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: #fff; }
        th, td { border: 1px solid #e0e0e0; padding: 12px 15px; text-align: left; vertical-align: middle; }
        
        th { background-color: #f8f9fa; color: #495057; font-weight: bold; border-bottom: 2px solid #dee2e6; cursor: pointer; }
        tr:hover { background-color: #fcfcfc; }

        /* 標籤樣式 */
        .badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.9em;
            font-weight: 500;
        }

        .badge-table {
            background-color: #e3f2fd;
            color: #0d47a1;
            border: 1px solid #bbdefb;
            font-family: Consolas, monospace;
        }
        
        /* 特別為拆分出來的 log 項目設計顏色，方便識別 */
        .badge-log-split {
            background-color: #e0f7fa;
            color: #006064;
            border: 1px solid #b2ebf2;
            font-family: Consolas, monospace;
            font-weight: bold;
        }

        .badge-column {
            background-color: #f5f5f5;
            color: #616161;
            font-size: 0.8em;
            padding: 2px 6px;
            border-radius: 3px;
        }

        /* 狀態顏色指示 */
        .status-recent { color: #155724; font-weight: bold; } /* 24小時內 */
        .status-moderate { color: #856404; } /* 7天內 */
        .status-old { color: #721c24; opacity: 0.7; } /* 超過7天 */
        .status-null { color: #999; font-style: italic; }

        .time-ago {
            font-size: 0.85em;
            margin-left: 10px;
            padding: 2px 8px;
            border-radius: 10px;
            background: #eee;
        }
        
        .timestamp { font-family: Consolas, monospace; font-size: 1.05em; }

    </style>
</head>
<body>

<div class="container">
    <h1>
        資料表更新狀態總覽 (Table Update Summary)
        <span>Data Freshness Monitor</span>
    </h1>
    
    <table>
        <thead>
            <tr>
                <th width="35%">項目名稱 (Table / Source) ▲</th>
                <th width="25%">最後更新時間 (Last Update)</th>
                <th width="20%">距今 (Elapsed)</th>
                <th width="20%">參考欄位 (Column Used)</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result && $result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <?php 
                        $update_time = $row['Last_Update_Time'];
                        $table_name = $row['Table_Name'];
                        $is_null = empty($update_time);
                        
                        // 計算狀態樣式
                        $status_class = 'status-null';
                        $time_ago_str = '';
                        
                        if (!$is_null) {
                            $ts = strtotime($update_time);
                            $now = time();
                            $diff = $now - $ts;
                            $time_ago_str = time_elapsed_string($update_time);

                            if ($diff < 86400) { // 24小時內
                                $status_class = 'status-recent';
                            } elseif ($diff < 604800) { // 7天內
                                $status_class = 'status-moderate';
                            } else {
                                $status_class = 'status-old';
                            }
                        }

                        // 判斷是否為特殊的 Log 監控項，給予不同顏色
                        $badge_style = (strpos($table_name, 'file_move_log') !== false) ? 'badge-log-split' : 'badge-table';
                    ?>
                    <tr>
                        <td>
                            <span class="badge <?php echo $badge_style; ?>"><?php echo htmlspecialchars($table_name); ?></span>
                        </td>
                        <td>
                            <?php if (!$is_null): ?>
                                <span class="timestamp <?php echo $status_class; ?>">
                                    <?php echo htmlspecialchars($update_time); ?>
                                </span>
                            <?php else: ?>
                                <span class="status-null">無資料 (No Data)</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!$is_null): ?>
                                <span class="time-ago"><?php echo $time_ago_str; ?></span>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge-column">
                                <?php echo htmlspecialchars($row['Column_Used']); ?>
                            </span>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" style="text-align:center; padding: 30px; color: #999;">
                        查詢失敗或無資料庫回應
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

</body>
</html>
<?php
if (isset($conn)) $conn->close();
?>