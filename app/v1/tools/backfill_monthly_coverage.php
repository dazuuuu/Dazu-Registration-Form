<?php
// One-off: UNLOCK (never lock) monthly-plan students who've already paid enough to cover extra months
// under the new amount-based coverage rule (migration 155) — e.g. a 40k/60k payment covering 2-3
// months. Deliberately one-directional: the old lock state was only lazily re-checked on page load, so
// some dormant/edge-case students may look "behind" under the stricter new rule without ever having
// been flagged before; locking those out automatically in bulk is an admin decision, not something
// this script should do unattended. New locks happen naturally going forward (login or payment events).
// Safe to run more than once. Run it after migration 155:
//   php /path/to/app/v1/tools/backfill_monthly_coverage.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../models/Connection.php';
require_once __DIR__ . '/../models/StudentModel.php';
require_once __DIR__ . '/../helpers/course_fee_structure.php';

$db = \Models\Connection::getInstance()->getConnection();

try {
    $db->query("SELECT is_special_student, fee_coverage_locked_reason FROM registrations LIMIT 1");
} catch (Throwable $e) {
    fwrite(STDERR, "Run migration 155_student_fee_coverage.sql first (Admin > System Updates).\n");
    exit(1);
}

$students = new \Models\StudentModel($db);
$rows = $db->query(
    "SELECT r.id, r.full_name, r.course_fee, r.reviewed_at, r.is_special_student, c.duration_months
     FROM registrations r JOIN courses c ON c.id = r.course_id
     WHERE r.status = 'approved' AND r.payment_plan = 'monthly' AND r.portal_locked = 1"
)->fetchAll();

$paidStmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE registration_id = ? AND status = 'approved'");

$unlocked = 0; $stillBehind = 0;
foreach ($rows as $row) {
    if (empty($row['reviewed_at'])) { $stillBehind++; continue; }
    $paidStmt->execute([$row['id']]);
    $totalPaid = (float) $paidStmt->fetchColumn();
    $monthlyFee = student_monthly_fee($row);
    $monthsCovered = $monthlyFee > 0 ? (int) floor($totalPaid / $monthlyFee) : 0;
    $coveredThrough = (new DateTime($row['reviewed_at']))->modify("+{$monthsCovered} months");

    if ($coveredThrough >= new DateTime('today')) {
        $students->unlockPortal((int) $row['id']);
        $unlocked++;
        echo "Unlocked: {$row['full_name']} (reg #{$row['id']}) - paid {$totalPaid}, {$monthsCovered} month(s) covered at {$monthlyFee}/month\n";
    } else {
        $stillBehind++;
    }
}

echo "\n{$unlocked} unlocked. {$stillBehind} still genuinely behind (left locked/unchanged for an admin to review manually). " . count($rows) . " locked monthly-plan student(s) checked.\n";
