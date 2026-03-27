<?php
// alarm_realtime.php
// 實時警報監控表 (支援 Alarm 與 Warning 分流顯示)

// 連接資料庫
include '../batchapp/db.php';

// ==========================================================
// 1. 載入 Alarm Mapping 並進行分類 (Alarm / Warning)
// ==========================================================
// 結構: $mappings['Alarm'][Group][Bit] = "Description"
//       $mappings['Warning'][Group][Bit] = "Description"
$mappings = [
    'Alarm' => [],
    'Warning' => []
];

$sql_map = "SELECT * FROM alarm_mapping";
$result_map = $conn->query($sql_map);

if ($result_map) {
    while ($row = $result_map->fetch_assoc()) {
        $g = $row['alarm_group'];
        $b = $row['alarm_bit'];
        
        // 取得描述 (優先使用中文)
        $desc_zh = $row['description_zh'] ?? '';
        $desc_en = $row['description_en'] ?? '';
        $display_desc = !empty($desc_zh) ? $desc_zh : $desc_en;

        // 若描述為空，則跳過
        if (empty($display_desc)) continue;

        // --- 關鍵邏輯：透過描述文字判斷是 Alarm 還是 Warning ---
        // 因為 mapping 表沒有 type 欄位，我們偵測字串內容
        // 判斷邏輯: 如果描述包含 "Warning" (不分大小寫)，則歸類為 Warning，否則預設為 Alarm
        $type_key = 'Alarm';
        if (stripos($display_desc, 'Warning') !== false || stripos($desc_en, 'Warning') !== false) {
            $type_key = 'Warning';
        }

        $mappings[$type_key][$g][$b] = $display_desc;
    }
}

// ==========================================================
// 2. 撈取實時資料 (Report_Type02 = 'real')
// ==========================================================
// 我們會同時撈取 Alarm 和 Warning 類型的資料
$sql_real = "SELECT * FROM alarm_report 
             WHERE Report_Type02 = 'real' 
             ORDER BY Create_Time DESC"; 

$result_real = $conn->query($sql_real);
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Real-time Alarm/Warning Status</title>
    <style>
        body { font-family: "Microsoft JhengHei", "Segoe UI", Arial, sans-serif; background-color: #eaeff2; margin: 20px; }
        .container { max-width: 95%; margin: 0 auto; background: #fff; padding: 25px; box-shadow: 0 2px 12px rgba(0,0,0,0.1); border-radius: 8px; }
        
        h1 { color: #333; border-bottom: 3px solid #007bff; padding-bottom: 15px; margin-bottom: 25px; display: flex; align-items: center; }
        h1 span { font-size: 0.6em; color: #777; margin-left: 15px; font-weight: normal; }

        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: #fff; }
        th, td { border: 1px solid #e0e0e0; padding: 12px 15px; text-align: left; vertical-align: top; }
        
        th { background-color: #f8f9fa; color: #495057; font-weight: bold; border-bottom: 2px solid #dee2e6; }
        tr:hover { background-color: #fcfcfc; }

        /* 標籤樣式 */
        .badge {
            display: inline-block;
            padding: 5px 10px;
            margin: 2px;
            border-radius: 4px;
            font-size: 0.9em;
            font-weight: 500;
            line-height: 1.4;
        }

        /* Alarm 樣式 (紅色) */
        .type-Alarm .badge-content {
            background-color: #fde8e8;
            color: #c53030;
            border: 1px solid #fabbbb;
        }
        
        /* Warning 樣式 (黃色/橘色) */
        .type-Warning .badge-content {
            background-color: #fff8e1;
            color: #d97706;
            border: 1px solid #fcd34d;
        }

        .type-indicator {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.85em;
            font-weight: bold;
            color: white;
        }
        .bg-alarm { background-color: #dc3545; }
        .bg-warning { background-color: #ffc107; color: #212529; }
        
        .no-data { color: #28a745; font-style: italic; opacity: 0.8; }
        .timestamp { color: #555; font-family: Consolas, monospace; }
    </style>
</head>
<body>

<div class="container">
    <h1>
        實時狀態監控 (Real-time Status)
        <span>Report_Type02 = 'real'</span>
    </h1>
    
    <table>
        <thead>
            <tr>
                <th width="180">時間 (Time)</th>
                <th width="150">設備 (EQP ID)</th>
                <th width="100">類別 (Type)</th>
                <th>詳細訊息 (Message)</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result_real && $result_real->num_rows > 0): ?>
                <?php while ($row = $result_real->fetch_assoc()): ?>
                    <?php 
                        // 取得此筆資料的類型 (Alarm 或 Warning)
                        $report_type = $row['Report_Type01']; // 例如 'Alarm' 或 'Warning'
                        
                        // 定義顯示樣式 Class
                        $row_class = ($report_type == 'Warning') ? 'type-Warning' : 'type-Alarm';
                        $badge_class = ($report_type == 'Warning') ? 'bg-warning' : 'bg-alarm';
                    ?>
                    <tr class="<?php echo $row_class; ?>">
                        <td class="timestamp"><?php echo htmlspecialchars($row['Create_Time']); ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($row['EQP_ID']); ?></strong><br>
                            <span style="font-size:0.85em; color:#888;"><?php echo htmlspecialchars($row['EQP_Type']); ?></span>
                        </td>
                        <td>
                            <span class="type-indicator <?php echo $badge_class; ?>">
                                <?php echo htmlspecialchars($report_type); ?>
                            </span>
                        </td>
                        <td>
                            <?php
                            $has_message = false;
                            
                            // 遍歷 Data_01 到 Data_16
                            for ($i = 1; $i <= 16; $i++) {
                                $col_name = sprintf("Data_%02d", $i);
                                $val_str = $row[$col_name] ?? '0';
                                
                                // 若數值為 0 或空，則跳過
                                if (empty($val_str) || intval($val_str) == 0) continue;

                                // --- 數值轉換邏輯 (Decimal -> Binary) ---
                                // 1. 取得十進位數值 (例如 '0071' -> 71)
                                $val_dec = intval($val_str); 
                                
                                // 2. 轉二進位 (71 -> '1000111')
                                $bin_str = decbin($val_dec);
                                
                                // 3. 反轉字串以便從 Index 0 對應 Bit 1 ('1000111' -> '1110001')
                                $bin_reversed = strrev($bin_str);
                                $len = strlen($bin_reversed);

                                for ($bit_idx = 0; $bit_idx < $len; $bit_idx++) {
                                    if ($bin_reversed[$bit_idx] === '1') {
                                        $has_message = true;
                                        $bit_position = $bit_idx + 1; // Bit ID (1~16)
                                        
                                        // --- 關鍵查找 ---
                                        // 根據 report_type ('Alarm'/'Warning') 去找對應的 mapping
                                        // 若找不到，顯示預設文字
                                        $desc = $mappings[$report_type][$i][$bit_position] ?? "未定義描述 (G{$i}-B{$bit_position})";
                                        
                                        echo "<div class='badge badge-content'>";
                                        echo "<strong>G{$i}-B{$bit_position}:</strong> " . htmlspecialchars($desc);
                                        echo "</div>";
                                    }
                                }
                            }

                            if (!$has_message) {
                                echo "<span class='no-data'>數值正常，無對應位元作動。</span>";
                            }
                            ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" style="text-align:center; padding: 30px; color: #999;">
                        目前沒有即時資料 (No Data Found for Report_Type02='real')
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