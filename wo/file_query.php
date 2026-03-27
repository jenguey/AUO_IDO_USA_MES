<?php
// query.php — 搜尋 STEEL_ID，並產生可下載連結

include '../batchapp/db.php';

// 初始化
$steel_id = "";
$results = [];
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["steel_id"])) {

    $steel_id = trim($_GET["steel_id"]);

    if ($steel_id !== "") {

        // 使用 prepared statement 防止 SQL Injection
        $stmt = $conn->prepare("
            SELECT id, filename, move_count, move_date, source_path, destination_path
            FROM file_move_log
            WHERE filename LIKE CONCAT('%', ?, '%')
            ORDER BY move_date DESC
        ");

        if ($stmt) {
            $stmt->bind_param("s", $steel_id);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                // 轉換 QNAP share 路徑為 HTTP 下載連結
                $row["download_url"] = convertToQnapDownloadURL($row["destination_path"]);
                $results[] = $row;
            }

            $stmt->close();
        } else {
            $error = "資料庫查詢錯誤（Prepare Failed）";
        }
    } else {
        $error = "請輸入 STEEL_ID / Please enter STEEL_ID";
    }
}


// ----------------------------------------
// 路徑轉換成 QNAP share.cgi URL (已修正多 SSID 支援)
// ----------------------------------------
function convertToQnapDownloadURL($full_path)
{
    // 定義資料夾對應的 SSID
    $ssid_map = [
        'Clinching01' => '675bc882527c4cb092fe01dcaa1ed6b2',
        'Clinching02' => '6098f71c0a0f4735be320a3d903c95b4',
        'EL01'        => 'a2dc978a2b084033ba645d379588ed0c',
        'EL02'        => '9fc995d9967f46da8e8dcdd2e7915fac'
    ];

    // EX: /share/Clinching01//2025-12-09/Part.pdf
    $full_path = str_replace("//", "/", $full_path); // 修正多重斜線

    // 1. 判斷資料夾名稱以取得正確的 SSID
    // 使用正則表達式抓取 /share/ 後面的第一個資料夾名稱
    $folder_name = '';
    if (preg_match('#^/share/([^/]+)#', $full_path, $matches)) {
        $folder_name = $matches[1]; // 取得 Clinching01, EL01 等名稱
    }

    // 取得 SSID，若找不到對應名稱則設為空或預設值
    $current_ssid = isset($ssid_map[$folder_name]) ? $ssid_map[$folder_name] : '';

    // 2. 處理 QNAP 下載所需的相對路徑
    // 移除 /share/Clinching01 這一段，只保留後面的路徑
    $relative_path = preg_replace("#^/share/[^/]+#", "", $full_path); 
    $relative_path = ltrim($relative_path, "/");

    // 分離資料夾與檔名
    $path = dirname($relative_path);
    $filename = basename($relative_path);

    // URL 編碼 (QNAP 路徑參數需要編碼)
    // 注意：path 通常前面要補一個斜線代表根目錄
    $path_encoded = urlencode($path == "." ? "/" : "/" . $path);
    $filename_encoded = urlencode($filename);

    // 產生時間戳記避免快取 (原有邏輯保留)
    $ts = time() * 1000; 

    // 3. 組合下載連結
    // 注意：ssid 與 fid 通常填入相同的值
    return "http://192.168.1.150:8080/share.cgi?ssid={$current_ssid}"
         . "&openfolder=forcedownload&ep=&_dc={$ts}"
         . "&fid={$current_ssid}"
         . "&filename={$filename_encoded}"
         . "&path={$path_encoded}";
}

?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>STEEL_ID File 查詢 / STEEL_ID File Search</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>

<body class="bg-gray-100 min-h-screen p-8">

    <div class="max-w-4xl mx-auto bg-white shadow-lg rounded-lg p-6">

        <h1 class="text-2xl font-bold mb-4 text-center">
            🔍 STEEL_ID File 查詢系統 / STEEL_ID File Search System
        </h1>

        <form method="GET" class="mb-6">
            <label class="block mb-2 font-semibold">輸入 STEEL_ID / Enter STEEL_ID：</label>
            <input 
                type="text" 
                name="steel_id"
                value="<?php echo htmlspecialchars($steel_id); ?>"
                class="w-full border rounded p-2 mb-4"
                placeholder="例如: Z1P251003US0006092"
            >
            <button 
                type="submit"
                class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded">
                查詢 / Search
            </button>
        </form>

        <?php if ($error): ?>
            <div class="bg-red-200 text-red-800 p-3 rounded mb-4">
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <?php if ($steel_id !== "" && !$error): ?>

            <h2 class="text-xl font-semibold mb-3">查詢結果 / Search Results：</h2>

            <?php if (count($results) === 0): ?>

                <div class="bg-yellow-200 text-yellow-800 p-3 rounded">
                    ❗ 查無資料 / No results found.
                </div>

            <?php else: ?>

                <div class="overflow-x-auto border rounded-lg shadow-sm mt-4">

                    <table class="min-w-max w-full table-auto border-collapse">
                        <thead>
                            <tr class="bg-gray-200">
                                <th class="border px-3 py-2 whitespace-nowrap">ID</th>
                                <th class="border px-3 py-2 whitespace-nowrap">檔名 / Filename</th>
                                <th class="border px-3 py-2 whitespace-nowrap">移動次數 / Move Count</th>
                                <th class="border px-3 py-2 whitespace-nowrap">移動日期 / Move Date</th>
                                <th class="border px-3 py-2 whitespace-nowrap">來源路徑 / Source Path</th>
                                <th class="border px-3 py-2 whitespace-nowrap">目的路徑 / Destination Path</th>
                                <th class="border px-3 py-2 whitespace-nowrap">下載 / Download</th>
                            </tr>
                        </thead>
                        <tbody>

                            <?php foreach ($results as $row): ?>
                                <tr class="hover:bg-gray-100">
                                    <td class="border px-3 py-2 whitespace-nowrap"><?php echo $row["id"]; ?></td>
                                    <td class="border px-3 py-2"><?php echo htmlspecialchars($row["filename"]); ?></td>
                                    <td class="border px-3 py-2 whitespace-nowrap"><?php echo $row["move_count"]; ?></td>
                                    <td class="border px-3 py-2 whitespace-nowrap"><?php echo $row["move_date"]; ?></td>
                                    <td class="border px-3 py-2"><?php echo htmlspecialchars($row["source_path"]); ?></td>
                                    <td class="border px-3 py-2"><?php echo htmlspecialchars($row["destination_path"]); ?></td>
                                    <td class="border px-3 py-2 text-center whitespace-nowrap">
                                        <?php if (!empty($row["download_url"]) && strpos($row["download_url"], 'ssid=') !== false): ?>
                                            <a 
                                                href="<?php echo $row["download_url"]; ?>" 
                                                target="_blank"
                                                class="text-blue-600 hover:underline">
                                                下載 / Download
                                            </a>
                                        <?php else: ?>
                                            <span class="text-gray-400" title="無法識別的路徑或無效的 SSID">無連結</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

            <?php endif; ?>

        <?php endif; ?>

    </div>
</body>
</html>