<?php
// app/v1/services/FeeReminderService.php
// Monthly "pending school fees" SMS reminder, sent to every approved student who still owes money (and to
// their parent/guardian, when one is on file) — run by app/v1/tools/monthly_fee_reminders.php via cron on
// the 20th of every month. Migration 165 (fee_reminder_log) stops the same student being reminded twice in
// one month, even if the cron fires more than once that day.
require_once __DIR__ . '/../helpers/fee_payment_instructions.php';
require_once __DIR__ . '/../helpers/guardian_contact.php';
require_once __DIR__ . '/SmsService.php';

if (!function_exists('fee_reminders_installed')) {

    function fee_reminders_installed(PDO $db): bool
    {
        static $ok = null;
        if ($ok === null) {
            try { $db->query('SELECT 1 FROM fee_reminder_log LIMIT 0'); $ok = true; } catch (Throwable $e) { $ok = false; }
        }
        return $ok;
    }

    /**
     * One representative, approved registration per student (the most recent one for a portal account;
     * every registration on its own for a student with no portal account), with the student's total
     * outstanding balance across every one of their approved registrations (course fee, less approved
     * payments, registration fee never counted — same formula as cert_student_balance()).
     */
    function fee_reminders_candidates(PDO $db): array
    {
        $rows = $db->query(
            "SELECT r.id, r.user_id, r.full_name, r.phone, r.registration_no, r.course_fee,
                    (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.registration_id = r.id AND p.status = 'approved' AND p.category != 'registration_fee') AS paid,
                    r.created_at
             FROM registrations r WHERE r.status = 'approved' ORDER BY r.user_id, r.created_at DESC, r.id DESC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $byStudent = [];
        foreach ($rows as $row) {
            $key = $row['user_id'] ? 'u' . $row['user_id'] : 'r' . $row['id'];
            if (!isset($byStudent[$key])) {
                $byStudent[$key] = ['reg' => $row, 'fee' => 0.0, 'paid' => 0.0];
            }
            $byStudent[$key]['fee'] += (float) $row['course_fee'];
            $byStudent[$key]['paid'] += (float) $row['paid'];
        }

        $out = [];
        foreach ($byStudent as $s) {
            $balance = max(0.0, $s['fee'] - $s['paid']);
            if ($balance > 0) {
                $out[] = ['reg' => $s['reg'], 'balance' => $balance];
            }
        }
        return $out;
    }

    /**
     * Sends this month's reminder to every student with a balance, skipping anyone already reminded this
     * month. Best-effort throughout: one failed SMS never stops the rest.
     * @param array{dry?:bool, no_send?:bool} $opts
     * @return array{candidates:int, sent_student:int, sent_guardian:int, dupe:int, failed:int, lines:string[]}
     */
    function fee_reminders_run(PDO $db, DateTime $now, array $opts = []): array
    {
        $dry = !empty($opts['dry']);
        $noSend = !empty($opts['no_send']);
        $yearMonth = $now->format('Y-m');
        $r = ['candidates' => 0, 'sent_student' => 0, 'sent_guardian' => 0, 'dupe' => 0, 'failed' => 0, 'lines' => []];

        $already = $db->prepare('SELECT registration_id FROM fee_reminder_log WHERE reminder_month = ?');
        $already->execute([$yearMonth]);
        $alreadyIds = array_flip(array_map('intval', $already->fetchAll(PDO::FETCH_COLUMN)));

        $sms = new SmsService();
        foreach (fee_reminders_candidates($db) as $c) {
            $reg = $c['reg'];
            $r['candidates']++;
            $regId = (int) $reg['id'];
            if (isset($alreadyIds[$regId])) {
                $r['dupe']++;
                continue;
            }

            $line = fee_payment_instructions_line($reg, (float) $c['balance']);
            $message = 'Dear ' . $reg['full_name'] . ', this is a reminder that you have pending school fees. ' . $line;
            $guardianPhone = guardian_contact_get($db, $regId)['parent_phone'] ?? '';

            if (!$dry) {
                if (!$noSend && (string) $reg['phone'] !== '') {
                    $res = $sms->send((string) $reg['phone'], $message);
                    if (!empty($res['ok'])) $r['sent_student']++; else $r['failed']++;
                }
                if (!$noSend && $guardianPhone !== '') {
                    $res = $sms->send($guardianPhone, 'Dear parent/guardian, ' . $reg['full_name'] . ' has pending school fees. ' . $line);
                    if (!empty($res['ok'])) $r['sent_guardian']++; else $r['failed']++;
                }
                $db->prepare('INSERT INTO fee_reminder_log (registration_id, reminder_month, sent_at) VALUES (?, ?, ?)')
                   ->execute([$regId, $yearMonth, $now->format('Y-m-d H:i:s')]);
            }
            $r['lines'][] = $reg['full_name'] . ' (' . $reg['registration_no'] . '): balance KES ' . number_format($c['balance'])
                . ($guardianPhone !== '' ? ', guardian notified' : ', no guardian phone');
        }
        return $r;
    }
}
