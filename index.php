<?php
// index.php
// 修改說明：
// 1. 列表項目保持 flex 佈局
// 2. 在箭頭的 <span> 加上 "ml-auto" 樣式，強制將箭頭推至最右側
// 3. 2026-03-17: 新增來料異常輸入 (1.6) 與來料異常報表 (3.13)
// 4. 新增 PV Module 專屬看板 (1.8)

// 1. 啟動 Session
session_start();

// 啟用錯誤報告
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ---------------------------------------------------------
// 2. 密碼與登入邏輯
// ---------------------------------------------------------
$pwd_file = __DIR__ . '/.admin_pw_hash';

// 建立預設密碼 '1234'
if (!file_exists($pwd_file)) {
    file_put_contents($pwd_file, password_hash('1234', PASSWORD_DEFAULT));
}

$error_msg = '';
$success_msg = '';
$show_login_modal = false; // 用來判斷是否要在載入後自動開啟登入框(例如密碼打錯時)

// 處理：登入
if (isset($_POST['action']) && $_POST['action'] === 'login') {
    $input_pwd = $_POST['password'] ?? '';
    $stored_hash = file_get_contents($pwd_file);
    
    if (password_verify($input_pwd, $stored_hash)) {
        $_SESSION['logged_in'] = true;
        header("Location: " . $_SERVER['PHP_SELF'] . "?lang=" . ($_GET['lang'] ?? 'zh'));
        exit;
    } else {
        $error_msg = '密碼錯誤 (Invalid Password)';
        $show_login_modal = true; // 登入失敗時，保留 Modal 開啟狀態
    }
}

// 處理：登出
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: " . $_SERVER['PHP_SELF'] . "?lang=" . ($_GET['lang'] ?? 'zh'));
    exit;
}

// 處理：修改密碼
if (isset($_POST['action']) && $_POST['action'] === 'change_password') {
    if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
        die('Access Denied');
    }
    
    $old_pwd = $_POST['old_password'];
    $new_pwd = $_POST['new_password'];
    $confirm_pwd = $_POST['confirm_password'];
    $stored_hash = file_get_contents($pwd_file);

    if (!password_verify($old_pwd, $stored_hash)) {
        $error_msg = '舊密碼錯誤 (Wrong old password)';
    } elseif ($new_pwd !== $confirm_pwd) {
        $error_msg = '新密碼確認不符 (New passwords do not match)';
    } elseif (strlen($new_pwd) < 4) {
        $error_msg = '密碼長度過短 (Password too short)';
    } else {
        file_put_contents($pwd_file, password_hash($new_pwd, PASSWORD_DEFAULT));
        $success_msg = '密碼修改成功 (Password changed successfully)';
    }
}

// 檢查登入狀態
$is_logged_in = $_SESSION['logged_in'] ?? false;

// ---------------------------------------------------------
// 3. 讀取語系設定
// ---------------------------------------------------------
$lang = $_GET['lang'] ?? 'zh';

