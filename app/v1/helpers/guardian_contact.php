<?php
// app/v1/helpers/guardian_contact.php — the parent/guardian phone & email for a registration (stored in
// sms_students, not registrations). Shared by the admin, superadmin, tutor and student-facing pages so the
// "not the same as the student's own number" rule is enforced identically everywhere it can be edited.

if (!function_exists('guardian_contact_get')) {
    function guardian_contact_get(PDO $pdo, int $registrationId): array {
        $st = $pdo->prepare('SELECT parent_phone, parent_email FROM sms_students WHERE registration_id = :rid LIMIT 1');
        $st->execute([':rid' => $registrationId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: ['parent_phone' => '', 'parent_email' => ''];
    }

    /** Last 9 digits only, so 0712345678, 254712345678 and +254712345678 all compare equal. */
    function guardian_phone_digits(string $phone): string {
        $digits = preg_replace('/\D+/', '', $phone);
        return substr($digits, -9);
    }

    /**
     * Save a student's parent/guardian phone/email, refusing if the phone matches the student's own
     * phone or secondary phone (comparing the last 9 digits, so formatting differences don't slip through).
     * @return array{ok:bool, error?:string}
     */
    function guardian_contact_save(PDO $pdo, array $reg, string $parentPhone, string $parentEmail): array {
        $parentPhone = trim($parentPhone);
        $parentEmail = trim($parentEmail);
        if ($parentPhone !== '') {
            $pd = guardian_phone_digits($parentPhone);
            if ($pd !== '' && ($pd === guardian_phone_digits((string) ($reg['phone'] ?? '')) || $pd === guardian_phone_digits((string) ($reg['secondary_phone'] ?? '')))) {
                return ['ok' => false, 'error' => 'The parent/guardian phone number cannot be the same as the student\'s own phone number.'];
            }
        }
        $registrationId = (int) ($reg['id'] ?? 0);
        $st = $pdo->prepare('SELECT id FROM sms_students WHERE registration_id = :rid LIMIT 1');
        $st->execute([':rid' => $registrationId]);
        $smsId = $st->fetchColumn();
        if ($smsId) {
            $pdo->prepare('UPDATE sms_students SET parent_phone = :pp, parent_email = :pe WHERE id = :sid')
                ->execute([':pp' => $parentPhone ?: null, ':pe' => $parentEmail ?: null, ':sid' => $smsId]);
        } else {
            $pdo->prepare(
                "INSERT INTO sms_students (name, email, phone, course_id, cost, paid, status, user_id, registration_id, parent_phone, parent_email)
                 VALUES (:name, :email, :phone, :course_id, :cost, 0, 'active', :user_id, :rid, :pp, :pe)"
            )->execute([
                ':name' => $reg['full_name'] ?? '', ':email' => $reg['email'] ?? '', ':phone' => $reg['phone'] ?? '',
                ':course_id' => $reg['course_id'] ?? null, ':cost' => $reg['course_fee'] ?? 0, ':user_id' => $reg['user_id'] ?: null,
                ':rid' => $registrationId, ':pp' => $parentPhone ?: null, ':pe' => $parentEmail ?: null,
            ]);
        }
        return ['ok' => true];
    }
}
