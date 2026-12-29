<?php
// Superadmin: Income Statement — revenue and expenses by category for a period, with the same period's
// total shown next to the one before it for comparison (classic two-column income statement layout).
// The period can be a calendar range (a month, or any from/to) or one of the institute's intake sessions
// (each enrolment opening, which already runs about 3 months) — picking an intake also picks its dates.
require __DIR__ . '/_boot.php';

use Models\ExpenseModel;

require_once __DIR__ . '/../../../app/v1/services/EnrolmentService.php';
$enInstalled = en_installed($pdo);
$openings = $enInstalled ? $pdo->query(
    "SELECT id, title, opens_at, closes_at, classes_start FROM enrolment_openings ORDER BY COALESCE(opens_at, classes_start, created_at) DESC"
)->fetchAll(PDO::FETCH_ASSOC) : [];

/** An opening's reporting range: opens_at (or classes_start) to closes_at (or today). */
$openingRange = function (array $o): array {
    $from = $o['opens_at'] ? date('Y-m-d', strtotime($o['opens_at'])) : ($o['classes_start'] ?: ExpenseModel::today());
    $to = $o['closes_at'] ? date('Y-m-d', strtotime($o['closes_at'])) : ExpenseModel::today();
    return [$from, $to];
};

$periodType = ($_GET['period_type'] ?? '') === 'intake' && $openings ? 'intake' : 'calendar';
$prevFrom = $prevTo = $prevLabel = null;

if ($periodType === 'intake') {
    $openingId = (int) ($_GET['opening_id'] ?? 0);
    $index = null;
    foreach ($openings as $i => $o) if ((int) $o['id'] === $openingId) $index = $i;
    if ($index === null) $index = 0;
    $opening = $openings[$index];
    [$from, $to] = $openingRange($opening);
    $label = $opening['title'];
    if (isset($openings[$index + 1])) {
        [$prevFrom, $prevTo] = $openingRange($openings[$index + 1]);
        $prevLabel = $openings[$index + 1]['title'];
    }
} else {
    [$from, $to, $label] = acc_range();
    $days = max(1, (int) round((strtotime($to) - strtotime($from)) / 86400));
    $prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
    $prevFrom = date('Y-m-d', strtotime($prevTo . " -$days days"));
    $prevLabel = date('j M Y', strtotime($prevFrom)) . ' – ' . date('j M Y', strtotime($prevTo));
}

$lines = $accInstalled ? $acc->lines($from, $to) : [];
$sum = AccountingService::summarise($lines);
$prevSum = ($accInstalled && $prevFrom && $prevTo) ? AccountingService::summarise($acc->lines($prevFrom, $prevTo)) : null;

/** Expense category rows: every known category, in the template's style (blank when unused this period, not zero). */
$expenseRows = function (array $sum) {
    $rows = ['Tutor shares' => $sum['by_type']['Tutor shares'] ?? 0.0, 'Salaries' => $sum['by_type']['Salaries'] ?? 0.0];
    foreach (ExpenseModel::CATEGORIES as $key => $labelName) {
        $rows[$labelName] = $sum['by_category'][$key] ?? 0.0;
    }
    return $rows;
};
$expRows = $expenseRows($sum);
$prevExpRows = $prevSum ? $expenseRows($prevSum) : null;

