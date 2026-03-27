<?php
/**
 * steel_id_import.php
 * 環境: PHP 8.2 / MariaDB
 * 功能: 批次匯入 Steel ID 到指定工單
 * 限制: 僅顯示 Project Type = Gen4 且 Status = In Progress 的工單
 * 邏輯: 匯入前檢查資料庫是否已存在該 ID，避免重複，並卡控 Gen4 必填材料。
 */

// 導入資料庫連線
include '../batchapp/db.php';

// 初始化變數
$work_orders = [];
$message = '';
$msg_type = ''; // success, error, warning
$import_report = []; // 用來存放詳細匯入結果

// ---------------------------------------------------------
// 1. 處理表單提交 (匯入邏輯)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_data'])) {
    $target_wo_id = (int)$_POST['work_order_id'];
    $raw_text = $_POST['id_list'] ?? '';

    if ($target_wo_id > 0 && !empty($raw_text)) {
        try {
            // ============================================================
            // [NEW] 嚴格檢查：確認 Gen4 專案的必填材料是否已綁定
            // ============================================================
            $required_types = [];
            $sql_req = "SELECT Mtrl_type FROM c_mat_type WHERE req_gen4 = 1";
            $result_req = $conn->query($sql_req);
            if ($result_req) {
                while ($row = $result_req->fetch_assoc()) {
                    $required_types[] = $row['Mtrl_type'];
                }
            }

            if (!empty($required_types)) {
                $bound_types = [];
                $sql_bound = "SELECT DISTINCT material_type FROM material_bindings WHERE work_order_id = ?";
                $stmt_bound = $conn->prepare($sql_bound);
                if ($stmt_bound) {
                    $stmt_bound->bind_param('i', $target_wo_id);
                    $stmt_bound->execute();
                    $result_bound = $stmt_bound->get_result();
                    while ($row = $result_bound->fetch_assoc()) {
                        $bound_types[] = $row['material_type'];
                    }
                    $stmt_bound->close();
                } else {
                    throw new Exception("Check Binding SQL Error: " . $conn->error);
                }

                $missing_types = [];
                foreach ($required_types as $req) {
                    if (!in_array($req, $bound_types)) {
                        $missing_types[] = $req;
                    }
                }

                if (!empty($missing_types)) {
                    $missing_str = implode(', ', $missing_types);
                    // 拋出錯誤，中斷後續的匯入流程
                    throw new Exception("缺少 Gen4 專案必填材料，請先綁定：[ {$missing_str} ] / Missing Required Materials for Gen4: {$missing_str}");
                }
            }
            // ============================================================
            // [END NEW] 檢查結束
            // ============================================================

            // A. 資料清洗：將輸入文字依換行切割，移除空白與空行
            // 兼容 Windows (\r\n), Linux (\n), Mac (\r) 換行符
            $lines = preg_split('/\r\n|\r|\n/', $raw_text);
            $input_ids = [];
            
            foreach ($lines as $line) {
                $clean_id = trim($line);
                if (!empty($clean_id)) {
                    // 這裡可以加入額外的 ID 格式驗證 (如果有的話)
                    $input_ids[] = $clean_id;
                }
            }
            // 移除輸入中的重複值 (使用者不小心貼重複)
            $input_ids = array_unique($input_ids);

            if (empty($input_ids)) {
                throw new Exception("沒有有效的 ID 資料 / No valid IDs found in input.");
            }

            // B. 檢查資料庫是否已存在這些 ID (全域檢查，不分工單)
            // 為了效能，使用 WHERE IN 一次查詢
            $existing_ids = [];
            // 準備 SQL 參數 (動態產生 ?,?,?)
            $placeholders = implode(',', array_fill(0, count($input_ids), '?'));
            $types = str_repeat('s', count($input_ids));
            
            $sql_check = "SELECT steel_id_no FROM steel_ids WHERE steel_id_no IN ($placeholders)";
            $stmt_check = $conn->prepare($sql_check);
            $stmt_check->bind_param($types, ...$input_ids);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();
            
            while ($row = $result_check->fetch_assoc()) {
                $existing_ids[] = $row['steel_id_no'];
            }
            $stmt_check->close();

            // C. 區分 新增清單 與 重複清單
            $to_insert = [];
            $duplicates = [];

            foreach ($input_ids as $id) {
                if (in_array($id, $existing_ids)) {
                    $duplicates[] = $id;
                } else {
                    $to_insert[] = $id;
                }
            }

            // D. 執行寫入 (Transaction)
            $inserted_count = 0;
            if (!empty($to_insert)) {
                $conn->begin_transaction();
                
                $sql_insert = "INSERT INTO steel_ids (work_order_id, steel_id_no) VALUES (?, ?)";
                $stmt_insert = $conn->prepare($sql_insert);
                
                foreach ($to_insert as $new_id) {
                    $stmt_insert->bind_param('is', $target_wo_id, $new_id);
                    $stmt_insert->execute();
                    $inserted_count++;
                }
                
                $stmt_insert->close();
                $conn->commit();
            }

            // E. 產生報告
            $msg_type = 'success'; // 只要沒程式錯誤都算操作成功，細節看報告
            $import_report = [
                'total_input' => count($input_ids),
                'inserted' => $inserted_count,
                'duplicates' => $duplicates
            ];
            
            $message = "Process Completed. Imported: {$inserted_count}, Duplicates: " . count($duplicates);

        } catch (Exception $e) {
            if (isset($conn) && $conn->connect_errno === 0 && !isset($stmt_insert)) {
               // 確保如果有在 transaction 中才 rollback (在這個階段尚未 begin_transaction)
            } else if (isset($conn) && $conn->connect_errno === 0) {
                $conn->rollback();
            }
            $msg_type = 'error';
            $message = "Error: " . $e->getMessage();
        }
    } else {
        $msg_type = 'error';
        $message = "請選擇工單並輸入 ID 資料 / Please select a work order and enter IDs.";
    }
}

