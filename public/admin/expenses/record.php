<?php
// Admin: record expenses that already happened — no approval needed to save them here (you can log several
// at once), but they sit as "pending" and are not counted in the superadmin's totals until the superadmin
// approves them on their end. Real branch admins only (not tutors using granted admin rights). Table: expenses
// (migration 084), status column added by migration 164.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/models/ExpenseModel.php';

use Models\ExpenseModel;

Middleware::requireAdmin();
if (!empty($_SESSION['tutor_admin']) || (int) ($_SESSION['role_id'] ?? 0) !== 2) {
    SessionModel::setFlash('error', 'Recording expenses is for branch admins.');
    header('Location: ' . url('admin/dashboard.php'));
    exit();
}
$me = (int) $_SESSION['user_id'];
$ex = new ExpenseModel($pdo);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

try {
    $branch = $ex->branchOf($me);
} catch (Throwable $t) {
    $branch = null;
    $notInstalled = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($notInstalled) && $branch) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Security check failed. Please refresh and try again.');
        header('Location: record.php');
        exit();
    }
    $r = $ex->addSelfRecordedExpenses($branch, (array) ($_POST['title'] ?? []), (array) ($_POST['amount'] ?? []),
        (array) ($_POST['category'] ?? []), (array) ($_POST['date'] ?? []), (array) ($_POST['note'] ?? []), $me);
    $r['count'] > 0
        ? SessionModel::setFlash('success', $r['count'] . ' expense(s) saved — waiting for the superadmin to approve.')
        : SessionModel::setFlash('error', 'Nothing to save — fill in at least one item, category and amount.');
    header('Location: record.php');
    exit();
}

$cats = empty($notInstalled) ? $ex->categories() : [];
$mine = empty($notInstalled) ? $ex->selfRecordedExpenses($me) : [];
$page_title = 'Record expenses';
$breadcrumbs = [['label' => 'Record expenses', 'active' => true]];
ob_start();
?>
<?php if (!empty($notInstalled)): ?>
    <div class="alert alert-warning">This page needs the latest System Update (migrations 084, 164). Ask the superadmin to run it.</div>
<?php elseif (!$branch): ?>
    <div class="alert alert-warning">Your account has no branch yet. Ask the superadmin to set Thika or Nairobi for you (Admins page).</div>
<?php else: ?>

<div class="row g-3">
<div class="col-lg-7">
    <div class="card"><div class="card-body">
        <h5 class="mb-1">Record expenses already paid</h5>
        <div class="small text-muted mb-3"><?php echo $e(ExpenseModel::BRANCHES[$branch]); ?> branch · no approval needed to save — list as many as you like, then the superadmin reviews and approves them.</div>
        <form method="POST" id="expForm">
            <?php echo csrf_field(); ?>
            <div class="table-responsive"><table class="table table-sm align-middle mb-1" id="expTable">
                <thead><tr><th>What was it?</th><th style="width:170px">Category</th><th style="width:130px">Date</th><th style="width:120px">Amount (KES)</th><th></th></tr></thead>
                <tbody>
                <?php for ($i = 0; $i < 3; $i++): ?>
                    <tr>
                        <td><input name="title[]" class="form-control form-control-sm" maxlength="200" <?php echo $i === 0 ? 'required' : ''; ?>></td>
                        <td><select name="category[]" class="form-select form-select-sm">
                            <?php foreach ($cats as $c): ?><option value="<?php echo $e($c['code']); ?>"<?php echo $c['code'] === 'other' ? ' selected' : ''; ?>><?php echo $e($c['name']); ?></option><?php endforeach; ?>
                        </select></td>
                        <td><input type="date" name="date[]" class="form-control form-control-sm" value="<?php echo $e(ExpenseModel::today()); ?>" max="<?php echo $e(ExpenseModel::today()); ?>"></td>
                        <td><input name="amount[]" class="form-control form-control-sm" inputmode="decimal" placeholder="0"></td>
                        <td><button type="button" class="btn btn-sm btn-link text-danger p-0 del" aria-label="Remove">×</button></td>
                    </tr>
                <?php endfor; ?>
                </tbody>
            </table></div>
            <button type="button" class="btn btn-sm btn-outline-secondary mb-3" id="addRow">+ Add another expense</button>
            <div class="d-flex justify-content-end fw-bold mb-3">Total: <span class="ms-2" id="grand">KES 0</span></div>
            <button class="btn btn-primary"><i class="fas fa-save me-1"></i>Save for approval</button>
        </form>
    </div></div>
</div>

<div class="col-lg-5">
    <div class="card"><div class="card-header fw-semibold">My recorded expenses</div>
        <?php if (!$mine): ?><div class="card-body text-muted small">Nothing recorded yet.</div><?php endif; ?>
        <div class="list-group list-group-flush">
        <?php foreach ($mine as $x): ?>
            <div class="list-group-item small">
                <div class="d-flex justify-content-between">
                    <strong><?php echo $e($x['title']); ?></strong>
                    <span class="badge bg-<?php echo $x['status'] === 'pending' ? 'warning text-dark' : 'secondary'; ?>"><?php echo $x['status'] === 'pending' ? 'Waiting for approval' : 'Declined'; ?></span>
                </div>
                <div class="text-muted"><?php echo $e(date('j M Y', strtotime($x['start_date']))); ?> · <?php echo $e($ex->categoryName($x['category'])); ?> · <?php echo $e(ExpenseModel::money((float) $x['amount'])); ?></div>
                <?php if ($x['status'] === 'declined' && $x['decision_note']): ?><div>Reason: <?php echo $e($x['decision_note']); ?></div><?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
</div>
</div>
<?php endif; ?>
<?php
$content = ob_get_clean();
$extra_js = <<<'JS'
<script>
(function () {
    var t = document.getElementById('expTable');
    if (!t) return;
    function money(v) { return 'KES ' + Math.round(v).toLocaleString(); }
    function sum() {
        var g = 0;
        t.querySelectorAll('tbody tr').forEach(function (r) {
            var a = parseFloat((r.querySelector('[name="amount[]"]').value || '').replace(/,/g, '')) || 0;
            g += a;
        });
        document.getElementById('grand').textContent = money(g);
    }
    t.addEventListener('input', sum);
    t.addEventListener('click', function (e) { if (e.target.classList.contains('del') && t.querySelectorAll('tbody tr').length > 1) { e.target.closest('tr').remove(); sum(); } });
    document.getElementById('addRow').addEventListener('click', function () {
        var r = t.querySelector('tbody tr').cloneNode(true);
        r.querySelectorAll('input').forEach(function (i) { i.value = i.name === 'date[]' ? i.defaultValue : ''; i.required = false; });
        t.querySelector('tbody').appendChild(r); sum();
    });
    sum();
})();
</script>
JS;
require __DIR__ . '/../../templates/admin/layout.php';
