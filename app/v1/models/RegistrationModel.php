<?php
// app/models/RegistrationModel.php
namespace Models;

class RegistrationModel {
    private $db;

    public function __construct($pdo) {
        $this->db = $pdo;
    }

    /** Online students have no registration fee. Physical students pay KSh 1,000. */
    public const REG_FEE_ONLINE   = 0;
    public const REG_FEE_PHYSICAL = 1000;

    /**
     * Pure calculation, no DB access — keep this trustworthy in isolation.
     * Splits $courseFee into $installmentCount parts; every part is equal except
     * the last, which absorbs whatever the division didn't divide evenly.
     *
     * @return array{count:int, amount:float, last_amount:float}
     */
    public static function calculateInstallments(float $courseFee, string $plan, int $durationMonths): array {
        switch ($plan) {
            case 'monthly':
                $count = max(1, $durationMonths);
                break;
            case '3months':
                $count = 3;
                break;
            case 'full':
                $count = 1;
                break;
            default:
                $count = 1;
        }

        // Work in cents to avoid float rounding drift, then convert back.
        $totalCents = (int) round($courseFee * 100);
        $baseCents  = intdiv($totalCents, $count);
        $remainder  = $totalCents - ($baseCents * $count);

        $amount     = $baseCents / 100;
        $lastAmount = ($baseCents + $remainder) / 100;

        return ['count' => $count, 'amount' => $amount, 'last_amount' => $lastAmount];
    }

    public static function registrationFeeFor(string $studyMode): int {
        if ($studyMode !== 'physical') return self::REG_FEE_ONLINE;   // online stays waived
        try {
            require_once __DIR__ . '/SettingModel.php';
            $v = (new \SettingModel(Connection::getInstance()->getConnection()))->get('registration_fee_amount');
            return $v !== null && $v !== '' ? max(0, (int) $v) : 1500;
        } catch (\Throwable $e) {
            return 1500;
        }
    }

    /** Re-splits this registration's existing course_fee over a new number of months.
     *  Only valid for payment_plan = 'monthly'. Never touches course_fee itself —
     *  the total a student owes stays identical, only the monthly amount changes. */
    public function updateDuration(int $registrationId, int $months): array {
        $months = max(1, $months);
        $st = $this->db->prepare("SELECT course_fee, payment_plan FROM registrations WHERE id = ?");
        $st->execute([$registrationId]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) return ['ok' => false, 'error' => 'Registration not found.'];
        if ($row['payment_plan'] !== 'monthly') return ['ok' => false, 'error' => 'Custom duration only applies to the monthly payment plan.'];
        $calc = self::calculateInstallments((float) $row['course_fee'], 'monthly', $months);
        $this->db->prepare("UPDATE registrations SET installment_count = ?, installment_amount = ? WHERE id = ?")
            ->execute([$calc['count'], $calc['amount'], $registrationId]);
        return ['ok' => true, 'count' => $calc['count'], 'amount' => $calc['amount']];
    }

