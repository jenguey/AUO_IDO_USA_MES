<?php
$data = file_get_contents('php://input');
$printerIp = "192.168.0.101";
$printerPort = 6101;

$fp = fsockopen($printerIp, $printerPort, $errno, $errstr, 5);

if (!$fp) {
    echo json_encode(["success" => false, "error" => "$errstr ($errno)"]);
    exit;
}

fwrite($fp, $data);
fclose($fp);

echo json_encode(["success" => true]);
