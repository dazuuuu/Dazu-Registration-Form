<?php
// Superadmin: Transactions — every school-fee payment in one spreadsheet-style table (diploma Paybill
// payments, any other M-Pesa Paybill payment, a student's submitted code once admin verifies it, and a
// payment the office typed in by hand), with filters for diploma-only, source and a date range.
require __DIR__ . '/_boot.php';

use Models\ExpenseModel;

$c2bInstalled = false;
try { $pdo->query('SELECT 1 FROM c2b_transactions LIMIT 0'); $c2bInstalled = true; } catch (Throwable $e) {}

$diplomaOnly = !empty($_GET['diploma_only']);
$source = in_array($_GET['source'] ?? '', ['paybill', 'student_code', 'manual', 'booking_fee'], true) ? $_GET['source'] : '';
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
if (!$from && !$to) { $from = date('Y-m-01'); $to = ExpenseModel::today(); }

$where = [];
$params = [];
if ($diplomaOnly) $where[] = "r.registration_no REGEXP '^DD[A-Z]+/[0-9]+/[0-9]{2}$'";
if ($from) { $where[] = 'DATE(p.paid_at) >= ?'; $params[] = $from; }
if ($to) { $where[] = 'DATE(p.paid_at) <= ?'; $params[] = $to; }

$sourceCase = $c2bInstalled
    ? "CASE WHEN c2b.id IS NOT NULL THEN 'paybill'
            WHEN p.submitted_by IS NOT NULL THEN 'student_code'
            WHEN p.category = 'registration_fee' AND p.payer_reference LIKE 'Booking %' THEN 'booking_fee'
            ELSE 'manual' END"
    : "CASE WHEN p.submitted_by IS NOT NULL THEN 'student_code'
            WHEN p.category = 'registration_fee' AND p.payer_reference LIKE 'Booking %' THEN 'booking_fee'
            ELSE 'manual' END";
if ($source) $where[] = "($sourceCase) = ?";
if ($source) $params[] = $source;

$sql = "SELECT p.id, p.amount, p.category, p.status, p.payer_reference, p.receipt_no, p.paid_at,
               r.full_name, r.registration_no, crs.title AS course_title, $sourceCase AS source
        FROM payments p
        JOIN registrations r ON r.id = p.registration_id
        LEFT JOIN courses crs ON crs.id = r.course_id"
     . ($c2bInstalled ? ' LEFT JOIN c2b_transactions c2b ON c2b.payment_id = p.id' : '')
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' ORDER BY p.paid_at DESC LIMIT 500';

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$totals = ['paybill' => 0.0, 'student_code' => 0.0, 'booking_fee' => 0.0, 'manual' => 0.0];
$grandTotal = 0.0;
foreach ($rows as $r) {
    if ($r['status'] === 'approved') {
        $totals[$r['source']] = ($totals[$r['source']] ?? 0) + (float) $r['amount'];
        $grandTotal += (float) $r['amount'];
    }
}

$sourceLabels = ['paybill' => 'M-Pesa Paybill', 'student_code' => 'Student code, verified', 'booking_fee' => 'Booking fee (enrolment)', 'manual' => 'Recorded by admin'];
$sourceBadge = ['paybill' => 'success', 'student_code' => 'info', 'booking_fee' => 'secondary', 'manual' => 'primary'];
$categoryLabels = ['course_fee' => 'School fees', 'registration_fee' => 'Booking/registration fee'];
$statusBadge = ['approved' => 'success', 'pending' => 'warning text-dark', 'rejected' => 'danger'];

$q = fn(array $over) => '?' . http_build_query(array_filter(array_merge(
    ['diploma_only' => $diplomaOnly ? 1 : '', 'source' => $source, 'from' => $from, 'to' => $to], $over
), 'strlen'));

$page_title = 'Accounting · Transactions';
$sa_subtitle = 'Every school-fee payment in one table — Paybill, student-submitted codes, booking fees and manual entries.';
ob_start();
echo acc_tabs('transactions.php', acc_pending($pdo));
?>
<form class="d-flex flex-wrap gap-2 align-items-end mb-3" method="GET">
    <div><label class="form-check mt-4"><input type="checkbox" class="form-check-input" name="diploma_only" value="1" onchange="this.form.submit()" <?php echo $diplomaOnly ? 'checked' : ''; ?>> <span class="form-check-label">Diploma only</span></label></div>
    <div>
        <label class="form-label small mb-0">Source</label>
        <select name="source" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All sources</option>
            <?php foreach ($sourceLabels as $k => $l): ?><option value="<?php echo $k; ?>" <?php echo $source === $k ? 'selected' : ''; ?>><?php echo $e($l); ?></option><?php endforeach; ?>
        </select>
    </div>
    <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?php echo $e($from); ?>"></div>
    <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?php echo $e($to); ?>"></div>
    <button class="btn btn-sm btn-outline-primary">Filter</button>
    <a href="<?php echo $e($q(['diploma_only' => '', 'source' => '', 'from' => '', 'to' => ''])); ?>" class="btn btn-sm btn-outline-secondary">Clear</a>
</form>

<div class="row g-2 mb-3 small">
    <?php foreach ($sourceLabels as $k => $l): ?>
    <div class="col-6 col-md-3"><div class="border rounded p-2 h-100"><div class="text-muted"><?php echo $e($l); ?></div><div class="fw-bold"><?php echo $e(ExpenseModel::money($totals[$k] ?? 0)); ?></div></div></div>
    <?php endforeach; ?>
</div>

<div class="card"><div class="card-header fw-semibold d-flex justify-content-between">
    <span>Transactions</span><span><?php echo $e(ExpenseModel::money($grandTotal)); ?> total (approved, this filter)</span>
</div>
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Date</th><th>Student</th><th>Category</th><th>Source</th><th class="text-end">Amount</th><th>Status</th><th>Receipt / reference</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-muted small p-3">No transactions match this filter.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td class="small text-nowrap"><?php echo $e(date('j M Y, H:i', strtotime($r['paid_at']))); ?></td>
            <td class="small"><?php echo $e($r['full_name']); ?><div class="text-muted"><?php echo $e($r['registration_no']) . ($r['course_title'] ? ' · ' . $e($r['course_title']) : ''); ?></div></td>
            <td class="small"><?php echo $e($categoryLabels[$r['category']] ?? $r['category']); ?></td>
            <td class="small"><span class="badge bg-<?php echo $sourceBadge[$r['source']] ?? 'secondary'; ?>"><?php echo $e($sourceLabels[$r['source']] ?? $r['source']); ?></span></td>
            <td class="text-end fw-semibold"><?php echo $e(ExpenseModel::money((float) $r['amount'])); ?></td>
            <td><span class="badge bg-<?php echo $statusBadge[$r['status']] ?? 'secondary'; ?>"><?php echo $e(ucfirst($r['status'])); ?></span></td>
            <td class="small"><?php echo $e($r['receipt_no'] ?: $r['payer_reference']); ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
<?php $content = ob_get_clean(); require __DIR__ . '/../../templates/superadmin/layout.php';
