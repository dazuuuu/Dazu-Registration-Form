<?php
// public/api/payments/c2b_confirmation.php
// Public endpoint Safaricom calls once money has actually landed on Paybill 4329721. NOT browser-facing.
// Matches the account number (the student's registration number) and credits their balance automatically.
// Always acks Safaricom with {"ResultCode":0} regardless of match outcome — an unmatched payment is still
// safely logged (Admin -> Finance) for manual resolution, it just doesn't ack with an error (there is no
// error from Safaricom's point of view: the money was received either way).
ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../../../app/v1/config/db_connect.php';
require_once __DIR__ . '/../../../app/v1/services/C2BPaymentService.php';
require_once __DIR__ . '/../../../app/v1/services/MpesaService.php';

$ack = ['ResultCode' => 0, 'ResultDesc' => 'Accepted'];

if (!MpesaService::callbackKeyOk(c2b_cfg())) {
    error_log('[c2b confirmation] rejected: bad or missing ?key=');
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['ResultCode' => 1, 'ResultDesc' => 'Rejected']);
    exit;
}

$raw = file_get_contents('php://input');
error_log('[c2b confirmation] ' . $raw);

$body = json_decode($raw, true);

try {
    if (is_array($body) && c2b_installed($pdo)) {
        c2b_handle_confirmation($pdo, $body);
    }
} catch (Throwable $e) {
    error_log('[c2b confirmation] error: ' . $e->getMessage());
    // Still ack so Safaricom doesn't retry a payment that was, in fact, received; we logged the failure.
}

header('Content-Type: application/json');
echo json_encode($ack);
