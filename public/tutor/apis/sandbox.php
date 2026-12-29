<?php
// Tutor: self-service API Sandbox Generator — the same generator students get (pick a domain template,
// get your own isolated, auto-seeded, auto-expiring (7 days) REST API), so a tutor can try the exact thing
// they're about to assign before handing it to students, and demo it live in class on their own data.
// Separate from the API Playground (index.php) — no waiving step needed here, it's always self-service.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/ApiSandboxService.php';
require_once __DIR__ . '/../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';

Middleware::requireTutor();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Your session expired. Please try again.');
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'generate') {
            $r = apisbx_create_instance($db, $uid, (string) ($_POST['template'] ?? ''));
            SessionModel::setFlash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Your sandbox is ready.' : $r['error']);
        } elseif ($action === 'regenerate') {
            $r = apisbx_regenerate($db, $uid);
            SessionModel::setFlash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Your sandbox was reset with fresh data.' : $r['error']);
        } elseif ($action === 'update_account' || $action === 'delete_account') {
            $instance = apisbx_my_instance($db, $uid);
            if (!$instance || !apisbx_is_live($instance)) {
                SessionModel::setFlash('error', 'No active sandbox.');
            } else {
                $localId = (int) ($_POST['local_id'] ?? 0);
                if ($action === 'update_account') {
                    $r = apisbx_update_user($db, (int) $instance['id'], $localId, trim((string) ($_POST['name'] ?? '')), trim((string) ($_POST['email'] ?? '')), trim((string) ($_POST['role'] ?? '')));
                    SessionModel::setFlash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Account updated.' : ($r['error'] ?? 'Account not found.'));
                } else {
                    $ok = apisbx_delete_user($db, (int) $instance['id'], $localId);
                    SessionModel::setFlash($ok ? 'success' : 'error', $ok ? 'Account deleted. Any session tokens for it stop working immediately — log in again to retest.' : 'Account not found.');
                }
            }
        }
    }
    header('Location: sandbox.php');
    exit();
}

$page_title = 'API Sandbox';
$breadcrumbs = [['label' => 'API Playground', 'url' => url('tutor/apis/index.php')], ['label' => 'API Sandbox', 'active' => true]];
ob_start();

$flash = null;
if ($f = SessionModel::getFlash('success')) $flash = ['type' => 'success', 'msg' => $f];
elseif ($f = SessionModel::getFlash('error')) $flash = ['type' => 'error', 'msg' => $f];
if ($flash): ?>
<div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'danger'; ?>"><?php echo $e($flash['msg']); ?></div>
<?php endif;

if (!apisbx_installed($db)) {
    echo '<div class="card-tutor p-3"><div class="alert alert-warning mb-0">Not set up yet. Ask the office to run System Updates.</div></div>';
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/tutor/layout.php';
    return;
}

$instance = apisbx_my_instance($db, $uid);
$live = $instance && apisbx_is_live($instance);

