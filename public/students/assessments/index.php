<?php
// public/students/assessments/index.php — list assessments: Start if open & attempts remain, else why not.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/AssessmentService.php';

Middleware::requireStudent();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$page_title = 'Assessments';
ob_start();

if (!asm_installed($db)) {
    echo '<div class="card-student p-3"><div class="alert alert-warning mb-0">Not set up yet. Ask the office to run System Updates.</div></div>';
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/students/layout.php';
    return;
}

$reasons = [
    'not_open' => 'Not published yet.',
    'not_open_yet' => 'Not open yet.',
    'closed' => 'The window to take this has closed.',
    'no_attempts_left' => 'You have used all your attempts — ask your tutor for a reset.',
];
$assessments = asm_list_for_student($db, $uid);
?>
<div class="card-student p-3 p-md-4 mb-3">
    <h5 class="fw-bold mb-1"><i class="fas fa-user-shield text-success me-2"></i>Assessments</h5>
    <p class="text-muted small mb-0">Timed, proctored assessments for your course. Make sure your camera/mic work and you're somewhere quiet before you start — once started, the timer can't be paused.</p>
</div>
<div class="row g-3">
<?php foreach ($assessments as $a): ?>
    <?php $status = asm_can_attempt($db, $a, $uid); ?>
    <div class="col-md-6">
        <div class="card-student p-3 h-100 d-flex flex-column">
            <h6 class="fw-bold mb-1"><?php echo $e($a['title']); ?></h6>
            <p class="small text-muted mb-2"><?php echo $e($a['instructions']); ?></p>
            <div class="small text-muted mb-2">Time limit: <?php echo (int) $a['time_limit_minutes']; ?> min &middot; Attempts used: <?php echo $status['attempts_used']; ?> / <?php echo (int) $a['max_attempts']; ?></div>
            <div class="mt-auto">
                <?php if ($status['ok']): ?>
                    <a href="rules.php?id=<?php echo (int) $a['id']; ?>" class="btn btn-success btn-sm w-100"><?php echo $status['reason'] === 'resume' ? 'Resume assessment' : 'Start assessment'; ?></a>
                <?php else: ?>
                    <button class="btn btn-outline-secondary btn-sm w-100" disabled><?php echo $e($reasons[$status['reason']] ?? 'Not available'); ?></button>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
<?php if (!$assessments): ?><div class="col-12"><div class="card-student p-3 text-muted small">No assessment yet.</div></div><?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/students/layout.php';