$page_title = 'Accounting · Income Statement';
$sa_subtitle = 'Revenue and expenses by category for a period, compared with the period before it.';
$extra_css = '<style>@media print{.sa-topbar,.sa-bottom,.no-print,nav,header{display:none!important}.card{border:0!important}body{background:#fff!important}}
.is-table td,.is-table th{padding:.35rem .5rem}.is-section{background:#2f3b52;color:#fff;font-weight:600}.is-total{border-top:2px solid #334155;font-weight:700}
.is-blank{color:#9ca3af}</style>';
ob_start();
echo '<div class="no-print">' . acc_tabs('income_statement.php', acc_pending($pdo)) . '</div>';
?>
<?php if (!$accInstalled): ?><div class="alert alert-warning">Run System Updates first (migration 084).</div><?php else: ?>

<form class="d-flex flex-wrap gap-2 align-items-end mb-3 no-print" method="GET">
    <div>
        <label class="form-label small mb-0">Period</label>
        <select name="period_type" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="calendar" <?php echo $periodType === 'calendar' ? 'selected' : ''; ?>>Calendar</option>
            <option value="intake" <?php echo $periodType === 'intake' ? 'selected' : ''; ?> <?php echo $openings ? '' : 'disabled'; ?>>Intake session</option>
        </select>
    </div>
    <?php if ($periodType === 'intake'): ?>
    <div>
        <label class="form-label small mb-0">Intake</label>
        <select name="opening_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <?php foreach ($openings as $o): [$of, $ot] = $openingRange($o); ?>
            <option value="<?php echo (int) $o['id']; ?>" <?php echo (int) $o['id'] === (int) $opening['id'] ? 'selected' : ''; ?>>
                <?php echo $e($o['title'] . ' (' . date('j M Y', strtotime($of)) . ' – ' . date('j M Y', strtotime($ot)) . ')'); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php else: ?>
    <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?php echo $e($from); ?>"></div>
    <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?php echo $e($to); ?>"></div>
    <?php endif; ?>
    <button class="btn btn-sm btn-outline-primary">Show</button>
    <button type="button" class="btn btn-sm btn-primary ms-auto" onclick="window.print()"><i class="fas fa-print me-1"></i>Print or save as PDF</button>
</form>

<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <div><h5 class="mb-0">Dazu Training Institute · Income Statement</h5>
            <div class="text-muted small">For <?php echo $e($label); ?><?php echo $prevLabel ? ' and ' . $e($prevLabel) : ''; ?></div></div>
        <div class="text-end small text-muted">Printed <?php echo $e(date('j M Y, H:i')); ?></div>
    </div>

    <div class="table-responsive"><table class="table table-sm is-table align-middle mb-0">
        <thead><tr><th></th><th class="text-end"><?php echo $e($label); ?></th><?php if ($prevSum): ?><th class="text-end"><?php echo $e($prevLabel); ?></th><?php endif; ?></tr></thead>
        <tbody>
            <tr class="is-section"><td colspan="<?php echo $prevSum ? 3 : 2; ?>">Revenue</td></tr>
            <tr><td class="ps-4">School fees</td><td class="text-end"><?php echo $e(ExpenseModel::money($sum['by_type']['School fees'] ?? 0)); ?></td>
                <?php if ($prevSum): ?><td class="text-end"><?php echo $e(ExpenseModel::money($prevSum['by_type']['School fees'] ?? 0)); ?></td><?php endif; ?></tr>
            <tr class="is-total"><td>Total Revenue</td><td class="text-end"><?php echo $e(ExpenseModel::money($sum['in'])); ?></td>
                <?php if ($prevSum): ?><td class="text-end"><?php echo $e(ExpenseModel::money($prevSum['in'])); ?></td><?php endif; ?></tr>
            <tr><td colspan="<?php echo $prevSum ? 3 : 2; ?>">&nbsp;</td></tr>

            <tr class="is-section"><td colspan="<?php echo $prevSum ? 3 : 2; ?>">Expenses</td></tr>
            <?php foreach ($expRows as $rowLabel => $amount): $prevAmount = $prevExpRows[$rowLabel] ?? 0.0; ?>
            <tr><td class="ps-4"><?php echo $e($rowLabel); ?></td>
                <td class="text-end <?php echo $amount ? '' : 'is-blank'; ?>"><?php echo $amount ? $e(ExpenseModel::money($amount)) : '—'; ?></td>
                <?php if ($prevSum): ?><td class="text-end <?php echo $prevAmount ? '' : 'is-blank'; ?>"><?php echo $prevAmount ? $e(ExpenseModel::money($prevAmount)) : '—'; ?></td><?php endif; ?>
            </tr>
            <?php endforeach; ?>
            <tr class="is-total"><td>Total Expenses</td><td class="text-end"><?php echo $e(ExpenseModel::money($sum['out'])); ?></td>
                <?php if ($prevSum): ?><td class="text-end"><?php echo $e(ExpenseModel::money($prevSum['out'])); ?></td><?php endif; ?></tr>
            <tr><td colspan="<?php echo $prevSum ? 3 : 2; ?>">&nbsp;</td></tr>

            <tr class="is-section"><td>Net Income<?php echo $sum['net'] < 0 ? ' (Loss)' : ''; ?></td>
                <td class="text-end"><?php echo $e(ExpenseModel::money($sum['net'])); ?></td>
                <?php if ($prevSum): ?><td class="text-end"><?php echo $e(ExpenseModel::money($prevSum['net'])); ?></td><?php endif; ?></tr>
        </tbody>
    </table></div>
</div></div>
<?php endif; ?>
<?php $content = ob_get_clean(); require __DIR__ . '/../../templates/superadmin/layout.php';