if (!$live) {
    ?>
    <div class="card-tutor p-3 p-md-4 mb-3">
        <h5 class="fw-bold mb-1"><i class="fas fa-flask text-success me-2"></i>API Sandbox Generator</h5>
        <p class="text-muted small mb-0">Pick a project below and we'll generate a real, working REST API for it &mdash; signup/login, inventory with image uploads, and listings &mdash; so you can try the exact thing before assigning it, or demo it live in class. It's yours for 7 days; regenerate anytime for a fresh one.</p>
    </div>
    <div class="row g-3">
        <?php foreach (apisbx_templates() as $key => $tpl): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card-tutor p-3 h-100 d-flex flex-column">
                <h6 class="fw-bold mb-1"><i class="fas <?php echo $e($tpl['icon']); ?> text-success me-2"></i><?php echo $e($tpl['label']); ?></h6>
                <p class="small text-muted flex-grow-1"><?php echo $e($tpl['description']); ?></p>
                <form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="generate"><input type="hidden" name="template" value="<?php echo $e($key); ?>">
                    <button class="btn btn-success btn-sm w-100">Generate</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
} else {
    $tpl = apisbx_template($instance['template_key']);
    $base = url('api/sandbox/v2');
    $absBase = course_share_absolute_url($base);
    $insights = apisbx_insights($db, $instance);
    $cardClass = 'card-tutor';
    ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <form method="POST" onsubmit="return confirm('This wipes all data in your current sandbox and starts fresh. Continue?');">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="regenerate">
            <button class="btn btn-outline-danger btn-sm"><i class="fas fa-rotate me-1"></i>Regenerate (wipe &amp; restart)</button>
        </form>
        <details class="dropdown">
            <summary class="btn btn-outline-secondary btn-sm list-unstyled" style="cursor:pointer"><i class="fas fa-shuffle me-1"></i>Switch project</summary>
            <div class="card-tutor p-2 mt-2" style="max-width:360px">
                <p class="small text-muted mb-2">Switching wipes your current sandbox and starts a brand new one on the chosen project. You keep nothing from the old one.</p>
                <?php foreach (apisbx_templates() as $key => $otherTpl): if ($key === $instance['template_key']) continue; ?>
                <form method="POST" class="mb-1" onsubmit="return confirm('Switch to <?php echo $e($otherTpl['label']); ?>? This wipes your current sandbox and starts fresh. Continue?');">
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="generate"><input type="hidden" name="template" value="<?php echo $e($key); ?>">
                    <button class="btn btn-light btn-sm w-100 text-start"><i class="fas <?php echo $e($otherTpl['icon']); ?> text-success me-2"></i><?php echo $e($otherTpl['label']); ?></button>
                </form>
                <?php endforeach; ?>
            </div>
        </details>
    </div>

    <div class="card-tutor p-3 p-md-4 mb-3">
        <h6 class="fw-bold mb-2"><i class="fas fa-users text-success me-2"></i>Demo accounts (log in as any of these)</h6>
        <p class="small text-muted mb-2">One ready-made login per role in this project. Same password for all: <code><?php echo $e(APISBX_SEED_PASSWORD); ?></code>. Sign up your own with any other role too &mdash; see "Signup / login / logout" below.</p>
        <div class="table-responsive">
            <table class="table table-sm mb-0"><thead><tr><th>Role</th><th>Email</th><th>Password</th></tr></thead><tbody>
            <?php foreach (($tpl['roles'] ?? ['admin']) as $role): ?>
                <tr><td><span class="badge bg-success"><?php echo $e($role); ?></span></td><td class="font-monospace small"><?php echo $e($role . '@sandbox.local'); ?></td><td class="font-monospace small"><?php echo $e(APISBX_SEED_PASSWORD); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
    </div>

    <div class="card-tutor p-3 p-md-4 mb-3">
        <h6 class="fw-bold mb-2"><i class="fas fa-user-gear text-success me-2"></i>Your accounts</h6>
        <p class="small text-muted mb-2">Every account that exists in this sandbox right now &mdash; the demo ones above, and any you signed up while testing. Edit or delete one, then log in again to retest.</p>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Created</th><th style="width:170px"></th></tr></thead>
                <tbody>
                <?php foreach (apisbx_list_users($db, (int) $instance['id']) as $u): $fid = 'upd-' . (int) $u['local_id']; ?>
                <tr>
                    <td><input form="<?php echo $fid; ?>" name="name" value="<?php echo $e($u['name']); ?>" class="form-control form-control-sm" required></td>
                    <td><input form="<?php echo $fid; ?>" name="email" type="email" value="<?php echo $e($u['email']); ?>" class="form-control form-control-sm" required></td>
                    <td><input form="<?php echo $fid; ?>" name="role" value="<?php echo $e($u['role']); ?>" class="form-control form-control-sm" style="width:110px" required></td>
                    <td class="small text-muted"><?php echo $e($u['created_at']); ?></td>
                    <td class="d-flex gap-1">
                        <form id="<?php echo $fid; ?>" method="POST" onsubmit="return confirm('Save changes to this account?');">
                            <?php echo csrf_field(); ?><input type="hidden" name="action" value="update_account"><input type="hidden" name="local_id" value="<?php echo (int) $u['local_id']; ?>">
                            <button class="btn btn-outline-secondary btn-sm" type="submit">Save</button>
                        </form>
                        <form method="POST" onsubmit="return confirm('Delete this account? Anyone logged in as it is signed out immediately.');">
                            <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete_account"><input type="hidden" name="local_id" value="<?php echo (int) $u['local_id']; ?>">
                            <button class="btn btn-outline-danger btn-sm" type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-tutor p-3 p-md-4 mb-3">
        <h6 class="fw-bold mb-3"><i class="fas fa-chart-line text-success me-2"></i>Insights &mdash; how your site is behaving</h6>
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
        <p class="text-muted small mb-0">No requests yet &mdash; call your sandbox API and refresh this page to see it here.</p>
        <?php endif; ?>
    </div>

    <?php require __DIR__ . '/../../components/api_playground/sandbox_docs_panel.php'; ?>
    <?php
}

$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
