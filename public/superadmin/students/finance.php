<?php
// Superadmin: Student Finance — every approved student's fee position in one place, split into students who
// have paid in full (Paid) and students who still owe something (Debt). Paid/balance figures are live: a
// manual office payment, an M-Pesa STK booking payment, or an automatic Paybill C2B match (diploma students
// paying with their account number, see C2BPaymentService) all post to the `payments` table the same way, so
// this page always reflects the latest total without any separate recording step.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/helpers/course_duration.php';

use Models\Connection;

Middleware::requireSuperPortal();

$pdo = Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$k = fn($n): string => 'KES ' . number_format((float) $n, 0);
$q = trim((string) ($_GET['q'] ?? ''));

$sql = "SELECT r.id, r.full_name, r.phone, r.registration_no, r.course_fee, r.registration_fee, r.registration_fee_waived,
               c.title AS course_title, c.qualification, c.duration_months, c.weeks_of_study, c.days_of_study, c.hours_of_study,
               (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.registration_id = r.id AND p.status = 'approved' AND p.category != 'registration_fee') AS paid
        FROM registrations r JOIN courses c ON c.id = r.course_id
        WHERE r.status = 'approved'";
$args = [];
if ($q !== '') {
    $sql .= " AND (r.full_name LIKE ? OR r.registration_no LIKE ? OR r.phone LIKE ?)";
    $like = '%' . $q . '%';
    $args = [$like, $like, $like];
}
$sql .= " ORDER BY r.full_name ASC";
$st = $pdo->prepare($sql);
$st->execute($args);

$paidRows = [];
$debtRows = [];
$totalFees = 0.0;
$totalPaid = 0.0;

foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $fee = (float) $row['course_fee'] + (!empty($row['registration_fee_waived']) ? 0.0 : (float) $row['registration_fee']);
    $paid = (float) $row['paid'];
    $bal = round($fee - $paid, 2);
    $qualification = course_qualification($row);

    $account = null;
    if ($qualification === 'diploma' && preg_match('/^DD[A-Z]+\/(\d+)\/\d{2}$/', (string) $row['registration_no'], $m)) {
        $account = $m[1];
    }

    $entry = [
        'id' => (int) $row['id'],
        'name' => $row['full_name'],
        'course' => $row['course_title'],
        'reg_no' => $row['registration_no'],
        'qualification' => $qualification,
        'account' => $account,
        'fee' => $fee,
        'paid' => $paid,
        'bal' => max(0, $bal),
    ];

    $totalFees += $fee;
    $totalPaid += $paid;

    if ($bal <= 0.5) {
        $paidRows[] = $entry;
    } else {
        $debtRows[] = $entry;
    }
}

usort($paidRows, fn($a, $b) => $b['paid'] <=> $a['paid']);
usort($debtRows, fn($a, $b) => $b['bal'] <=> $a['bal']);

$totalDebt = max(0, $totalFees - $totalPaid);

$page_title = 'Student Finance';
$sa_subtitle = 'Who has paid in full, and who still owes';
$breadcrumbs = [['label' => 'Student Finance', 'active' => true]];
ob_start();
?>
<form method="GET" class="mb-3">
    <div class="input-group" style="max-width:420px">
        <input type="text" name="q" class="form-control" placeholder="Search by name, registration no., or phone" value="<?php echo $e($q); ?>">
        <button class="btn btn-outline-secondary"><i class="fas fa-search"></i></button>
        <?php if ($q !== ''): ?><a class="btn btn-outline-secondary" href="finance.php">Clear</a><?php endif; ?>
    </div>
</form>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="text-muted small">Total fees billed</div><div class="fs-4 fw-bold"><?php echo $k($totalFees); ?></div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="text-muted small">Total collected</div><div class="fs-4 fw-bold text-success"><?php echo $k($totalPaid); ?></div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100 <?php echo $totalDebt > 0 ? 'border-danger' : ''; ?>"><div class="card-body"><div class="text-muted small">Total outstanding</div><div class="fs-4 fw-bold <?php echo $totalDebt > 0 ? 'text-danger' : 'text-success'; ?>"><?php echo $k($totalDebt); ?></div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="text-muted small">Students</div><div class="fs-4 fw-bold"><?php echo count($paidRows) + count($debtRows); ?></div><div class="small text-muted"><?php echo count($paidRows); ?> paid · <?php echo count($debtRows); ?> owing</div></div></div></div>
</div>

<ul class="nav nav-tabs mb-3" id="financeTabs">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#debtTab">Debt <span class="badge bg-danger ms-1"><?php echo count($debtRows); ?></span></a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#paidTab">Paid <span class="badge bg-success ms-1"><?php echo count($paidRows); ?></span></a></li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="debtTab">
        <div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Student</th><th>Course</th><th>Reg. No. / Paybill a/c</th><th class="text-end">Fee</th><th class="text-end">Paid</th><th class="text-end">Balance</th></tr></thead>
            <tbody>
            <?php if (!$debtRows): ?><tr><td colspan="6" class="text-muted small p-3">Nobody owes a balance right now.</td></tr><?php endif; ?>
            <?php foreach ($debtRows as $r): ?>
                <tr>
                    <td><a href="view.php?id=<?php echo $r['id']; ?>"><?php echo $e($r['name']); ?></a></td>
                    <td class="small"><?php echo $e($r['course']); ?></td>
                    <td class="small"><?php echo $e($r['reg_no']); ?><?php if ($r['account']): ?><div class="text-muted">Paybill a/c <strong><?php echo $e($r['account']); ?></strong></div><?php endif; ?></td>
                    <td class="text-end"><?php echo $k($r['fee']); ?></td>
                    <td class="text-end text-success"><?php echo $k($r['paid']); ?></td>
                    <td class="text-end text-danger fw-semibold"><?php echo $k($r['bal']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div></div>
    </div>
    <div class="tab-pane fade" id="paidTab">
        <div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Student</th><th>Course</th><th>Reg. No. / Paybill a/c</th><th class="text-end">Fee</th><th class="text-end">Paid</th></tr></thead>
            <tbody>
            <?php if (!$paidRows): ?><tr><td colspan="5" class="text-muted small p-3">No one has paid in full yet.</td></tr><?php endif; ?>
            <?php foreach ($paidRows as $r): ?>
                <tr>
                    <td><a href="view.php?id=<?php echo $r['id']; ?>"><?php echo $e($r['name']); ?></a></td>
                    <td class="small"><?php echo $e($r['course']); ?></td>
                    <td class="small"><?php echo $e($r['reg_no']); ?><?php if ($r['account']): ?><div class="text-muted">Paybill a/c <strong><?php echo $e($r['account']); ?></strong></div><?php endif; ?></td>
                    <td class="text-end"><?php echo $k($r['fee']); ?></td>
                    <td class="text-end text-success fw-semibold"><?php echo $k($r['paid']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div></div>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/superadmin/layout.php';
