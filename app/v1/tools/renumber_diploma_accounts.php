<?php
// app/v1/tools/renumber_diploma_accounts.php — CLI, one-off.
//
// Renumbers every approved diploma student's registration number to the new DD{ABBR}/{account}/{year}
// format, where {account} is a lifetime Paybill account number (001, 002, 003, ...) assigned oldest
// enrolled first, in one shared sequence across every diploma course. The year suffix is kept exactly as
// it already was on each student's existing number (frozen, never recalculated again). Usernames are
// updated to match. After renumbering, each student is SMS'd their new account number and told to pay
// their course fees via Paybill using it.
//
// Run with --dry-run first to see every change with nothing written. Then run for real:
//   php app/v1/tools/renumber_diploma_accounts.php --dry-run
//   php app/v1/tools/renumber_diploma_accounts.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../helpers/registration_number.php';
require_once __DIR__ . '/../helpers/course_duration.php';
require_once __DIR__ . '/../services/SmsService.php';

$dryRun = in_array('--dry-run', $argv, true);
$pdo = \Models\Connection::getInstance()->getConnection();
$shortcode = (string) (require __DIR__ . '/../config/mpesa_c2b.php')['shortcode'];

$rows = $pdo->query(
    "SELECT r.id, r.user_id, r.full_name, r.phone, r.registration_no, r.created_at, c.qualification, c.duration_months,
            c.weeks_of_study, c.days_of_study, c.hours_of_study, c.abbreviation
     FROM registrations r JOIN courses c ON c.id = r.course_id
     WHERE r.status = 'approved' AND r.registration_no IS NOT NULL AND r.registration_no != '' AND r.registration_no NOT LIKE 'PREVIEW-%'
     ORDER BY r.created_at ASC, r.id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$account = 0;
$changed = 0;
$sms = new SmsService();
$plan = []; // rows that actually need a change, computed first so we can stage them collision-free

foreach ($rows as $row) {
    if (course_qualification($row) !== 'diploma') {
        continue;
    }
    $account++;
    $old = (string) $row['registration_no'];
    $year = preg_match('/\/(\d{2})$/', $old, $ym) ? $ym[1] : date('y');
    $abbr = strtoupper((string) $row['abbreviation']);
    $new = sprintf('DD%s/%03d/%s', $abbr, $account, $year);

    if ($new === $old) {
        echo "#{$account}  {$old}  (unchanged)\n";
        continue;
    }

    echo "#{$account}  {$old}  ->  {$new}  (reg id {$row['id']})\n";
    $plan[] = ['row' => $row, 'old' => $old, 'new' => $new, 'account' => $account];
}

if (!$dryRun && $plan) {
    // Two passes: new numbers can collide with OLD numbers still held by a row further down the list
    // (e.g. new #4 "DDDS/004/26" was old #5's number), so every row is first parked on a unique
    // placeholder, then all moved to their final number — nothing is ever briefly duplicated.
    foreach ($plan as $p) {
        $pdo->prepare('UPDATE registrations SET registration_no = ? WHERE id = ?')
            ->execute(['__RENUM__' . $p['row']['id'], $p['row']['id']]);
    }
    foreach ($plan as $p) {
        $row = $p['row'];
        $old = $p['old'];
        $new = $p['new'];
        $account = $p['account'];

        $pdo->prepare('UPDATE registrations SET registration_no = ? WHERE id = ?')->execute([$new, $row['id']]);
        if (!empty($row['user_id'])) {
            $pdo->prepare('UPDATE users SET username = ? WHERE id = ? AND username = ?')->execute([$new, $row['user_id'], $old]);
        }
        $changed++;

        $phone = (string) ($row['phone'] ?? '');
        if ($phone !== '') {
            $sms->send(
                $phone,
                'Dazu Training Institute: your diploma account number is now ' . sprintf('%03d', $account) . ' (Registration No: ' . $new
                . '). Pay your course fees via M-Pesa Paybill ' . $shortcode . ', Account Number ' . sprintf('%03d', $account) . '. Keep this number — it is unique to you.'
            );
        }
    }
}

echo $dryRun
    ? "\nDry run only — nothing was written. {$account} diploma registrations would be renumbered.\n"
    : "\nDone. {$changed} of {$account} diploma registrations renumbered and notified by SMS.\n";
