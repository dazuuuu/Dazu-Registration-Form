<?php
// Tutor: read-only view of one of your own students' self-service API Sandbox Generator instance — what
// requests they've made, how many succeeded/failed, and their record counts. Never shows their sandbox
// token (that's theirs alone) and never lets the tutor act on their behalf — look only, same data the
// student sees on their own "API Sandbox" page (public/students/apis/sandbox.php).
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/AssignmentModel.php';
require_once __DIR__ . '/../../../app/v1/services/ApiSandboxService.php';

Middleware::requireTutor();
$db = \Models\Connection::getInstance()->getConnection();
$me = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$st = $db->prepare('SELECT id FROM tutors WHERE user_id = ?');
$st->execute([$me]);
$tutorId = (int) $st->fetchColumn();

$u = (int) ($_GET['u'] ?? 0);
$students = (new \Models\AssignmentModel($db))->tutorStudents($tutorId);
$name = $students[$u]['full_name'] ?? null;
if (!$u || $name === null) { http_response_code(404); exit('Not one of your students.'); }

$page_title = 'API Sandbox — ' . $name;
$breadcrumbs = [['label' => 'API Playground', 'url' => url('tutor/apis/index.php')], ['label' => $name, 'active' => true]];
ob_start();

if (!apisbx_installed($db)) {
    echo '<div class="card-tutor p-3"><div class="alert alert-warning mb-0">Not set up yet — ask the office to run System Updates.</div></div>';
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/tutor/layout.php';
    exit;
}

$instance = apisbx_my_instance($db, $u);
$live = $instance && apisbx_is_live($instance);
?>
<div class="card-tutor p-3 p-md-4 mb-3">
    <h5 class="fw-bold mb-1"><i class="fas fa-flask text-success me-2"></i><?php echo $e($name); ?>'s API Sandbox activity</h5>
    <p class="text-muted small mb-0">Read-only — you cannot act on their behalf, and their sandbox token is never shown here. This mirrors what they see on their own "API Sandbox" page.</p>
</div>
<?php if (!$instance): ?>
    <div class="card-tutor p-3"><div class="alert alert-info mb-0"><?php echo $e($name); ?> hasn't generated a sandbox yet.</div></div>
<?php else: $tpl = apisbx_template($instance['template_key']); $insights = apisbx_insights($db, $instance); ?>
    <div class="card-tutor p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="fw-semibold"><?php echo $e($tpl['label'] ?? $instance['template_key']); ?></div>
                <div class="small text-muted">Status: <?php echo $live ? '<span class="text-success">Active</span>' : '<span class="text-danger">' . $e(ucfirst((string) $instance['status'])) . '</span>'; ?></div>
            </div>
            <div class="text-end small text-muted">
                Generated <?php echo $e(date('j M Y, H:i', strtotime($instance['created_at'] . ' UTC'))); ?> UTC<br>
                Expires <?php echo $e(date('j M Y, H:i', strtotime($instance['expires_at'] . ' UTC'))); ?> UTC
            </div>
        </div>
    </div>

    <div class="card-tutor p-3 p-md-4 mb-3">
        <h6 class="fw-bold mb-3"><i class="fas fa-chart-line text-success me-2"></i>Request activity</h6>
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3"><div class="text-muted small">Total requests</div><div class="fs-5 fw-bold"><?php echo (int) $insights['total']; ?></div></div>
            <div class="col-6 col-md-3"><div class="text-muted small">Successful (2xx)</div><div class="fs-5 fw-bold text-success"><?php echo (int) $insights['ok']; ?></div></div>
            <div class="col-6 col-md-3"><div class="text-muted small">Client errors (4xx)</div><div class="fs-5 fw-bold text-warning"><?php echo (int) $insights['client_err']; ?></div></div>
            <div class="col-6 col-md-3"><div class="text-muted small">Server errors (5xx)</div><div class="fs-5 fw-bold text-danger"><?php echo (int) $insights['server_err']; ?></div></div>
        </div>
        <?php if ($insights['records']): ?>
        <div class="mb-3">
            <div class="text-muted small mb-1">Records per resource</div>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($insights['records'] as $r): ?>
                <span class="badge bg-light text-dark border"><?php echo $e($r['resource']); ?>: <?php echo (int) $r['total']; ?></span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($insights['recent']): ?>
        <div class="text-muted small mb-1">Recent requests</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>Method</th><th>Path</th><th>Status</th><th>When</th></tr></thead>
                <tbody>
                <?php foreach ($insights['recent'] as $r): ?>
                    <tr>
                        <td><span class="badge bg-secondary"><?php echo $e($r['method']); ?></span></td>
                        <td class="small"><?php echo $e($r['path']); ?></td>
                        <td><span class="badge <?php echo $r['status_code'] < 300 ? 'bg-success' : ($r['status_code'] < 500 ? 'bg-warning' : 'bg-danger'); ?>"><?php echo (int) $r['status_code']; ?></span></td>
                        <td class="small text-muted"><?php echo $e($r['created_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <p class="text-muted small mb-0">No requests yet.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
