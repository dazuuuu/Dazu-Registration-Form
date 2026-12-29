<?php
// app/controllers/StudentController.php
namespace Controllers;

use Models\Connection;
use Models\StudentModel;
use Models\PaymentModel;
use Models\RegistrationModel;

require_once __DIR__ . '/../services/ReceiptGenerator.php';
require_once __DIR__ . '/../services/StudentNotifier.php';

class StudentController {

    private $db;
    private $studentModel;
    private $paymentModel;

    public function __construct() {
        $this->db = Connection::getInstance()->getConnection();
        $this->studentModel = new StudentModel($this->db);
        $this->paymentModel = new PaymentModel($this->db);
    }

    /**
     * Reset password and return credentials for admin to share manually (no email).
     * @return array{ok:bool, error?:string, temp_password?:string, username?:string, login_email?:string}
     */
    public function sendCredentials(int $registrationId): array {
        $reg = $this->studentModel->getById($registrationId);
        if (!$reg || $reg['status'] !== 'approved' || !$reg['user_id']) {
            return ['ok' => false, 'error' => 'Student registration not found or not approved.'];
        }

        $tempPassword = bin2hex(random_bytes(8));
        $hash = password_hash($tempPassword, PASSWORD_DEFAULT);

        $stmt = $this->db->prepare("UPDATE users SET password_hash = :hash, is_active = 1, account_status = 'active', must_change_password = 1 WHERE id = :uid");
        try {
            $stmt->execute([':hash' => $hash, ':uid' => $reg['user_id']]);
        } catch (\PDOException $e) {
            $stmt = $this->db->prepare("UPDATE users SET password_hash = :hash, is_active = 1, account_status = 'active' WHERE id = :uid");
            $stmt->execute([':hash' => $hash, ':uid' => $reg['user_id']]);
        }

        $this->studentModel->markCredentialsSent($registrationId);

        return [
            'ok'            => true,
            'temp_password' => $tempPassword,
            'username'      => $reg['registration_no'] ?? '',
            'login_email'   => $reg['email'],
        ];
    }

    /**
     * Admin-triggered: send a one-off "please pay" SMS (Paybill + account number, optionally an amount)
     * to the student's own phone, their parent/guardian's phone, or a number the admin typed in by hand.
     * @return array{ok:bool, error?:string, message?:string}
     */
    public function sendFeeReminder(int $registrationId, string $recipient, string $customPhone, ?float $amount): array {
        $reg = $this->studentModel->getById($registrationId);
        if (!$reg || $reg['status'] !== 'approved') {
            return ['ok' => false, 'error' => 'Student registration not found or not approved.'];
        }
        if ($recipient === 'guardian') {
            require_once __DIR__ . '/../helpers/guardian_contact.php';
            $phone = guardian_contact_get($this->db, $registrationId)['parent_phone'] ?? '';
            if ($phone === '') {
                return ['ok' => false, 'error' => 'No parent/guardian phone number is on file for this student.'];
            }
        } elseif ($recipient === 'custom') {
            $phone = trim($customPhone);
            if ($phone === '') {
                return ['ok' => false, 'error' => 'Enter the phone number to send the reminder to.'];
            }
        } else {
            $phone = (string) ($reg['phone'] ?? '');
            if ($phone === '') {
                return ['ok' => false, 'error' => 'No phone number is on file for this student.'];
            }
        }

        $result = (new \StudentNotifier($this->db, null, true))->sendFeeReminder($reg, $phone, $amount);
        return ['ok' => !empty($result['ok']), 'message' => $result['message'] ?? ''];
    }

