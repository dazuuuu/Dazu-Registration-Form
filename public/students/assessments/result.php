<?php
// public/students/assessments/result.php — final score, or "awaiting grading" if short answers pending.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/AssessmentService.php';

Middleware::requireStudent();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$attemptId = (int) ($_GET['attempt'] ?? 0);
$attempt = asm_attempt_by_id($db, $attemptId);
if (!$attempt || (int) $attempt['user_id'] !== $uid) { header('Location: index.php'); exit(); }
$assessment = asm_get($db, (int) $attempt['assessment_id']);

$page_title = 'Assessment result';
ob_start();
?>
<div class="card-student p-3 p-md-4 text-center">
    <h5 class="fw-bold mb-2"><?php echo $e($assessment['title']); ?></h5>
    <?php if ($attempt['status'] === 'graded'): ?>
        <?php $pct = (float) $attempt['max_score'] > 0 ? ((float) $attempt['score'] / (float) $attempt['max_score']) * 100 : 0; $passed = $pct >= (float) $assessment['pass_percent']; ?>
        <div class="fs-3 fw-bold <?php echo $passed ? 'text-success' : 'text-danger'; ?>"><?php echo $e($attempt['score']); ?> / <?php echo $e($attempt['max_score']); ?> (<?php echo round($pct, 1); ?>%)</div>
        <div class="badge bg-<?php echo $passed ? 'success' : 'danger'; ?> mt-1"><?php echo $passed ? 'Passed' : 'Did not pass'; ?> — pass mark <?php echo $e($assessment['pass_percent']); ?>%</div>
        <p class="text-muted small mt-2">Attempt <?php echo (int) $attempt['attempt_no']; ?>.</p>
    <?php else: ?>
        <div class="alert alert-info">Submitted — some short-answer questions still need your tutor to grade them. Your final score will show here once that's done.</div>
    <?php endif; ?>
    <?php if ($attempt['status'] === 'auto_submitted'): ?>
        <div class="alert alert-warning small">This attempt was submitted automatically (time ran out or too many rule violations).</div>
    <?php endif; ?>
    <a href="index.php" class="btn btn-outline-secondary btn-sm mt-2">Back to Assessments</a>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/students/layout.php';