$translations = [
    'zh' => [
        'page_title' => 'QNAP QTS 系統管理首頁',
        'app_name' => '系統管理儀表板',
        'subtitle' => '物料與工單追蹤系統',
        'login_trigger_btn' => '登入', 
        'login_title' => '登入',
        'login_desc' => '請登入以存取完整功能',
        'password_placeholder' => '請輸入密碼',
        'login_btn' => '登入',
        'logout_btn' => '登出',
        'change_pw_btn' => '修改密碼',
        'modal_title_change_pw' => '修改管理者密碼',
        'old_pw' => '舊密碼',
        'new_pw' => '新密碼',
        'confirm_pw' => '確認新密碼',
        'cancel' => '取消',
        'save' => '儲存變更',
        'material_management' => '物料管理',
        'work_order_management' => '工單管理',
        'report_management' => '報表管理',
        'material_types' => '材料品項建立',
        'material_items' => '材料類型建立',
        'material_add' => '物料入庫作業',
        'material_query' => '物料庫存查詢',
        'material_issue' => '物料出庫作業',
        'material_anomaly_input' => '來料異常數據輸入',
        'inventory_ledger' => '存貨明細帳',
        'pv_module_dashboard' => 'PV Module 專屬查詢看板', // 新增 1.8
        'project_list' => '專案管理清單',
        'workorder_list' => '工單管理清單',
        'workorder_binding' => '工單綁定作業',
        'steel_id_print' => '浪板條碼列印',
        'tracking_query' => '生產追蹤查詢',
        'batch_packing' => '批次打包出貨',
        'batch_shipment' => '裝車出貨作業',
        'move_report' => '移動報告',
        'defect_report' => '缺陷追蹤',
        'alarm_report' => '報警報告',
        'alarm_realtime' => '實時狀態監控',
        'steel_id_reprint' => '浪板條碼補印',
        'machine_status_report' => '機台狀態報表',
        'table_status' => '資料表更新狀態',
        'inspection_chart' => '檢測結果報表',
        'summary_dashboard' => '生產摘要',
        'coa_export' => 'COA 資料匯出',
        'machine_log_list' => '機況手動紀錄表',
        'daily_handover' => '每日交接本',
        'production_dashboard' => '生產進度看板',
        'cancel_packing' => '取消打包',
        'reprint_packing_label' => '裝箱單標籤列印',
        'alarm_realtime_report' => '報警報告',
        'steel_id_import' => 'Gen4 Steel ID 匯入',
        'el_shortage_monitor' => 'EL2 缺片異常監控',
        'el_manual_input' => 'EL2 缺漏資料補登',
        'import_el_manual' => '手動匯入 EL 報表資料',
        'material_anomaly_report' => '來料異常統計報表', 
    ],
    'en' => [
        'page_title' => 'QNAP QTS System Admin',
        'app_name' => 'System Management Dashboard',
        'subtitle' => 'Material and Work Order Tracking System',
        'login_trigger_btn' => 'Login',
        'login_title' => 'Login',
        'login_desc' => 'Login to access full features',
        'password_placeholder' => 'Enter Password',
        'login_btn' => 'Login',
        'logout_btn' => 'Logout',
        'change_pw_btn' => 'Change Password',
        'modal_title_change_pw' => 'Change Admin Password',
        'old_pw' => 'Old Password',
        'new_pw' => 'New Password',
        'confirm_pw' => 'Confirm New Password',
        'cancel' => 'Cancel',
        'save' => 'Save Changes',
        'material_management' => 'Material Management',
        'work_order_management' => 'Work Order Management',
        'report_management' => 'Report Management',
        'material_types' => 'Material Item Creation',
        'material_items' => 'Material Type Creation',
        'material_add' => 'Material Receiving',
        'material_query' => 'Material Inventory Query',
        'material_issue' => 'Material Issuance',
        'material_anomaly_input' => 'Material Anomaly Input', 
        'inventory_ledger' => 'Inventory Ledger',
        'pv_module_dashboard' => 'PV Module Dashboard', // 新增 1.8
        'project_list' => 'Project Management List',
        'workorder_list' => 'Work Order List',
        'workorder_binding' => 'Work Order Binding',
        'steel_id_print' => 'Steel ID Barcode Printing',
        'tracking_query' => 'Production Tracking Query',
        'batch_packing' => 'Batch Packing',
        'batch_shipment' => 'Shipment Loading',
        'move_report' => 'MOVE Report',
        'defect_report' => 'Defect Tracking',
        'alarm_report' => 'Alarm Report',
        'alarm_realtime' => 'Real-time Status',
        'steel_id_reprint' => 'Reprint Interface',
        'machine_status_report' => 'Machine Status Report',
        'monitor_dashboard' => 'Machine Status Report',
        'table_status' => 'Table Update Summary',
        'inspection_chart' => 'Inspection Ratio',
        'summary_dashboard' => 'Production Summary',
        'coa_export' => 'Export SN Report',
        'machine_log_list' => 'Machine Status Log (Manual Entry)',
        'daily_handover' => 'Daily Handover Log',
        'production_dashboard' => 'Production Dashboard',
        'cancel_packing' => 'Cancel Packing',
        'reprint_packing_label' => 'PL Label Print',
        'alarm_realtime_report' => 'Report',
        'steel_id_import' => 'Gen4 Steel ID Import',
        'el_shortage_monitor' => 'EL02 Shortage Monitor',
        'el_manual_input' => 'EL2 Manual Input ',
        'import_el_manual' => 'import EL manual',
        'material_anomaly_report' => 'Material Anomaly Report', 
    ],
];

