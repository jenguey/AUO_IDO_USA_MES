<?php
// insert_issue.php
// 環境: PHP 8.2, MariaDB 5.5

include '../../batchapp/db.php';

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8");

// 接收 POST 數據 (PHP 8 建議使用 null coalesce operator ??)
$mtrl_name = $_POST['mtrl_name'] ?? '';
$total_qty = floatval($_POST['total_qty'] ?? 0);
$product_date = $_POST['product_date'] ?? date('Y-m-d');
$raw_barcodes = $_POST["Mtrl_barcode"] ?? '';

// 驗證基本資料
if (empty($mtrl_name) || empty($raw_barcodes)) {
    die("Error: Material Name and Barcodes are required. / 錯誤：必須填寫材料名稱與條碼。");
}

// 處理條碼：分割、去空、去重
$mtrl_barcodes = array_unique(array_filter(array_map('trim', explode("\n", $raw_barcodes))));

if (empty($mtrl_barcodes)) {
    die("Error: No valid barcodes found. / 錯誤：無有效條碼。");
}

// --- 步驟 1: 獲取材料設定 (Max_use_day) ---
// 原程式碼缺少這部分，導致 $use_date 計算可能錯誤
$max_use_day = 0;
$stmt_info = $conn->prepare("SELECT Max_use_day FROM c_mat_mtrltype WHERE Mtrl_name = ? LIMIT 1");
$stmt_info->bind_param("s", $mtrl_name);
$stmt_info->execute();
$res_info = $stmt_info->get_result();
if ($row_info = $res_info->fetch_assoc()) {
    $max_use_day = intval($row_info['Max_use_day']);
}
$stmt_info->close();

// 計算日期
$mfg_date = $product_date;
$use_date = date('Y-m-d', strtotime($product_date . ' + ' . $max_use_day . ' days'));
$issue_type = 'Insert';
$remain_qty = $total_qty;
$lm_user = 'CurrentUser'; // 請依實際登入系統替換
$lm_time = date('Y-m-d H:i:s');
$is_used = 'N';

// --- 開始資料庫交易 (Transaction) ---
// 這樣可以確保條碼插入和庫存更新的一致性
$conn->autocommit(FALSE);

try {
    // 準備 Prepared Statements
    // 1. 檢查條碼是否存在
    $stmt_check = $conn->prepare("SELECT Mtrl_barcode FROM h_dax_mtrl_issue WHERE Mtrl_barcode = ? AND is_used IN ('N', 'I')");
    
    // 2. 插入新條碼
    $stmt_insert = $conn->prepare("INSERT INTO h_dax_mtrl_issue (Mtrl_name, Mtrl_barcode, Total_qty, Product_date, mfg_date, use_date, issue_type, Remain_qty, lm_user, lm_time, is_used) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    $success_count = 0;
    $error_barcodes = [];

    foreach ($mtrl_barcodes as $barcode) {
        if (empty($barcode)) continue;

        // 檢查重複
        $stmt_check->bind_param("s", $barcode);
        $stmt_check->execute();
        $stmt_check->store_result();
        
        if ($stmt_check->num_rows > 0) {
            $error_barcodes[] = "$barcode (Duplicate/已存在)";
            continue;
        }

        // 插入
        $stmt_insert->bind_param("sssssssssss", $mtrl_name, $barcode, $total_qty, $product_date, $mfg_date, $use_date, $issue_type, $remain_qty, $lm_user, $lm_time, $is_used);
        
        if ($stmt_insert->execute()) {
            $success_count++;
        } else {
            $error_barcodes[] = "$barcode (DB Error)";
        }
    }

    $stmt_check->close();
    $stmt_insert->close();

    // --- 步驟 2: 批量更新 h_mat_summary ---
    // 優化：不需要在迴圈內更新，統計完總數後一次更新即可
    if ($success_count > 0) {
        $total_qty_to_add = $success_count * $total_qty;
        
        // 檢查是否存在庫存記錄
        $stmt_sum_chk = $conn->prepare("SELECT qty FROM h_mat_summary WHERE mtrl_name = ? AND mtrl_type = 'STOCK'");
        $stmt_sum_chk->bind_param("s", $mtrl_name);
        $stmt_sum_chk->execute();
        $res_sum = $stmt_sum_chk->get_result();

        if ($res_sum->num_rows > 0) {
            // Update
            $row_sum = $res_sum->fetch_assoc();
            $new_qty = $row_sum['qty'] + $total_qty_to_add;
            
            $stmt_update = $conn->prepare("UPDATE h_mat_summary SET qty = ?, lm_time = ? WHERE mtrl_name = ? AND mtrl_type = 'STOCK'");
            $stmt_update->bind_param("dss", $new_qty, $lm_time, $mtrl_name);
            $stmt_update->execute();
            $stmt_update->close();
        } else {
            // Insert
            $stmt_create = $conn->prepare("INSERT INTO h_mat_summary (mtrl_name, qty, limit_use_date, lm_time, mtrl_type) VALUES (?, ?, ?, ?, 'STOCK')");
            $stmt_create->bind_param("sdss", $mtrl_name, $total_qty_to_add, $use_date, $lm_time);
            $stmt_create->execute();
            $stmt_create->close();
        }
        $stmt_sum_chk->close();
    }

    // 提交交易
    $conn->commit();
    
    // 輸出結果
    $msg = "Success: Added $success_count records. / 成功新增 $success_count 筆資料。";
    if (!empty($error_barcodes)) {
        $msg .= "\\nFailed Barcodes / 失敗條碼: " . implode(", ", $error_barcodes);
    }
    
    echo "<script>
            alert('$msg');
            window.location.href = 'index.html'; // 或改為您的目標 URL
          </script>";

} catch (Exception $e) {
    // 發生錯誤，回滾交易
    $conn->rollback();
    echo "System Error: " . $e->getMessage();
}

$conn->close();
?>