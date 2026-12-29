<?php
// Sequential student IDs: DCH/050/26 (certificate) or DSH/052/26 (short skills) — one shared, year-reset sequence.
// Diploma is different: DDH/208/26 — the middle number is a lifetime account number (never reset, never reused;
// it's also the Paybill account number diploma students pay with) assigned from its own never-resetting sequence.
require_once __DIR__ . '/course_duration.php';

if (!function_exists('registration_number_lock')) {
    function registration_number_lock(\PDO $pdo): bool
    {
        try {
            return (int) $pdo->query("SELECT GET_LOCK('dazu_registration_no', 15)")->fetchColumn() === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('registration_number_unlock')) {
    function registration_number_unlock(\PDO $pdo): void
    {
        try {
            $pdo->query("SELECT RELEASE_LOCK('dazu_registration_no')");
        } catch (\Throwable $e) {
            // released when the connection closes
        }
    }
}

if (!function_exists('registration_number_letter')) {
    /** 2-letter registration-number prefix for a qualification bucket: DD diploma, DC certificate, DS short skills. */
    function registration_number_letter(string $qualification): string
    {
        return $qualification === 'diploma' ? 'DD' : ($qualification === 'short_course' ? 'DS' : 'DC');
    }
}

if (!function_exists('registration_number_diploma_account_next')) {
    /** Next lifetime diploma account number (never resets, never reused) — also the Paybill account number. */
    function registration_number_diploma_account_next(\PDO $pdo): int
    {
        $max = 0;
        $stmt = $pdo->query("SELECT registration_no FROM registrations WHERE registration_no REGEXP '^DD[A-Z]+/[0-9]+/[0-9]{2}$'");
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $no) {
            if (preg_match('/^DD[A-Z]+\/(\d+)\/\d{2}$/', (string) $no, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        return $max + 1;
    }
}

if (!function_exists('registration_number_diploma_account')) {
    /** The bare lifetime account number out of a diploma registration number (e.g. "208" from "DDH/208/26"), or null if it isn't one. */
    function registration_number_diploma_account(string $regNo): ?string
    {
        return preg_match('/^DD[A-Z]+\/(\d+)\/\d{2}$/', $regNo, $m) ? $m[1] : null;
    }
}

if (!function_exists('registration_number_next')) {
    /**
     * Next institute registration number. The prefix follows the course. Certificate/short-skills: a shared
     * sequence that resets each year, first number 050. Diploma: DD{ABBR}/{account}/{year} — the account
     * number is a lifetime sequence that never resets (see registration_number_diploma_account_next()).
     * Callers must hold registration_number_lock() until the number is saved.
     */
    function registration_number_next(\PDO $pdo, ?int $courseId = null): string
    {
        $prefix = 'DH';
        $isDiploma = false;
        if ($courseId) {
            $st = $pdo->prepare('SELECT * FROM courses WHERE id = ?');
            $st->execute([$courseId]);
            if ($course = $st->fetch()) {
                $qualification = course_qualification($course);
                $isDiploma = $qualification === 'diploma';
                $prefix = registration_number_letter($qualification) . strtoupper($course['abbreviation']);
            }
        }
        $year = date('y');
        if ($isDiploma) {
            return sprintf('%s/%03d/%s', $prefix, registration_number_diploma_account_next($pdo), $year);
        }
        $max = 49;
        $stmt = $pdo->query(
            "SELECT registration_no FROM registrations
             WHERE registration_no IS NOT NULL AND registration_no != ''"
        );
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $no) {
            if (preg_match('/^[A-Z]+\/?(\d+)\/(\d{2})$/', (string) $no, $m) && $m[2] === $year) {
                $max = max($max, (int) $m[1]);
            }
        }
        return sprintf('%s/%03d/%s', $prefix, max(50, $max + 1), $year);
    }
}

if (!function_exists('registration_number_claim')) {
    /** Lock, allocate, and leave the lock held. Pair with registration_number_unlock(). */
    function registration_number_claim(\PDO $pdo, ?int $courseId = null): string
    {
        registration_number_lock($pdo);
        return registration_number_next($pdo, $courseId);
    }
}


if (!function_exists('registration_number_resync')) {
    /**
     * Make the letter in registration numbers match the course: DCH (certificate), DSH (short skills), or
     * DDH/{account} (diploma — the account number is kept exactly as it was, never reallocated here). Limited
     * to one course or one registration when given, otherwise every registration. The sign-in username
     * follows the number. Returns how many changed.
     */
    function registration_number_resync(\PDO $pdo, ?int $courseId = null, ?int $registrationId = null): int
    {
        $sql = "SELECT r.id AS reg_id, r.user_id AS reg_user_id, r.registration_no AS reg_no, c.* FROM registrations r JOIN courses c ON c.id = r.course_id
                WHERE r.registration_no REGEXP '^[A-Z]+/?[0-9]+/[0-9]{2}$'";
        $args = [];
        if ($courseId !== null) { $sql .= ' AND r.course_id = ?'; $args[] = $courseId; }
        if ($registrationId !== null) { $sql .= ' AND r.id = ?'; $args[] = $registrationId; }
        $st = $pdo->prepare($sql);
        $st->execute($args);
        $changed = 0;
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $old = (string) $row['reg_no'];
            if (!preg_match('/^[A-Z]+\/?([0-9]+)\/([0-9]{2})$/', $old, $m)) {
                continue;
            }
            $qualification = course_qualification($row);
            $letter = registration_number_letter($qualification);
            $abbr = strtoupper($row['abbreviation']);
            $new = sprintf('%s%s/%s/%s', $letter, $abbr, $m[1], $m[2]);
            if ($new === $old) {
                continue;
            }
            try {
                $pdo->prepare('UPDATE registrations SET registration_no = ? WHERE id = ?')->execute([$new, $row['reg_id']]);
                if (!empty($row['reg_user_id'])) {
                    $pdo->prepare('UPDATE users SET username = ? WHERE id = ? AND username = ?')->execute([$new, $row['reg_user_id'], $old]);
                }
                $changed++;
            } catch (\Throwable $e) {
                error_log('[registration_number_resync] ' . $e->getMessage());
            }
        }
        return $changed;
    }
}
