<?php
// app/v1/services/StaffIdGeneric.php — Secretary and Superadmin staff ID cards, the same idea as Tutor IDs
// (TutorIdService.php / StaffIdService.php) but generalized over a "kind" ('secretary' | 'superadmin') instead
// of one hardcoded table, so the two new kinds don't need their own copy of this logic. Reuses the SAME photo
// (the person's existing profile photo, idc_student_photo_file()) and the SAME card renderer (helpers/id_card_pdf.php)
// tutors already use — nothing here changes how a tutor's own ID card works.
require_once __DIR__ . '/StaffIdService.php';
require_once __DIR__ . '/../helpers/uploads.php';
require_once __DIR__ . '/../helpers/profile_photo.php';
require_once __DIR__ . '/../helpers/user_photo.php';

if (!function_exists('sid_kinds')) {

    define('SID_KINDS', [
        'secretary'  => ['table' => 'secretaries', 'role' => 'Secretary', 'prefix' => 'SEC'],
        'superadmin' => ['table' => 'superadmin_staff_ids', 'role' => 'Director', 'prefix' => 'DIR'],
    ]);

    function sid_installed(PDO $db, string $kind): bool
    {
        $table = SID_KINDS[$kind]['table'] ?? null;
        if (!$table) return false;
        try { $db->query("SELECT display_name, display_role, card_email, signature_path, id_status, id_qr_hash, valid_until FROM {$table} LIMIT 0"); return true; }
        catch (Throwable $e) { return false; }
    }

    /** The person's row (their table, joined to users/profile), or null. For 'superadmin' a row is created the first time. */
    function sid_person(PDO $db, string $kind, int $userId): ?array
    {
        $k = SID_KINDS[$kind] ?? null;
        if (!$k || $userId <= 0) return null;
        $table = $k['table'];
        $nameSql = "COALESCE(NULLIF(TRIM(CONCAT(COALESCE(up.first_name,''), ' ', COALESCE(up.last_name,''))), ''), u.username)";
        $fetch = function () use ($db, $table, $userId, $nameSql): ?array {
            $st = $db->prepare("SELECT s.*, u.email, u.is_active AS user_active, $nameSql AS full_name
                                 FROM {$table} s JOIN users u ON u.id = s.user_id LEFT JOIN user_profiles up ON up.user_id = u.id WHERE s.user_id = ?");
            $st->execute([$userId]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: null;
        };
        $t = $fetch();
        if (!$t && $kind === 'superadmin') {
            try { $db->prepare('INSERT IGNORE INTO superadmin_staff_ids (user_id, display_role) VALUES (?, ?)')->execute([$userId, $k['role']]); } catch (Throwable $e) { return null; }
            $t = $fetch();
        }
        if ($t) $t['_kind'] = $kind;
        return $t;
    }

    function sid_name(array $t): string { return trim((string) ($t['display_name'] ?? '')) ?: (string) ($t['full_name'] ?? ''); }
    function sid_role(array $t, string $kind): string { return trim((string) ($t['display_role'] ?? '')) ?: (SID_KINDS[$kind]['role'] ?? 'Staff'); }

    /** A tutor's edit "downgrades" sent_to_print/printed back to preview_ready; the same courtesy here. */
    function sid_id_status(array $t): string
    {
        $s = (string) ($t['id_status'] ?? 'not_created');
        if (!empty($t['edited_by_person']) && in_array($s, ['sent_to_print', 'printed'], true)) return 'preview_ready';
        return $s;
    }

    /** Next free ID number for this kind, e.g. DTI/SEC/001/26. */
    function sid_next_no(PDO $db, string $kind, array $t): string
    {
        $k = SID_KINDS[$kind]; $table = $k['table'];
        $st = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE id <= ?");
        $st->execute([(int) $t['id']]);
        $n = max(1, (int) $st->fetchColumn());
        $yy = date('y');
        $taken = $db->prepare("SELECT 1 FROM {$table} WHERE staff_no = ? AND id <> ?");
        for ($i = 0; $i < 1000; $i++, $n++) {
            $no = sprintf('DTI/%s/%03d/%s', $k['prefix'], $n, $yy);
            $taken->execute([$no, (int) $t['id']]);
            if (!$taken->fetchColumn()) return $no;
        }
        return sprintf('DTI/%s/%03d/%s', $k['prefix'], (int) $t['id'], $yy);
    }

    /** Give this person a staff number and QR hash the first time their card is opened, so it is never blank. */
    function sid_issue(PDO $db, string $kind, array $t): array
    {
        $table = SID_KINDS[$kind]['table'];
        if (!empty($t['staff_no']) && !empty($t['id_qr_hash'])) return $t;
        $no = $t['staff_no'] ?: sid_next_no($db, $kind, $t);
        $hash = $t['id_qr_hash'] ?: bin2hex(random_bytes(16));
        $db->prepare("UPDATE {$table} SET staff_no = COALESCE(staff_no, ?), id_qr_hash = COALESCE(id_qr_hash, ?), valid_until = COALESCE(valid_until, ?) WHERE id = ?")
           ->execute([$no, $hash, (int) date('Y') + 1, (int) $t['id']]);
        return sid_person($db, $kind, (int) $t['user_id']);
    }

    /** The array helpers/id_card_pdf.php draws, same shape as a tutor's staff_card(). */
    function sid_card(PDO $db, array $t, string $kind): array
    {
        $hash = (string) ($t['id_qr_hash'] ?? '');
        return [
            // Staff cards (_kind 'staff') are actually drawn by tutor_card_pdf.php (idc_pdf_bytes() routes
            // there), not by the generic front/back HTML in this file — it needs '_verify_url' for the QR
            // on the front and '_director'/'_settings'/'_work_email' for the back; without them the QR slot
            // and the back's director/contact details are silently left blank, same as a tutor's own card.
            '_kind' => 'staff', '_heading' => 'STAFF ID',
            'snapshot_name' => sid_name($t), 'snapshot_course' => sid_role($t, $kind),
            'snapshot_reg_no' => (string) ($t['staff_no'] ?? ''), 'valid_until' => (int) ($t['valid_until'] ?? 0) ?: (int) date('Y') + 1,
            'qr_hash' => $hash, '_verify_url' => $hash ? idc_verify_url($hash) : '',
            '_work_email' => trim((string) ($t['card_email'] ?? '')) ?: (string) ($t['email'] ?? ''),
            '_director' => dsig_active($db), '_settings' => idset_all($db),
            '_photo_file' => idc_student_photo_file($db, (int) $t['user_id']), '_signature_file' => sig_abs($t['signature_path'] ?? null),
        ];
    }

    /** Update the printed name / role / email. $bySelf marks it as edited by the person themself, not the office. */
    function sid_update_display(PDO $db, array $t, string $kind, string $name, string $role, string $email, bool $bySelf): array
    {
        $table = SID_KINDS[$kind]['table'];
        $name = trim(preg_replace('/\s+/u', ' ', $name)); $role = trim(preg_replace('/\s+/u', ' ', $role)); $email = trim($email);
        if (mb_strlen($name) > 150) return ['ok' => false, 'error' => 'The name is too long.'];
        if (mb_strlen($role) > 120) return ['ok' => false, 'error' => 'The title is too long.'];
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Enter a valid email, or leave it blank.'];
        $db->prepare("UPDATE {$table} SET display_name = ?, display_role = ?, card_email = ?" . ($bySelf ? ', edited_by_person = 1' : '') . ' WHERE id = ?')
           ->execute([$name ?: null, $role ?: null, $email ?: null, (int) $t['id']]);
        return ['ok' => true];
    }

    /** Admin only: the ID number and the year it expires. */
    function sid_set_staff_no(PDO $db, array $t, string $kind, string $no): array
    {
        $no = strtoupper(trim($no));
        if ($no !== '' && !preg_match('#^[A-Z0-9/\-]{2,30}$#', $no)) return ['ok' => false, 'error' => 'The ID number may only use letters, numbers, / and -.'];
        $db->prepare('UPDATE ' . SID_KINDS[$kind]['table'] . ' SET staff_no = ? WHERE id = ?')->execute([$no ?: null, (int) $t['id']]);
        return ['ok' => true];
    }

    function sid_set_valid_until(PDO $db, array $t, string $kind, int $year): array
    {
        if ($year < (int) date('Y') || $year > 2100) return ['ok' => false, 'error' => 'Choose a year from now onward.'];
        $db->prepare('UPDATE ' . SID_KINDS[$kind]['table'] . ' SET valid_until = ? WHERE id = ?')->execute([$year, (int) $t['id']]);
        return ['ok' => true];
    }

    function sid_set_id_status(PDO $db, array $t, string $kind, string $status): array
    {
        if (!in_array($status, ['not_created', 'preview_ready', 'sent_to_print', 'printed'], true)) return ['ok' => false, 'error' => 'Unknown status.'];
        $db->prepare('UPDATE ' . SID_KINDS[$kind]['table'] . ' SET id_status = ?, edited_by_person = 0 WHERE id = ?')->execute([$status, (int) $t['id']]);
        return ['ok' => true];
    }

    /** Save an uploaded signature (same checks/cleanup as a tutor's), and mark the card ready to print. */
    /**
     * The passport photo: same photo every avatar on the site already uses (user_profiles.profile_photo_path),
     * via the same generic upload the superadmin's own profile page already offers (profile_photo.php's pp_upload()) —
     * so the ID card, the portal avatar and (for secretary) the office's own view of her all show the same picture.
     * Marks the card ready to print and gives it a staff number / QR code the first time, same as a tutor's upload.
     */
    function sid_save_photo(PDO $db, array $t, string $kind, array $file): array
    {
        $r = pp_upload($db, (int) $t['user_id'], $file);
        if ($r[0] !== 'success') return ['ok' => false, 'error' => $r[1]];
        $table = SID_KINDS[$kind]['table'];
        $db->prepare("UPDATE {$table} SET edited_by_person = 1, id_status = IF(id_status = 'not_created', 'preview_ready', id_status) WHERE id = ?")->execute([(int) $t['id']]);
        sid_issue($db, $kind, sid_person($db, $kind, (int) $t['user_id']));
        return ['ok' => true];
    }

    function sid_save_signature(PDO $db, array $t, string $kind, array $file, bool $bySelf): array
    {
        $table = SID_KINDS[$kind]['table'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['ok' => false, 'error' => 'The file did not upload. Please try again.'];
        if (!defined('UPLOAD_TEST_MODE') && !is_uploaded_file($file['tmp_name'])) return ['ok' => false, 'error' => 'Security check failed on the uploaded file.'];
        $dir = public_path('uploads/signatures');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return ['ok' => false, 'error' => 'The signatures folder could not be created.'];
        $up = upload_image($file, $dir, 'uploads/signatures', ['jpg', 'jpeg', 'png', 'webp'], 5 * 1024 * 1024);
        if (!$up['ok']) return ['ok' => false, 'error' => $up['error'] ?? 'Upload failed.'];
        $old = $t['signature_path'] ?? null;
        $db->prepare("UPDATE {$table} SET signature_path = ?, signature_status = 'ok'" . ($bySelf ? ', edited_by_person = 1' : '')
                   . ", id_status = IF(id_status = 'not_created', 'preview_ready', id_status) WHERE id = ?")
           ->execute([ltrim((string) $up['path'], '/'), (int) $t['id']]);
        if ($old) { $abs = public_path(ltrim((string) $old, '/')); if (is_file($abs)) @unlink($abs); }
        return ['ok' => true];
    }

    /** The one dispatcher for every POST from components/staff_id/panel.php. */
    function sid_handle_post(PDO $db, array $t, string $kind, bool $admin): array
    {
        $t = sid_issue($db, $kind, $t);
        $do = (string) ($_POST['sid_action'] ?? '');
        switch ($do) {
            case 'display':
                $r = sid_update_display($db, $t, $kind, (string) ($_POST['display_name'] ?? ''), (string) ($_POST['display_role'] ?? ''), (string) ($_POST['card_email'] ?? ''), !$admin);
                return [$r['ok'] ? 'success' : 'error', $r['ok'] ? 'Saved.' : $r['error']];
            case 'photo':
                $r = sid_save_photo($db, $t, $kind, $_FILES['photo'] ?? []);
                return [$r['ok'] ? 'success' : 'error', $r['ok'] ? 'Photo saved — it is on the ID card now.' : $r['error']];
            case 'signature':
                $r = sid_save_signature($db, $t, $kind, $_FILES['signature'] ?? [], !$admin);
                return [$r['ok'] ? 'success' : 'error', $r['ok'] ? 'Signature saved.' : $r['error']];
            case 'staff_no':
                if (!$admin) return ['error', 'Only the office can change the ID number.'];
                $r = sid_set_staff_no($db, $t, $kind, (string) ($_POST['staff_no'] ?? ''));
                return [$r['ok'] ? 'success' : 'error', $r['ok'] ? 'ID number saved.' : $r['error']];
            case 'valid_until':
                if (!$admin) return ['error', 'Only the office can change this.'];
                $r = sid_set_valid_until($db, $t, $kind, (int) ($_POST['valid_until'] ?? 0));
                return [$r['ok'] ? 'success' : 'error', $r['ok'] ? 'Saved.' : $r['error']];
            case 'id_status':
                if (!$admin) return ['error', 'Only the office can change this.'];
                $r = sid_set_id_status($db, $t, $kind, (string) ($_POST['status'] ?? ''));
                return [$r['ok'] ? 'success' : 'error', $r['ok'] ? 'Status updated.' : $r['error']];
            default:
                return ['error', 'Unknown action.'];
        }
    }

    function sid_list(PDO $db, string $kind): array
    {
        $k = SID_KINDS[$kind] ?? null;
        if (!$k) return [];
        $nameSql = "COALESCE(NULLIF(TRIM(CONCAT(COALESCE(up.first_name,''), ' ', COALESCE(up.last_name,''))), ''), u.username)";
        try {
            return $db->query("SELECT s.*, u.email, u.is_active AS user_active, $nameSql AS full_name
                                FROM {$k['table']} s JOIN users u ON u.id = s.user_id LEFT JOIN user_profiles up ON up.user_id = u.id
                                ORDER BY s.staff_no IS NULL, s.staff_no, full_name")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { return []; }
    }
}
