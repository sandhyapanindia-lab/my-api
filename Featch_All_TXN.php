<?php

/* ================= CORS & JSON ================= */
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

/* ================= DATE RANGE ================= */
$startDate = date("Y-m-d", strtotime("-1 month"));
$endDate   = date("Y-m-d");

/* ================= API DETAILS ================= */
$url = "https://bapa-api.quintustech.in/api/qt/transaction/getList";

$headers = [
    "Accept: application/json",
    "Content-Type: application/json",
    "Authorization: Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpYXQiOjE3Njk0OTc2MjYsImV4cCI6MTc3MjA4OTYyNiwiYXVkIjoiNjhkMjZkZjJmNTcyNDU2OGYxYjA3YzQwIiwiaXNzIjoicXVpbnR1c3RlY2guaW4ifQ.1XgtVyLEvKtqG4QeySm4L8wR0WnIHvo795_nvrMJ_ZU"
];

$postData = [
    "startDate" => $startDate,
    "endDate" => $endDate,
    "transactionType" => ["UPI_RESOLUTION"],
    "selectedStatus" => []
];

/* ================= CURL CALL ================= */
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => $headers,
    CURLOPT_POSTFIELDS     => json_encode($postData)
]);

$response = curl_exec($ch);
curl_close($ch);

$responseArr = json_decode($response, true);

/* ================= SAVE MONTH WISE FUNCTION ================= */
function saveTransactionMonthWise(array $txn)
{
    $baseDir = __DIR__ . "/transactions";

    if (!is_dir($baseDir)) {
        mkdir($baseDir, 0777, true);
    }

    if (empty($txn['date_time'])) {
        return false;
    }

    $dt = DateTime::createFromFormat("d-m-Y H:i:s", $txn['date_time']);
    if (!$dt) {
        return false;
    }

    $monthKey = $dt->format("Y-m");
    $filePath = $baseDir . "/" . $monthKey . ".json";

    $existing = [];
    if (file_exists($filePath)) {
        $existing = json_decode(file_get_contents($filePath), true);
        if (!is_array($existing)) {
            $existing = [];
        }
    }

    /* ===== DUPLICATE CHECK ===== */
    foreach ($existing as $row) {
        if (!empty($row['txn_id']) && $row['txn_id'] === $txn['txn_id']) {
            return "duplicate";
        }
    }

    /* ===== ADD NEW DATA ===== */
    $existing[] = $txn;

    /* ===== SORT BY DATE (LATEST FIRST) ===== */
    usort($existing, function ($a, $b) {
        return strtotime($b['date_time']) <=> strtotime($a['date_time']);
    });

    file_put_contents(
        $filePath,
        json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    );

    return true;
}


/* ================= PROCESS DATA ================= */
$result = [];

if (!empty($responseArr['data'])) {

    foreach ($responseArr['data'] as $row) {

        $desc = $row['description'] ?? [];

        /* ===== STATUS FORMAT ===== */
        $status = $desc['gatewayResponseStatus'] ?? null;
        if ($status === "SUCCESS") {
            $status = "success";
        } elseif ($status === "FAIL" || $status === "FAILED") {
            $status = "fail";
        }

        /* ===== DATE FORMAT ===== */
        $formattedTime = null;
        if (!empty($desc['transactionTimestamp'])) {
            $dt = new DateTime($desc['transactionTimestamp']);
            $formattedTime = $dt->format("d-m-Y H:i:s");
        }

        /* ===== FINAL TXN DATA ===== */
        $txnData = [
            "payment_status"    => $status,
            "txn_id"            => $desc['merchantRequestId'] ?? null,
            "quintuspay_txn_id" => $desc['gatewayTransactionId'] ?? null,
            "utr_no"            => $desc['gatewayReferenceId'] ?? null,
            "amount"            => $desc['amount'] ?? null,
            "txn_type"          => "SALE",
            "payment_type"      => "UPI",
            "payment_mode"      => $desc['payerAccType'] ?? null,
            "date_time"         => $formattedTime,
            "payer_id"          => $desc['payerVPA'] ?? null,
            "payer_name"        => $desc['payerName'] ?? null,
            "message"           => $desc['gatewayResponseMessage'] ?? null,
        ];

        // SAVE MONTH WISE
        saveTransactionMonthWise($txnData);

        // RESPONSE ARRAY
        $result[] = $txnData;
    }

    // ✅ RESPONSE ME BHI NEW DATA FIRST
    usort($result, function ($a, $b) {
        return strtotime($b['date_time']) <=> strtotime($a['date_time']);
    });

    echo json_encode([
        "status" => true,
        "total_records" => count($result),
        "data" => $result
    ], JSON_PRETTY_PRINT);

} else {
    echo json_encode([
        "status" => false,
        "message" => "No transaction data found"
    ], JSON_PRETTY_PRINT);
}
