<?php
// app/models/StudentModel.php
namespace Models;

require_once __DIR__ . '/../helpers/course_fee_structure.php';

class StudentModel {
    private $db;

    public function __construct($pdo) {
        $this->db = $pdo;
    }

    /**
     * Every account with the student role — used for broadcast notifications
     * (e.g. course-update emails), not the registrations-based "approved" list above.
     */
    public function listAllStudentAccounts(): array {
        $stmt = $this->db->query(
            "SELECT u.id, u.email, u.username, up.first_name, up.last_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE r.role_name = 'student' AND u.is_active = 1"
        );
        return $stmt->fetchAll();
    }

    public function listApproved(): array {
        $stmt = $this->db->query(
            "SELECT r.*, c.title AS course_title, c.abbreviation,
                    u.username, u.is_active, u.account_status, u.email AS user_email
             FROM registrations r
             JOIN courses c ON r.course_id = c.id
             LEFT JOIN users u ON r.user_id = u.id
             WHERE r.status = 'approved'
             ORDER BY r.reviewed_at DESC"
        );
        return $stmt->fetchAll();
    }

    public function getByUserId(int $userId): ?array {
        $stmt = $this->db->prepare(
            "SELECT r.*, c.title AS course_title, c.abbreviation, c.duration_months,
                    u.username, u.email AS user_email, u.account_status
             FROM registrations r
             JOIN courses c ON r.course_id = c.id
             JOIN users u ON r.user_id = u.id
             WHERE r.user_id = :uid AND r.status = 'approved'
             ORDER BY r.reviewed_at DESC LIMIT 1"
        );
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getById(int $registrationId): ?array {
        $stmt = $this->db->prepare(
            "SELECT r.*, c.title AS course_title, c.abbreviation, c.duration_months,
                    u.username, u.email AS user_email, u.account_status
             FROM registrations r
             JOIN courses c ON r.course_id = c.id
             LEFT JOIN users u ON r.user_id = u.id
             WHERE r.id = :id"
        );
        $stmt->execute([':id' => $registrationId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Compute total amount owed for the course. Registration fee is a separate, one-time
     * charge and is never counted toward this (or any) course-fee balance.
     */
    public function totalOwed(array $reg): float {
        return (float) $reg['course_fee'];
    }

    /**
     * Expected next installment amount based on plan progress.
     */
    public function nextInstallmentAmount(array $reg): float {
        $installments = RegistrationModel::calculateInstallments(
            (float) $reg['course_fee'],
            $reg['payment_plan'],
            (int) $reg['duration_months']
        );
        $paid = (int) $reg['installments_paid'];
        if ($paid >= $installments['count']) {
            return 0;
        }
        $isLast = ($paid + 1) === $installments['count'];
        return $isLast ? $installments['last_amount'] : $installments['amount'];
    }

    public function setNextPaymentDue(int $registrationId, string $paymentPlan): void {
        if ($paymentPlan === 'full') {
            $stmt = $this->db->prepare("UPDATE registrations SET next_payment_due = NULL WHERE id = :id");
            $stmt->execute([':id' => $registrationId]);
            return;
        }

        $interval = $paymentPlan === 'monthly' ? '+1 month' : '+3 months';
        $due = date('Y-m-d', strtotime($interval));
        $stmt = $this->db->prepare("UPDATE registrations SET next_payment_due = :due WHERE id = :id");
        $stmt->execute([':due' => $due, ':id' => $registrationId]);
    }

    public function lockPortal(int $registrationId, ?string $reason = null): void {
        $stmt = $this->db->prepare(
            "UPDATE registrations SET portal_locked = 1, portal_locked_at = NOW(), fee_coverage_locked_reason = :reason WHERE id = :id"
        );
        $stmt->execute([':reason' => $reason, ':id' => $registrationId]);

        $reg = $this->getById($registrationId);
        if ($reg && $reg['user_id']) {
            $stmt = $this->db->prepare("UPDATE users SET account_status = 'suspended' WHERE id = :uid");
            $stmt->execute([':uid' => $reg['user_id']]);
        }
    }

    public function unlockPortal(int $registrationId): void {
        $stmt = $this->db->prepare(
            "UPDATE registrations SET portal_locked = 0, portal_locked_at = NULL, fee_coverage_locked_reason = NULL WHERE id = :id"
        );
        $stmt->execute([':id' => $registrationId]);

        $reg = $this->getById($registrationId);
        if ($reg && $reg['user_id']) {
            $stmt = $this->db->prepare("UPDATE users SET account_status = 'active' WHERE id = :uid");
            $stmt->execute([':uid' => $reg['user_id']]);
        }
    }

    public function incrementInstallment(int $registrationId): void {
        $stmt = $this->db->prepare(
            "UPDATE registrations SET installments_paid = installments_paid + 1 WHERE id = :id"
        );
        $stmt->execute([':id' => $registrationId]);
    }

    public function markCredentialsSent(int $registrationId): void {
        $stmt = $this->db->prepare(
            "UPDATE registrations SET credentials_sent_at = NOW() WHERE id = :id"
        );
        $stmt->execute([':id' => $registrationId]);
    }

    /**
     * Auto-lock portal when payment is overdue. Monthly-plan students are checked by amount paid
     * (see recomputeMonthlyCoverage); full/3-month plans keep the original date/installment check.
     * Returns true if portal was just locked.
     */
    public function ensurePortalStatus(array $reg): bool {
        if ($reg['payment_plan'] === 'monthly') {
            return $this->recomputeMonthlyCoverage((int) $reg['id'], $reg);
        }

        if ($reg['payment_plan'] === 'full') {
            return false;
        }
        if ($reg['portal_locked']) {
            return false;
        }
        if (empty($reg['next_payment_due'])) {
            return false;
        }
        if (strtotime($reg['next_payment_due']) >= strtotime('today')) {
            return false;
        }

        $installments = RegistrationModel::calculateInstallments(
            (float) $reg['course_fee'],
            $reg['payment_plan'],
            (int) $reg['duration_months']
        );
        if ((int) $reg['installments_paid'] >= $installments['count']) {
            return false;
        }

        $this->lockPortal((int) $reg['id']);
        return true;
    }

    /**
     * Amount-based coverage for monthly-plan students: total approved payments divided by the
     * student's monthly rate gives how many months are covered from their approval date
     * (reviewed_at) onward. Any amount beyond a whole month simply isn't a covered month yet, so it
     * carries forward for free the moment enough more is paid — no separate ledger needed.
     * Returns true if this call just locked the portal (false if unlocked, already current, or n/a).
     */
    public function recomputeMonthlyCoverage(int $registrationId, ?array $reg = null): bool {
        $reg = $reg ?? $this->getById($registrationId);
        if (!$reg || $reg['payment_plan'] !== 'monthly' || empty($reg['reviewed_at'])) {
            return false;
        }

        $paymentModel = new PaymentModel($this->db);
        $totalPaid = $paymentModel->getTotalApproved($registrationId);
        $monthlyFee = student_monthly_fee($reg);
        $monthsCovered = $monthlyFee > 0 ? (int) floor($totalPaid / $monthlyFee) : 0;

        $coveredThrough = (new \DateTime($reg['reviewed_at']))->modify("+{$monthsCovered} months");
        $current = $coveredThrough >= new \DateTime('today');

        if ($current) {
            if (!empty($reg['portal_locked']) && ($reg['fee_coverage_locked_reason'] ?? null) === 'arrears') {
                $this->unlockPortal($registrationId);
            }
            return false;
        }

        if (!empty($reg['portal_locked'])) {
            return false;
        }
        $this->lockPortal($registrationId, 'arrears');
        return true;
    }

    public function initializeOnApproval(int $registrationId, string $paymentPlan): void {
        $stmt = $this->db->prepare(
            "UPDATE registrations SET installments_paid = 1 WHERE id = :id"
        );
        $stmt->execute([':id' => $registrationId]);
        $this->setNextPaymentDue($registrationId, $paymentPlan);
    }
}