$t = $translations[$lang] ?? $translations['zh'];
?>
<!DOCTYPE html>
<html lang="<?= $lang === 'zh' ? 'zh-TW' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="apple-mobile-web-app-capable" content="yes">

    <meta name="apple-mobile-web-app-status-bar-style" content="black">

    <meta name="apple-mobile-web-app-title" content="生產管理">

    <link rel="apple-touch-icon" href="icon-512x512.png">
<title><?= htmlspecialchars($t['page_title']) ?></title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .card-shadow {
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        /* Modal 通用樣式 */
        .modal { display: none; }
    </style>


</head>
<body class="bg-gray-100 min-h-screen flex flex-col">
    <div class="container mx-auto p-4 sm:p-8 flex-grow">
        
        <header class="text-center mb-8 relative">
            <h1 class="text-4xl font-extrabold text-blue-800 mb-2"><?= htmlspecialchars($t['app_name']) ?></h1>
            <p class="text-xl text-gray-600"><?= htmlspecialchars($t['subtitle']) ?></p>
            
            <div class="mt-4 flex justify-center sm:absolute sm:right-0 sm:top-0 sm:mt-0 items-center space-x-2">
                <a href="?lang=zh" class="text-sm font-semibold px-2 py-1 rounded <?= $lang === 'zh' ? 'bg-blue-600 text-white' : 'text-blue-600 hover:bg-blue-100' ?>">中文</a>
                <a href="?lang=en" class="text-sm font-semibold px-2 py-1 rounded <?= $lang === 'en' ? 'bg-blue-600 text-white' : 'text-blue-600 hover:bg-blue-100' ?>">EN</a>
                
                <div class="border-l border-gray-300 mx-2 h-4"></div>

                <?php if ($is_logged_in): ?>
                    <button type="button" onclick="openModal('pwModal')" class="text-sm font-semibold px-3 py-1 bg-yellow-500 text-white rounded hover:bg-yellow-600 transition cursor-pointer"><?= $t['change_pw_btn'] ?></button>
                    <a href="?lang=<?= $lang ?>&logout=true" class="text-sm font-semibold px-3 py-1 bg-red-500 text-white rounded hover:bg-red-600 transition"><?= $t['logout_btn'] ?></a>
                <?php else: ?>
                    <button type="button" onclick="openModal('loginModal')" class="text-sm font-semibold px-3 py-1 bg-blue-600 text-white rounded hover:bg-blue-700 transition cursor-pointer"><?= $t['login_trigger_btn'] ?></button>
                <?php endif; ?>
            </div>
        </header>

        <?php if ($error_msg): ?>
            <div class="max-w-md mx-auto mb-4 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative" role="alert">
                <span class="block sm:inline"><?= htmlspecialchars($error_msg) ?></span>
            </div>
        <?php endif; ?>
        <?php if ($success_msg): ?>
            <div class="max-w-md mx-auto mb-4 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative" role="alert">
                <span class="block sm:inline"><?= htmlspecialchars($success_msg) ?></span>
            </div>
        <?php endif; ?>

        <main class="<?= $is_logged_in ? 'columns-1 md:columns-2 xl:columns-3 gap-6' : 'flex justify-center' ?>">
            
            <?php if ($is_logged_in): ?>
                <section class="break-inside-avoid mb-6 bg-white p-6 rounded-xl card-shadow border-t-4 border-indigo-500">
                    <h2 class="text-2xl font-bold text-gray-700 border-b-2 border-indigo-100 pb-3 mb-5 flex items-center">
                        <svg class="w-6 h-6 mr-2 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10l2-2h10l2 2V9c0-.621-.242-1.22-.676-1.663a2 2 0 00-1.663-.676H4z"></path></svg>
                        1. <?= htmlspecialchars($t['material_management']) ?>
                    </h2>
                    <ul class="space-y-3">
                        <li><a href="mtrl_system/c_mat_type.php" target="_blank" class="block p-3 bg-indigo-50 hover:bg-indigo-200 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">1.1</span> <?= htmlspecialchars($t['material_items']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="mtrl_system/c_mat_mtrltype.php" target="_blank" class="block p-3 bg-indigo-50 hover:bg-indigo-200 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">1.2</span> <?= htmlspecialchars($t['material_types']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="mtrl_system/mtrl_add/" target="_blank" class="block p-3 bg-indigo-50 hover:bg-indigo-200 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">1.3</span> <?= htmlspecialchars($t['material_add']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="mtrl_system/mtrl_query/unified_dashboard.php" target="_blank" class="block p-3 bg-indigo-50 hover:bg-indigo-200 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">1.4</span> <?= htmlspecialchars($t['material_query']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="mtrl_system/mtrl_issue.php" target="_blank" class="block p-3 bg-indigo-50 hover:bg-indigo-200 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">1.5</span> <?= htmlspecialchars($t['material_issue']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="report/material_anomaly_input.php" target="_blank" class="block p-3 bg-indigo-50 hover:bg-indigo-200 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">1.6</span> <?= htmlspecialchars($t['material_anomaly_input']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="mtrl_system/mtrl_query/mtrl_ledger.php" target="_blank" class="block p-3 bg-indigo-50 hover:bg-indigo-200 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">1.7</span> <?= htmlspecialchars($t['inventory_ledger']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="mtrl_system/mtrl_query/pv_module_dashboard.php" target="_blank" class="block p-3 bg-indigo-50 hover:bg-indigo-200 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">1.8</span> <?= htmlspecialchars($t['pv_module_dashboard']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    </ul>
                </section>

                <section class="break-inside-avoid mb-6 bg-white p-6 rounded-xl card-shadow border-t-4 border-blue-500">
                    <h2 class="text-2xl font-bold text-gray-700 border-b-2 border-blue-100 pb-3 mb-5 flex items-center">
                        <svg class="w-6 h-6 mr-2 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2m-9 0V3h4v2m-4 0v2h4V5M7 5h4m-4 0v2h4V5"></path></svg>
                        2. <?= htmlspecialchars($t['work_order_management']) ?>
                    </h2>
                    <ul class="space-y-3">
                        <li><a href="wo/project_list.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.1</span> <?= htmlspecialchars($t['project_list']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/workorder_list.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.2</span> <?= htmlspecialchars($t['workorder_list']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/workorder_binding.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.3</span> <?= htmlspecialchars($t['workorder_binding']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/steel_id_print.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.4</span> <?= htmlspecialchars($t['steel_id_print']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/batch_packing.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.5</span> <?= htmlspecialchars($t['batch_packing']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/batch_shipment.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.6</span> <?= htmlspecialchars($t['batch_shipment']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/steel_id_reprint.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.7</span> <?= htmlspecialchars($t['steel_id_reprint']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="report/coa_export.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.8</span> <?= htmlspecialchars($t['coa_export']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/cancel_packing.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.9</span> <?= htmlspecialchars($t['cancel_packing']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/reprint_packing_label.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.10</span> <?= htmlspecialchars($t['reprint_packing_label']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/steel_id_import.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.11</span> <?= htmlspecialchars($t['steel_id_import']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="wo/el_manual_input.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.12</span> <?= htmlspecialchars($t['el_manual_input']) ?> <span class="ml-auto">&rarr;</span></a></li>
                        <li><a href="report/import_el_manual.php" target="_blank" class="block p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">2.13</span> <?= htmlspecialchars($t['import_el_manual']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    </ul>
                </section>
            <?php endif; ?>

            <section class="break-inside-avoid mb-6 bg-white p-6 rounded-xl card-shadow border-t-4 border-green-500 <?= $is_logged_in ? '' : 'w-full max-w-lg' ?>">
                <h2 class="text-2xl font-bold text-gray-700 border-b-2 border-green-100 pb-3 mb-5 flex items-center">
                    <svg class="w-6 h-6 mr-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    3. <?= htmlspecialchars($t['report_management']) ?>
                </h2>
                <ul class="space-y-3">
                    <li><a href="report/move_report.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.1</span> <?= htmlspecialchars($t['move_report']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/inspection_chart.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.2</span> <?= htmlspecialchars($t['inspection_chart']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/machine_status_report.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.3</span> <?= htmlspecialchars($t['machine_status_report']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/summary_dashboard.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.4</span> <?= htmlspecialchars($t['summary_dashboard']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="wo/production_dashboard.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.5</span> <?= htmlspecialchars($t['production_dashboard']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/defect_manage.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.6</span> <?= htmlspecialchars($t['defect_report']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="wo/tracking_query.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.7</span> <?= htmlspecialchars($t['tracking_query']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/daily_handover.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.8</span> <?= htmlspecialchars($t['daily_handover']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/machine_log_list.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.9</span> <?= htmlspecialchars($t['machine_log_list']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/alarm_realtime_report.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.10</span> <?= htmlspecialchars($t['alarm_realtime_report']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/table_status.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.11</span> <?= htmlspecialchars($t['table_status']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/el_shortage_monitor.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.12</span> <?= htmlspecialchars($t['el_shortage_monitor']) ?> <span class="ml-auto">&rarr;</span></a></li>
                    <li><a href="report/material_anomaly_report.php" target="_blank" class="block p-3 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150 text-gray-800 font-medium flex items-center justify-start gap-2"><span class="font-bold">3.13</span> <?= htmlspecialchars($t['material_anomaly_report']) ?> <span class="ml-auto">&rarr;</span></a></li>
                </ul>
            </section>

        </main>

        <footer class="mt-10 pt-4 text-center text-gray-500 border-t border-gray-300">
            <p>&copy; <?= date('Y') ?> QTS System. Optimized with PHP 8.2 & Tailwind CSS.</p>
        </footer>
    </div>

    <?php if (!$is_logged_in): ?>
    <div id="loginModal" class="modal fixed inset-0 bg-gray-600 bg-opacity-50 items-center justify-center z-50">
        <div class="bg-white p-8 rounded-lg shadow-xl w-96 relative">
            <button onclick="closeModal('loginModal')" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <div class="text-center mb-6">
                <svg class="w-12 h-12 mx-auto text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                <h3 class="text-xl font-bold text-gray-800 mt-2"><?= $t['login_title'] ?></h3>
                <p class="text-sm text-gray-500"><?= $t['login_desc'] ?></p>
            </div>
            <form method="POST" action="?lang=<?= $lang ?>">
                <input type="hidden" name="action" value="login">
                <div class="mb-6">
                    <input type="password" name="password" placeholder="<?= $t['password_placeholder'] ?>" class="w-full px-4 py-3 rounded-lg bg-gray-50 border border-gray-300 focus:border-blue-500 focus:bg-white focus:outline-none" required autofocus>
                </div>
                <button type="submit" class="w-full bg-blue-600 text-white font-bold py-3 rounded-lg hover:bg-blue-700 transition duration-200"><?= $t['login_btn'] ?></button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($is_logged_in): ?>
    <div id="pwModal" class="modal fixed inset-0 bg-gray-600 bg-opacity-50 items-center justify-center z-50">
        <div class="bg-white p-8 rounded-lg shadow-xl w-96">
            <h3 class="text-xl font-bold mb-4 text-gray-800"><?= $t['modal_title_change_pw'] ?></h3>
            <form method="POST" action="?lang=<?= $lang ?>">
                <input type="hidden" name="action" value="change_password">
                
                <div class="mb-4">
                    <label class="block text-gray-700 text-sm font-bold mb-2"><?= $t['old_pw'] ?></label>
                    <input type="password" name="old_password" class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:border-blue-500" required>
                </div>
                <div class="mb-4">
                    <label class="block text-gray-700 text-sm font-bold mb-2"><?= $t['new_pw'] ?></label>
                    <input type="password" name="new_password" class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:border-blue-500" required>
                </div>
                <div class="mb-6">
                    <label class="block text-gray-700 text-sm font-bold mb-2"><?= $t['confirm_pw'] ?></label>
                    <input type="password" name="confirm_password" class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:border-blue-500" required>
                </div>
                
                <div class="flex justify-end space-x-2">
                    <button type="button" onclick="closeModal('pwModal')" class="px-4 py-2 bg-gray-300 text-gray-700 rounded hover:bg-gray-400"><?= $t['cancel'] ?></button>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700"><?= $t['save'] ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script>
        function openModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) modal.style.display = 'flex';
        }

        function closeModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) modal.style.display = 'none';
        }

        // 點擊 Modal 背景時關閉
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }

        // 如果 PHP 變數指示需要顯示登入框 (例如密碼錯誤時)
        <?php if ($show_login_modal): ?>
            openModal('loginModal');
        <?php endif; ?>
    </script>
</body>
</html>