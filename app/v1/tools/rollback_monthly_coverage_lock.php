<?php
// Emergency rollback: undo the 42 bad locks caused by a bug in backfill_monthly_coverage.php (it used a
// flat 20k/30k rate instead of each student's actual course_fee/duration_months). Only unlocks
// registrations this exact run locked (reason = 'arrears'), and only the listed ids, so it can't touch
// anyone locked for an unrelated reason in between. Delete this file after running once.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../models/Connection.php';
require_once __DIR__ . '/../models/StudentModel.php';

$db = \Models\Connection::getInstance()->getConnection();
$students = new \Models\StudentModel($db);

$ids = [15,60,66,69,78,80,82,83,85,86,87,89,90,91,93,98,100,104,109,116,118,125,126,129,131,135,146,160,164,192,195,198,210,253,261,263,264,266,267,268,270,271];

$n = 0;
foreach ($ids as $id) {
    $st = $db->prepare("SELECT portal_locked, fee_coverage_locked_reason FROM registrations WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    if ($row && (int) $row['portal_locked'] === 1 && $row['fee_coverage_locked_reason'] === 'arrears') {
        $students->unlockPortal($id);
        $n++;
        echo "Unlocked reg #{$id}\n";
    } else {
        echo "Skipped reg #{$id} (state changed since the bad run, leaving as-is)\n";
    }
}
echo "\n{$n} registration(s) restored.\n";