    /**
     * Student submits M-Pesa payment for verification.
     */
    public function submitPayment(int $registrationId, int $userId, string $mpesaCode, string $payerReference): array {
        $reg = $this->studentModel->getById($registrationId);
        if (!$reg || (int) $reg['user_id'] !== $userId) {
            return ['ok' => false, 'error' => 'Registration not found.'];
        }

        $amount = $this->studentModel->nextInstallmentAmount($reg);
        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'No payment is currently due.'];
        }

        $result = $this->paymentModel->submitPending($registrationId, $amount, $mpesaCode, $payerReference, $userId);
        if (!$result['ok']) {
            return $result;
        }

        $payment = $this->paymentModel->getById($result['id']);
        $notifier = new \StudentNotifier($this->db);
        $notifier->sendPaymentSubmitted($reg, $payment);

        return $result;
    }

    /**
     * Admin approves a pending payment — unlocks portal, generates receipt, sends email.
     */
    public function approvePayment(int $paymentId, int $adminId): array {
        $payment = $this->paymentModel->getById($paymentId);
        if (!$payment || $payment['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'Payment not found or already processed.'];
        }

        $resolvedAdmin = resolve_valid_user_id($this->db, $adminId, true);
        if ($resolvedAdmin === null) {
            return ['ok' => false, 'error' => 'No valid admin account found. Log out, log in again, then retry.'];
        }

        $reg = $this->studentModel->getById((int) $payment['registration_id']);
        if (!$reg) {
            return ['ok' => false, 'error' => 'Registration not found.'];
        }

        $receiptNo = $this->paymentModel->generateReceiptNo($paymentId);
        $totalPaid = $this->paymentModel->getTotalApproved((int) $payment['registration_id']) + (float) $payment['amount'];

        $receiptHtml = \ReceiptGenerator::generate($reg, array_merge($payment, ['receipt_no' => $receiptNo]), $totalPaid);

        if (!$this->paymentModel->approve($paymentId, $resolvedAdmin, $receiptNo, $receiptHtml)) {
            return ['ok' => false, 'error' => 'Failed to approve payment.'];
        }

        if ($reg['payment_plan'] === 'monthly') {
            // Amount-based coverage: recompute how many months the new total covers, rather than
            // blindly unlocking (a payment that still doesn't cover the next month shouldn't unlock).
            $this->studentModel->recomputeMonthlyCoverage((int) $payment['registration_id']);
        } else {
            $this->studentModel->incrementInstallment((int) $payment['registration_id']);
            $this->studentModel->unlockPortal((int) $payment['registration_id']);
            $this->studentModel->setNextPaymentDue((int) $payment['registration_id'], $reg['payment_plan']);
        }

        $updatedPayment = $this->paymentModel->getById($paymentId);
        $updatedReg = $this->studentModel->getById((int) $payment['registration_id']);

        $notifier = new \StudentNotifier($this->db);
        $emailPayment = array_merge($updatedPayment, ['payment_id' => $paymentId]);
        $mail = $notifier->sendPaymentApproved($updatedReg, $emailPayment, $receiptHtml);

        return ['ok' => true, 'receipt_no' => $receiptNo, 'registration_id' => (int) $payment['registration_id'], 'guardian_phone_missing' => !empty($mail['guardian_phone_missing'])];
    }

    /**
     * Admin rejects a pending payment.
     */
    public function rejectPayment(int $paymentId, int $adminId, string $reason): array {
        $payment = $this->paymentModel->getById($paymentId);
        if (!$payment || $payment['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'Payment not found or already processed.'];
        }
        if (empty(trim($reason))) {
            return ['ok' => false, 'error' => 'A rejection reason is required.'];
        }

        $resolvedAdmin = resolve_valid_user_id($this->db, $adminId, true);
        if ($resolvedAdmin === null) {
            return ['ok' => false, 'error' => 'No valid admin account found. Log out, log in again, then retry.'];
        }

        if (!$this->paymentModel->reject($paymentId, $resolvedAdmin, $reason)) {
            return ['ok' => false, 'error' => 'Failed to reject payment.'];
        }

        $reg = $this->studentModel->getById((int) $payment['registration_id']);
        if ($reg) {
            $notifier = new \StudentNotifier($this->db);
            $notifier->sendPaymentRejected($reg, $payment, $reason);
        }

        return ['ok' => true];
    }

    /**
     * Record initial payment and email the receipt on registration approval.
     * $customAmount lets the admin state what was actually deposited instead of the
     * full first-installment amount (e.g. a partial deposit).
     */
    public function recordInitialPayment(array $reg, int $adminId, ?float $customAmount = null): array {
        $resolvedAdmin = resolve_valid_user_id($this->db, $adminId, true);
        if ($resolvedAdmin === null) {
            return ['ok' => false, 'error' => 'No valid admin account for payment record.'];
        }

        $installments = RegistrationModel::calculateInstallments(
            (float) $reg['course_fee'],
            $reg['payment_plan'],
            (int) $reg['duration_months']
        );
        $regFee = $reg['registration_fee_waived'] ? 0 : (float) $reg['registration_fee'];
        $initialAmount = $customAmount !== null && $customAmount >= 0 ? $customAmount : $regFee + $installments['amount'];
        // A student who paid the booking fee: it is recorded below, so the default first deposit is lower by that amount (not asked for twice).
        require_once __DIR__ . '/../services/EnrolmentService.php';
        if ($customAmount === null || $customAmount < 0) $initialAmount = max(0, $initialAmount - en_pending_fee_credit($this->db, (int) $reg['id']));

        $stmt = $this->db->prepare(
            "INSERT INTO payments (registration_id, amount, payer_reference, status, recorded_by, reviewed_by, reviewed_at, notes)
             VALUES (:rid, :amount, :ref, 'approved', :admin, :admin, NOW(), 'Initial registration payment')"
        );
        $stmt->execute([
            ':rid'    => $reg['id'],
            ':amount' => $initialAmount,
            ':ref'    => $reg['payment_reference'],
            ':admin'  => $resolvedAdmin,
        ]);
        $paymentId = (int) $this->db->lastInsertId();

        $receiptNo = $this->paymentModel->generateReceiptNo($paymentId);
        $payment = $this->paymentModel->getById($paymentId);
        $receiptHtml = \ReceiptGenerator::generate($reg, array_merge($payment, ['receipt_no' => $receiptNo]), $initialAmount);
        en_apply_fee_on_approval($this->db, (int) $reg['id'], $resolvedAdmin);   // the booking fee goes on the student's record

        $stmt = $this->db->prepare(
            "UPDATE payments SET receipt_no = :receipt, receipt_html = :html WHERE id = :id"
        );
        $stmt->execute([':receipt' => $receiptNo, ':html' => $receiptHtml, ':id' => $paymentId]);

        $this->studentModel->initializeOnApproval((int) $reg['id'], $reg['payment_plan']);

        $notifier = new \StudentNotifier($this->db);
        $notifier->sendPaymentApproved($reg, array_merge($payment, ['receipt_no' => $receiptNo, 'amount' => $initialAmount]), $receiptHtml);

        return ['ok' => true, 'receipt_no' => $receiptNo, 'receipt_html' => $receiptHtml, 'payment_id' => $paymentId];
    }
}
