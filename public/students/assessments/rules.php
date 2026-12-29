<?php
// public/students/assessments/rules.php — rules acceptance gate before an attempt can start.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/AssessmentService.php';

Middleware::requireStudent();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$id = (int) ($_GET['id'] ?? 0);
$assessment = asm_get($db, $id);
if (!$assessment) { header('Location: index.php'); exit(); }
$status = asm_can_attempt($db, $assessment, $uid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null) || !$status['ok']) {
        SessionModel::setFlash('error', 'Could not start the assessment.');
        header('Location: index.php');
        exit();
    }
    $attempt = asm_start_attempt($db, $assessment, $uid);
    header('Location: take.php?attempt=' . (int) $attempt['id']);
    exit();
}

if (!$status['ok']) { header('Location: index.php'); exit(); }

$page_title = 'Assessment rules';
ob_start();
?>
<div class="card-student p-3 p-md-4">
    <h5 class="fw-bold mb-2"><?php echo $e($assessment['title']); ?></h5>
    <p class="small text-muted">Time limit: <strong><?php echo (int) $assessment['time_limit_minutes']; ?> minutes</strong>. Attempts remaining after this one: <strong><?php echo max(0, $status['attempts_left'] - 1); ?></strong>.</p>
    <div class="alert alert-warning small">
        <strong>Before you start:</strong>
        <ul class="mb-0">
            <?php foreach (array_filter(array_map('trim', explode("\n", (string) $assessment['rules']))) as $rule): ?>
                <li><?php echo $e($rule); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <p class="small text-muted">You'll be asked for camera and microphone access, and the page will go fullscreen. Leaving fullscreen, switching tabs, or right-clicking counts as a violation — after 3, your assessment is submitted automatically.</p>
    <form method="POST">
        <?php echo csrf_field(); ?>
        <div class="form-check mb-3">
            <input type="checkbox" class="form-check-input" id="agree" onchange="document.getElementById('startBtn').disabled = !this.checked">
            <label class="form-check-label small" for="agree">I have read and agree to these rules.</label>
        </div>
        <button type="submit" class="btn btn-success" id="startBtn" disabled>Start assessment</button>
        <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
    </form>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/students/layout.php';
