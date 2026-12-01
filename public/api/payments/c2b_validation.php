<?php
// public/api/payments/c2b_validation.php
// Public endpoint Safaricom calls (optionally) before accepting a C2B payment. NOT browser-facing.
// The paybill's account number is free-text ("accounts open"), so there is nothing to validate — always
// accept, and let c2b_confirmation.php do the real matching once the money has actually landed.
ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../../../app/v1/services/C2BPaymentService.php';

$body = json_decode(file_get_contents('php://input'), true);
$ack = c2b_handle_validation(is_array($body) ? $body : []);

header('Content-Type: application/json');
echo json_encode($ack);
