<?php
// Sends the monthly "pending school fees" SMS (to the student, and to their parent/guardian when one is on
// file) to every approved student who still owes money. Run it from cron once a day; it only actually sends
// on the 20th of the month (Nairobi time) unless --force is given:
//   0 8 * * * /usr/bin/php /path/to/app/v1/tools/monthly_fee_reminders.php >> /path/to/app/v1/storage/monthly_fee_reminders.log 2>&1
// Options:
//   --now="2026-11-20 08:00"   pretend it is this Nairobi time (testing)
//   --force                    send even if today isn't the 20th
//   --dry-run                  only print who WOULD be reminded; sends nothing and writes nothing
//   --no-send                  test mode: does everything except actually sending the SMS (still logs it as sent)
// Migration 165 (fee_reminder_log) stops the same student being reminded twice in one month.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$o = getopt('', ['now:', 'force', 'dry-run', 'no-send']);
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../models/Connection.php';
require_once __DIR__ . '/../services/FeeReminderService.php';

$dry = isset($o['dry-run']);
$dir = __DIR__ . '/../storage'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
$lock = @fopen($dir . '/monthly_fee_reminders.lock', 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) { echo "Another run is still going.\n"; exit(0); }

$db = \Models\Connection::getInstance()->getConnection();
if (!fee_reminders_installed($db)) { fwrite(STDERR, "Run migration 165 first (Admin > System Updates).\n"); exit(1); }

try {
    $now = isset($o['now']) ? new DateTime((string) $o['now'], new DateTimeZone('Africa/Nairobi')) : new DateTime('now', new DateTimeZone('Africa/Nairobi'));
} catch (Throwable $e) { fwrite(STDERR, "Bad --now value.\n"); exit(1); }

if ((int) $now->format('j') !== 20 && !isset($o['force'])) {
    echo '[' . $now->format('Y-m-d H:i') . ' EAT] Not the 20th — nothing to do (use --force to send anyway).' . "\n";
    exit(0);
}

$r = fee_reminders_run($db, $now, ['dry' => $dry, 'no_send' => isset($o['no-send'])]);
foreach ($r['lines'] as $l) echo $l . "\n";
echo '[' . $now->format('Y-m-d H:i') . ' EAT] ' . ($dry ? 'DRY RUN: ' : '') . $r['candidates'] . ' student(s) owe fees; sent to student ' . $r['sent_student']
   . ', to guardian ' . $r['sent_guardian'] . '; already reminded this month ' . $r['dupe'] . '; failed ' . $r['failed'] . "\n";
