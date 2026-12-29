<?php
// Superadmin: record a payment made at the office or by M-Pesa. Approved straight away, receipt made and emailed, portal unlocked.
require_once __DIR__ . '/../models/PaymentModel.php';
require_once __DIR__ . '/../models/StudentModel.php';
require_once __DIR__ . '/../services/ReceiptGenerator.php';
require_once __DIR__ . '/../services/StudentNotifier.php';

if (!function_exists('sa_record_payment')) {
    /**
     * Shared tail end of recording any approved payment, whichever path created it (office/admin manual entry,
     * or an automatic Paybill C2B confirmation): unlock the portal (or recompute monthly coverage), build and
     * save the receipt, then email + SMS it to the student. Reused so every payment path behaves identically.
     * @return array{ok:bool,message:string} the notifier's email result
     */
    function record_payment_finish(PDO $pdo, int $rid, int $paymentId): array
    {
        $payments = new \Models\PaymentModel($pdo);
        $students = new \Models\StudentModel($pdo);
        $reg = $students->getById($rid);
        if ($reg && $reg['payment_plan'] === 'monthly') {
            // Amount-based coverage: this payment may or may not cover another month.
            $students->recomputeMonthlyCoverage($rid, $reg);
        } else {
            $students->unlockPortal($rid);
        }
        $mail = ['ok' => false];
        try {
            $payment = $payments->getById($paymentId);
            $receiptNo = $payment['receipt_no'] ?: $payments->generateReceiptNo($paymentId);
            $html = \ReceiptGenerator::generate($payment, array_merge($payment, ['receipt_no' => $receiptNo]), $payments->getTotalApproved($rid));
            $pdo->prepare('UPDATE payments SET receipt_no = ?, receipt_html = ? WHERE id = ?')->execute([$receiptNo, $html, $paymentId]);
            $payment = $payments->getById($paymentId);
            $mail = (new StudentNotifier($pdo, null, true))->sendPaymentApproved($payment, $payment, (string) $payment['receipt_html']);
        } catch (Throwable $e) {
            error_log('[record_payment_finish] ' . $e->getMessage());
        }
        return $mail;
    }

    /** @return array{0:string,1:string} flash type and message */
    function sa_record_payment(PDO $pdo, int $rid, float $amount, string $reference, ?string $notes, int $by): array
    {
        if ($amount <= 0) return ['error', 'Enter an amount greater than zero.'];
        $payments = new \Models\PaymentModel($pdo);
        $paymentId = $payments->recordManual($rid, $amount, $reference, $by, $notes);
        $mail = record_payment_finish($pdo, $rid, $paymentId);
        $msg = 'Payment of KES ' . number_format($amount) . ' recorded and the portal unlocked.'
            . (!empty($mail['ok']) ? ' Receipt emailed to the student.' : ' The receipt email did not send.');
        if (!empty($mail['guardian_phone_missing'])) {
            $msg .= ' No parent/guardian phone on file — the payment SMS receipt was NOT sent. Add it on the student\'s page.';
        }
        return [!empty($mail['guardian_phone_missing']) ? 'warning' : (!empty($mail['ok']) ? 'success' : 'warning'), $msg];
    }
}
