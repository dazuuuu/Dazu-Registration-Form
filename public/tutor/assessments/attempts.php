<?php
// public/tutor/assessments/attempts.php — per-student attempts: scores, violations, snapshots, grading, resets.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/TutorModel.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/AssessmentService.php';

use Models\Connection;
use Models\TutorModel;

Middleware::requireTutor();
$db = Connection::getInstance()->getConnection();
$tutor = (new TutorModel($db))->getByUserId((int) $_SESSION['user_id']);
$tutorId = (int) $tutor['id'];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$id = (int) ($_GET['id'] ?? 0);
$assessment = asm_get($db, $id);
if (!$assessment || (int) $assessment['tutor_id'] !== $tutorId) {
    SessionModel::setFlash('error', 'Assessment not found.');
    header('Location: index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Your session expired. Please try again.');
    } elseif (($_POST['action'] ?? '') === 'grade') {
        asm_grade_short_answer($db, (int) $_POST['answer_id'], (float) $_POST['points'], (int) $_SESSION['user_id']);
        SessionModel::setFlash('success', 'Graded.');
    } elseif (($_POST['action'] ?? '') === 'reset') {
        asm_reset($db, $id, (int) $_POST['user_id'], (int) $_SESSION['user_id'], (string) ($_POST['reason'] ?? ''));
        SessionModel::setFlash('success', 'One more attempt granted.');
    }
    header('Location: attempts.php?id=' . $id);
    exit();
}

$page_title = 'Attempts';
ob_start();
$results = asm_attempt_results($db, $id);
$pending = asm_pending_short_answers($db, $id);
$flash = SessionModel::getFlash('success') ?: SessionModel::getFlash('error');
?>
<?php if ($flash): ?><div class="alert alert-info"><?php echo $e($flash); ?></div><?php endif; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="fw-bold mb-0"><?php echo $e($assessment['title']); ?> — Attempts</h5>
    <a class="btn btn-sm btn-outline-secondary" href="edit.php?id=<?php echo $id; ?>">Back to settings</a>
</div>

<?php if ($pending): ?>
<div class="card-student p-3 p-md-4 mb-3">
    <h6 class="fw-bold mb-2">Pending short-answer grading</h6>
    <?php foreach ($pending as $p): ?>
    <form method="POST" class="border-bottom py-2 d-flex align-items-start gap-2"><?php echo csrf_field(); ?><input type="hidden" name="action" value="grade"><input type="hidden" name="answer_id" value="<?php echo (int) $p['id']; ?>">
        <div class="flex-grow-1">
            <div class="small fw-semibold"><?php echo $e($p['student_name']); ?> — attempt <?php echo (int) $p['attempt_no']; ?></div>
            <div class="small text-muted"><?php echo $e($p['question_text']); ?></div>
            <div class="small bg-light p-2 rounded"><?php echo $e($p['answer_text']); ?></div>
        </div>
        <input type="number" step="0.5" min="0" max="<?php echo $e($p['points']); ?>" name="points" class="form-control form-control-sm" style="width:90px" placeholder="/ <?php echo $e($p['points']); ?>" required>
        <button class="btn btn-sm btn-success">Save</button>
    </form>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card-student p-3 p-md-4">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Student</th><th>Attempt</th><th>Status</th><th>Score</th><th>Violations</th><th>Snapshots</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($results as $r): ?>
            <tr>
                <td><?php echo $e($r['student_name']); ?></td>
                <td><?php echo (int) $r['attempt_no']; ?></td>
                <td><span class="badge bg-<?php echo $r['status'] === 'graded' ? 'success' : ($r['status'] === 'in_progress' ? 'warning' : 'secondary'); ?>"><?php echo $e($r['status']); ?></span></td>
                <td><?php if ($r['score'] !== null): $pct = (float) $r['max_score'] > 0 ? ((float) $r['score'] / (float) $r['max_score']) * 100 : 0; $passed = $pct >= (float) $assessment['pass_percent']; ?>
                    <?php echo $e($r['score']); ?> / <?php echo $e($r['max_score']); ?>
                    <?php if ($r['status'] === 'graded'): ?><span class="badge bg-<?php echo $passed ? 'success' : 'danger'; ?>"><?php echo $passed ? 'Pass' : 'Fail'; ?></span><?php endif; ?>
                <?php else: ?>—<?php endif; ?></td>
                <td><?php echo (int) $r['violation_count']; ?></td>
                <td>
                    <?php $snaps = asm_snapshots($db, (int) $r['id']); ?>
                    <?php foreach (array_slice($snaps, 0, 4) as $s): ?>
                        <a href="/<?php echo $e($s['image_path']); ?>" target="_blank"><img src="/<?php echo $e($s['image_path']); ?>" style="width:32px;height:32px;object-fit:cover;border-radius:4px;margin-right:2px"></a>
                    <?php endforeach; ?>
                    <?php if (count($snaps) > 4): ?><span class="small text-muted">+<?php echo count($snaps) - 4; ?></span><?php endif; ?>
                </td>
                <td>
                    <form method="POST" class="d-flex gap-1" onsubmit="return confirm('Grant one more attempt to this student?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="reset"><input type="hidden" name="user_id" value="<?php echo (int) $r['user_id']; ?>">
                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason" style="width:120px">
                        <button class="btn btn-sm btn-outline-warning">Reset</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$results): ?><tr><td colspan="7" class="text-muted small">No attempts yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