    /**
     * Checks for a prior APPROVED registration with the same email or phone.
     * This only sets a flag for the admin to review — it never waives a fee on its own.
     */
    public function findPossibleReturningStudent(string $email, string $phone): ?array {
        $stmt = $this->db->prepare(
            "SELECT id, full_name, registration_no, email, phone FROM registrations
             WHERE status = 'approved' AND (email = :email OR phone = :phone)
             ORDER BY created_at DESC LIMIT 1"
        );
        $stmt->execute([':email' => $email, ':phone' => $phone]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array{ok:bool, error?:string, id?:int}
     */
    public function submit(array $data, CourseModel $courseModel): array {
        $course = $courseModel->getById((int) $data['course_id']);
        if (!CourseModel::isShareable($course)) {
            return ['ok' => false, 'error' => 'Selected course is not available.'];
        }
        $isFree = !empty($course['is_free']);

        $fullName = trim((string) ($data['full_name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $phone = trim((string) ($data['phone'] ?? ''));
        if ($phone === '') {
            $phone = 'N/A';
        }
        $secondaryPhone = trim((string) ($data['secondary_phone'] ?? '')) ?: null;
        $studyMode = $data['study_mode'] ?? 'online';
        $paymentPlan = $data['payment_plan'] ?? 'monthly';
        if (!in_array($paymentPlan, ['monthly', '3months', 'full'], true)) {
            $paymentPlan = 'monthly';
        }
        $idDoc = trim((string) ($data['id_document_path'] ?? ''));
        if ($idDoc === '') {
            $idDoc = 'public/enrolment';
        }
        $paymentRef = trim((string) ($data['payment_reference'] ?? ''));
        if ($paymentRef === '') {
            $paymentRef = 'Public enrolment — payment to follow';
        }

        if ($fullName === '' || $email === '' || $phone === '' || $phone === 'N/A') {
            return ['ok' => false, 'error' => 'Name, email and primary phone are required.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'A valid email address is required.'];
        }
        if (!in_array($studyMode, ['physical', 'online'], true)) {
            return ['ok' => false, 'error' => 'Choose online or physical classes.'];
        }

        require_once __DIR__ . '/../helpers/course_fee_structure.php';
        require_once __DIR__ . '/../helpers/registration_number.php';
        $courseFee = course_fee_for_mode($course, $studyMode);
        $installments = self::calculateInstallments($courseFee, $paymentPlan, (int) $course['duration_months']);
        $regFee = self::registrationFeeFor($studyMode);
        $returning = $phone === 'N/A' ? null : $this->findPossibleReturningStudent($email, $phone);
        $referralNo = !empty($data['referral_registration_no']) ? trim($data['referral_registration_no']) : null;
        $locked = registration_number_lock($this->db);
        $newId = 0;
        $regNo = registration_number_next($this->db, (int) $course['id']);

        $params = [
            ':reg_no'             => $regNo,
            ':full_name'          => $fullName,
            ':email'              => $email,
            ':phone'              => $phone,
            ':secondary_phone'    => $secondaryPhone,
            ':course_id'          => $course['id'],
            ':study_mode'         => $studyMode,
            ':id_document_path'   => $idDoc,
            ':registration_fee'   => $regFee,
            ':course_fee'         => $courseFee,
            ':payment_plan'       => $paymentPlan,
            ':installment_count'  => $installments['count'],
            ':installment_amount' => $installments['amount'],
            ':payment_reference'  => $paymentRef,
            ':free_course_reason' => $isFree ? trim((string) ($data['free_course_reason'] ?? '')) ?: null : null,
            ':returning'          => $returning ? 1 : 0,
        ];

        try {
            $sql = "INSERT INTO registrations
                    (registration_no, full_name, email, phone, secondary_phone, course_id, study_mode, id_document_path,
                     registration_fee, course_fee, payment_plan, installment_count, installment_amount,
                     payment_reference, free_course_reason, referral_registration_no, possible_returning_student)
                    VALUES
                    (:reg_no, :full_name, :email, :phone, :secondary_phone, :course_id, :study_mode, :id_document_path,
                     :registration_fee, :course_fee, :payment_plan, :installment_count, :installment_amount,
                     :payment_reference, :free_course_reason, :referral, :returning)";
            $params[':referral'] = $referralNo;
            $this->db->prepare($sql)->execute($params);
            $newId = (int) $this->db->lastInsertId();   // before RELEASE_LOCK below, which resets it to 0
        } catch (\PDOException $e) {
            $missingReason = stripos($e->getMessage(), 'free_course_reason') !== false;
            if ($missingReason) {
                unset($params[':free_course_reason']);
                $sql = "INSERT INTO registrations
                        (registration_no, full_name, email, phone, secondary_phone, course_id, study_mode, id_document_path,
                         registration_fee, course_fee, payment_plan, installment_count, installment_amount,
                         payment_reference, referral_registration_no, possible_returning_student)
                        VALUES
                        (:reg_no, :full_name, :email, :phone, :secondary_phone, :course_id, :study_mode, :id_document_path,
                         :registration_fee, :course_fee, :payment_plan, :installment_count, :installment_amount,
                         :payment_reference, :referral, :returning)";
                $this->db->prepare($sql)->execute($params);
            $newId = (int) $this->db->lastInsertId();   // before RELEASE_LOCK below, which resets it to 0
            } elseif ($referralNo !== null && str_contains($e->getMessage(), 'referral_registration_no')) {
                unset($params[':referral']);
                $sql = "INSERT INTO registrations
                        (registration_no, full_name, email, phone, secondary_phone, course_id, study_mode, id_document_path,
                         registration_fee, course_fee, payment_plan, installment_count, installment_amount,
                         payment_reference, free_course_reason, possible_returning_student)
                        VALUES
                        (:reg_no, :full_name, :email, :phone, :secondary_phone, :course_id, :study_mode, :id_document_path,
                         :registration_fee, :course_fee, :payment_plan, :installment_count, :installment_amount,
                         :payment_reference, :free_course_reason, :returning)";
                $this->db->prepare($sql)->execute($params);
            $newId = (int) $this->db->lastInsertId();   // before RELEASE_LOCK below, which resets it to 0
            } else {
                throw $e;
            }
        } finally {
            if ($locked) {
                registration_number_unlock($this->db);
            }
        }

        return ['ok' => true, 'id' => $newId, 'registration_no' => $regNo];
    }

    /**
     * Admin edit of a student's core contact details. Keeps the linked users.email
     * (used to log in) in step when the registration is already approved.
     * @return array{ok:bool, error?:string}
     */
    public function updateContact(int $id, string $fullName, string $email, string $phone, string $secondaryPhone = ''): array {
        $reg = $this->getById($id);
        if (!$reg) {
            return ['ok' => false, 'error' => 'Registration not found.'];
        }
        $fullName = trim($fullName);
        $email = trim($email);
        $phone = trim($phone);
        $secondaryPhone = trim($secondaryPhone) ?: null;
        if ($fullName === '' || $email === '' || $phone === '') {
            return ['ok' => false, 'error' => 'Name, email and phone are all required.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Enter a valid email address.'];
        }

        try {
            $this->db->beginTransaction();
            $this->db->prepare(
                'UPDATE registrations SET full_name = :name, email = :email, phone = :phone, secondary_phone = :secondary_phone WHERE id = :id'
            )->execute([':name' => $fullName, ':email' => $email, ':phone' => $phone, ':secondary_phone' => $secondaryPhone, ':id' => $id]);

            if (!empty($reg['user_id'])) {
                $this->db->prepare('UPDATE users SET email = :email WHERE id = :uid')
                    ->execute([':email' => $email, ':uid' => (int) $reg['user_id']]);
            }

            $this->db->prepare('UPDATE sms_students SET name = :name, email = :email, phone = :phone WHERE registration_id = :rid')
                ->execute([':name' => $fullName, ':email' => $email, ':phone' => $phone, ':rid' => $id]);


            $this->db->commit();
            return ['ok' => true];
        } catch (\PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ((int) $e->errorInfo[1] === 1062 || $e->getCode() === '23505') {
                return ['ok' => false, 'error' => 'That email is already in use by another account.'];
            }
            error_log('[RegistrationModel::updateContact] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Could not update details.'];
        }
    }

    public function getById(int $id): ?array {
        try {
            $stmt = $this->db->prepare(
                "SELECT r.*, c.title AS course_title, c.abbreviation, c.duration_months, c.is_free
                 FROM registrations r JOIN courses c ON r.course_id = c.id WHERE r.id = :id"
            );
            $stmt->execute([':id' => $id]);
        } catch (\PDOException $e) {
            // DB not yet migrated (missing courses.is_free) — fall back rather than fatal,
            // run app/v1/databases/migrations/033_course_requirements_and_free_flag.sql to fix.
            $stmt = $this->db->prepare(
                "SELECT r.*, c.title AS course_title, c.abbreviation, c.duration_months
                 FROM registrations r JOIN courses c ON r.course_id = c.id WHERE r.id = :id"
            );
            $stmt->execute([':id' => $id]);
        }
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Permanently remove a registration. Deletes linked student user account if approved.
     */
    public function delete(int $id): array {
        $reg = $this->getById($id);
        if (!$reg) {
            return ['ok' => false, 'error' => 'Registration not found.'];
        }

        $userId = !empty($reg['user_id']) ? (int) $reg['user_id'] : null;

        try {
            $this->db->beginTransaction();

            $this->db->prepare('DELETE FROM registrations WHERE id = :id')->execute([':id' => $id]);

            if ($userId) {
                $this->db->prepare('DELETE FROM users WHERE id = :uid')->execute([':uid' => $userId]);
            }

            $this->db->commit();
            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('[RegistrationModel::delete] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Could not delete registration: ' . $e->getMessage()];
        }
    }

    public function listByStatus(string $status): array {
        $stmt = $this->db->prepare(
            "SELECT r.*, c.title AS course_title, c.abbreviation
             FROM registrations r JOIN courses c ON r.course_id = c.id
             WHERE r.status = :status ORDER BY r.created_at DESC"
        );
        $stmt->execute([':status' => $status]);
        return $stmt->fetchAll();
    }
}
