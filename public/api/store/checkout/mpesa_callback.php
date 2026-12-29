<?php
// public/api/store/checkout/mpesa_callback.php
// Public endpoint Safaricom calls after an STK push. NOT browser-facing.
// Always answers Daraja with a JSON acknowledgement.

ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../../../../app/v1/config/db_connect.php';
require_once __DIR__ . '/../../../../app/v1/models/OrderModel.php';
require_once __DIR__ . '/../../../../app/v1/services/MpesaService.php';

$ack = ['ResultCode' => 0, 'ResultDesc' => 'Accepted'];

$mpesaCfg = require __DIR__ . '/../../../../app/v1/config/mpesa.php';
if (!MpesaService::callbackKeyOk($mpesaCfg)) {
    error_log('[mpesa callback] rejected: bad or missing ?key=');
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['ResultCode' => 1, 'ResultDesc' => 'Rejected']);
    exit;
}

$raw = file_get_contents('php://input');
error_log('[mpesa callback] ' . $raw);          // keep a trail while integrating

$body = json_decode($raw, true);

try {
    if (!is_array($body)) {
        header('Content-Type: application/json');
        echo json_encode($ack);
        exit;
    }

    $cb = MpesaService::parseCallback($body);
    if (!empty($cb['valid']) && !empty($cb['checkout_request_id'])) {
        $orders = new OrderModel($pdo);

        if ($cb['result_code'] === 0) {
            $res = $orders->markPaidByCheckoutId($cb['checkout_request_id'], [
                'receipt'    => $cb['receipt'] ?? null,
                'phone'      => $cb['phone'] ?? null,
                'payer_name' => null, // Daraja STK callback doesn't return the payer name
            ]);

            // Send the purchase-confirmation email once (not on duplicate callbacks).
            if (!empty($res['ok']) && empty($res['already'])) {
                try {
                    require_once __DIR__ . '/../../../../app/v1/services/OrderNotifier.php';
                    $mailCfg = require __DIR__ . '/../../../../app/v1/config/mail.php';
                    $notifier = new OrderNotifier($pdo, new Mailer($mailCfg));
                    $full = $orders->getOrderWithItems((int) $res['order']['id']);
                    if ($full) $notifier->sendPurchaseConfirmation($full);
                } catch (Throwable $e) {
                    error_log('[mpesa callback] email error: ' . $e->getMessage());
                }
            }
        } else {
            // Customer cancelled, insufficient funds, timeout, etc.
            $orders->markFailedByCheckoutId($cb['checkout_request_id']);
        }
    }
} catch (Throwable $e) {
    error_log('[mpesa callback] error: ' . $e->getMessage());
    // Still ack so Safaricom doesn't hammer retries; we logged the failure.
}

header('Content-Type: application/json');
echo json_encode($ack);