// ---------------------------------------------------------
// 2. 查詢工單列表 (供下拉選單)
// 條件: Project Type = 'Gen4' AND Status = 'In Progress'
// ---------------------------------------------------------
try {
    $sql_wo = "SELECT w.id, w.order_no, w.plate_type, p.project_name, p.engineering_no
               FROM work_orders w
               JOIN projects p ON w.project_id = p.id
               WHERE p.project_type = 'Gen4' 
                 AND w.status = 'In Progress'
               ORDER BY w.order_no DESC"; // 新的工單在上面
            
    $result_wo = $conn->query($sql_wo);

    if ($result_wo) {
        $work_orders = $result_wo->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $message = "Database Error: " . $e->getMessage();
    $msg_type = 'error';
}

?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gen4 Steel ID Import | Gen4 Steel ID 匯入</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 min-h-screen p-4 md:p-8">

    <div class="max-w-4xl mx-auto bg-white p-6 md:p-8 rounded-lg shadow-xl">
        <div class="border-b pb-4 mb-6 flex justify-between items-center">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">
                    Gen4 Steel ID Import / Gen4 Steel ID 匯入
                </h1>
                <p class="text-gray-500 text-sm mt-2">
                    Target: Gen4 Projects (In Progress Only) <br>
                    功能：批次匯入條碼編號至指定工單 (自動過濾重複並驗證必填材料)
                </p>
            </div>
            <a href="workorder_list.php" class="text-indigo-600 hover:text-indigo-800 font-bold">
                &larr; Back to List
            </a>
        </div>

        <?php if ($message): ?>
            <div class="mb-6 p-4 rounded-lg border <?= $msg_type === 'error' ? 'bg-red-100 border-red-200 text-red-700' : 'bg-green-50 border-green-200 text-gray-800' ?>">
                <div class="font-bold text-lg mb-2">
                    <?= $msg_type === 'error' ? '❌ Operation Failed / 操作失敗' : '✅ Report / 處理報告' ?>
                </div>
                <div><?= htmlspecialchars($message) ?></div>

                <?php if (!empty($import_report)): ?>
                    <div class="mt-4 bg-white p-4 rounded border border-gray-200 text-sm">
                        <ul class="list-disc list-inside space-y-1">
                            <li>Total Input lines (Unique) / 輸入總數: <strong><?= $import_report['total_input'] ?></strong></li>
                            <li class="text-green-600">Successfully Imported / 成功匯入: <strong><?= $import_report['inserted'] ?></strong></li>
                            <li class="<?= count($import_report['duplicates']) > 0 ? 'text-red-600 font-bold' : 'text-gray-500' ?>">
                                Skipped (Duplicates) / 重複略過: <strong><?= count($import_report['duplicates']) ?></strong>
                            </li>
                        </ul>

                        <?php if (count($import_report['duplicates']) > 0): ?>
                            <div class="mt-3">
                                <p class="font-bold text-gray-700 mb-1">Duplicate List (Already exist in DB) / 重複清單:</p>
                                <div class="bg-gray-100 p-2 rounded max-h-32 overflow-y-auto text-xs font-mono text-red-600">
                                    <?= implode('<br>', $import_report['duplicates']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-6" onsubmit="return confirm('Confirm import? \n確定要匯入這些資料嗎？');">
            <input type="hidden" name="import_data" value="1">
            
            <div>
                <label for="work_order_id" class="block text-sm font-medium text-gray-700 mb-1">
                    Target Work Order / 目標工單 (Gen4 Only) <span class="text-red-500">*</span>
                </label>
                <div class="relative">
                    <select id="work_order_id" name="work_order_id" required
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3 border text-gray-700 bg-white">
                        <option value="">-- Select Work Order / 請選擇工單 --</option>
                        <?php if (empty($work_orders)): ?>
                            <option value="" disabled>No eligible work orders found (In Progress & Gen4)</option>
                        <?php else: ?>
                            <?php foreach ($work_orders as $order): ?>
                                <?php 
                                    // 組合顯示名稱: [工程編號] 工單號 (版型:XX) - 專案名稱
                                    $eng_no = $order['engineering_no'] ? "[{$order['engineering_no']}] " : "";
                                    $proj_name = $order['project_name'] ? " - {$order['project_name']}" : "";
                                    $display_text = htmlspecialchars("{$eng_no}{$order['order_no']} (Type: {$order['plate_type']}){$proj_name}");
                                ?>
                                <option value="<?= $order['id'] ?>" <?= (isset($_POST['work_order_id']) && $_POST['work_order_id'] == $order['id']) ? 'selected' : '' ?>>
                                    <?= $display_text ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <p class="text-xs text-gray-500 mt-1">Only shows 'In Progress' orders from 'Gen4' projects.</p>
            </div>

            <div>
                <label for="id_list" class="block text-sm font-medium text-gray-700 mb-1">
                    Paste Steel IDs / 貼上 ID 清單 <span class="text-red-500">*</span>
                </label>
                <textarea id="id_list" name="id_list" rows="10" required
                          class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3 border font-mono text-sm"
                          placeholder="Z1P260210US0001&#10;Z1P260210US0002&#10;Z1P260210US0003&#10;... (One per line / 一行一筆)"></textarea>
                <div class="flex justify-between mt-1">
                    <p class="text-xs text-gray-500">System will automatically filter empty lines and duplicates.</p>
                    <button type="button" onclick="document.getElementById('id_list').value=''" class="text-xs text-red-500 hover:underline">Clear / 清空</button>
                </div>
            </div>

            <div class="pt-4 border-t border-gray-200">
                <button type="submit" 
                        class="w-full flex justify-center items-center rounded-md border border-transparent shadow-sm px-4 py-3 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors duration-200">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                    Start Import / 開始匯入
                </button>
            </div>
        </form>

        <div class="mt-8 bg-blue-50 p-4 rounded-md text-sm text-blue-800">
            <h4 class="font-bold mb-2">Instructions / 說明：</h4>
            <ul class="list-disc list-inside space-y-1">
                <li>此功能用於批次將現有的 ID 匯入至系統。</li>
                <li><strong>匯入前置檢查：</strong>系統會檢查該工單是否已綁定所有 Gen4 專案規定的「必填材料」。若未綁定，將會阻擋匯入。</li>
                <li>系統會檢查 <strong>整個資料庫</strong>，如果該 ID 已經存在（無論在哪個工單），都會被視為重複並略過。</li>
                <li>請直接從 Excel 或文字檔複製欄位並貼上即可。</li>
            </ul>
        </div>
    </div>

</body>
</html>