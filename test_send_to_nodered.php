<?php
// 1. 【關鍵修改】把 127.0.0.1 改成 NAS 的實際 IP
$nodeRedUrl = "http://100.117.44.60:32768/webhook/production";

$payload = [
    "report_type" => "hourly",
    "timestamp"   => date("Y-m-d H:i:s"),
    "data" => ["total_output" => 150, "el_yield_rate" => "98.5%", "coa_status" => "Normal", "anomalies" => []]
];

$jsonData = json_encode($payload, JSON_UNESCAPED_UNICODE);

$ch = curl_init($nodeRedUrl);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
// 增加連線超時設定，避免等太久
curl_setopt($ch, CURLOPT_TIMEOUT, 10); 
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Content-Length: ' . strlen($jsonData),
    'Authorization: Bearer factory_secure_token_2026'
]);

$result = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

// 2. 【關鍵修改】如果 cURL 發生錯誤，印出真正的錯誤原因！
if(curl_errno($ch)){
    echo '連線失敗原因 (cURL Error): ' . curl_error($ch) . "<br>";
}

curl_close($ch);

echo "發送時間: " . date("Y-m-d H:i:s") . "<br>";
echo "Node-RED 回應 HTTP 狀態碼: " . $httpCode . "<br>";
echo "Node-RED 回傳內容: " . $result;
?>