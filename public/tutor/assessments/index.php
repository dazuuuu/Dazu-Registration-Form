<?php
// public/tutor/assessments/index.php — tutor's proctored course assessments: list, create, publish.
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

if (!asm_installed($db)) {
    $page_title = 'Assessments';
    ob_start();
    echo '<div class="card-student p-3"><div class="alert alert-warning mb-0">Not set up yet. Ask the office to run System Updates.</div></div>';
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/tutor/layout.php';
    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Your session expired. Please try again.');
    } elseif (($_POST['action'] ?? '') === 'create') {
        $title = trim((string) ($_POST['title'] ?? ''));
        if ($title === '') {
            SessionModel::setFlash('error', 'Title is required.');
        } else {
            $id = asm_create($db, $tutorId, ['title' => $title, 'time_limit_minutes' => 60, 'max_attempts' => 3, 'shuffle_questions' => 1]);
            header('Location: edit.php?id=' . $id);
            exit();
        }
    } elseif (($_POST['action'] ?? '') === 'publish') {
        $id = (int) ($_POST['id'] ?? 0);
        $r = asm_publish($db, $id, $tutorId);
        SessionModel::setFlash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Published — students can now see it (once open).' : $r['error']);
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $ok = asm_delete($db, $id, $tutorId);
        SessionModel::setFlash($ok ? 'success' : 'error', $ok ? 'Assessment deleted, along with all its questions and attempts.' : 'Could not delete that assessment.');
    }
    header('Location: index.php');
    exit();
}

$page_title = 'Assessments';
ob_start();
$assessments = asm_list_for_tutor($db, $tutorId);
$flash = SessionModel::getFlash('success') ?: SessionModel::getFlash('error');
?>
<?php if ($flash): ?><div class="alert alert-info"><?php echo $e($flash); ?></div><?php endif; ?>

<div class="card-student p-3 p-md-4 mb-3">
    <h5 class="fw-bold mb-2"><i class="fas fa-user-shield text-success me-2"></i>Proctored Assessments</h5>
    <p class="small text-muted mb-3">Build a final assessment (minimum 30 questions), set when it opens, how long students get, and how many attempts. Students sit it in a locked-down, webcam-monitored view.</p>
    <form method="POST" class="d-flex gap-2"><?php echo csrf_field(); ?><input type="hidden" name="action" value="create">
        <input type="text" name="title" class="form-control" placeholder="New assessment title, e.g. Final Assessment — Web Development" required>
        <button class="btn btn-success flex-shrink-0"><i class="fas fa-plus me-1"></i>Create</button>
    </form>
</div>

<div class="card-student p-3 p-md-4">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Title</th><th>Status</th><th>Questions</th><th>Opens</th><th>Attempts</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($assessments as $a): ?>
            <tr>
                <td><a href="edit.php?id=<?php echo (int) $a['id']; ?>"><?php echo $e($a['title']); ?></a></td>
                <td><span class="badge bg-<?php echo $a['status'] === 'published' ? 'success' : 'secondary'; ?>"><?php echo $e($a['status']); ?></span></td>
                <td><?php echo (int) $a['question_count']; ?> / 30 min</td>
                <td class="small text-muted"><?php echo $e($a['open_at'] ?: 'not set'); ?></td>
                <td><?php echo (int) $a['max_attempts']; ?></td>
                <td class="text-end">
                    <a class="btn btn-sm btn-outline-secondary" href="questions.php?id=<?php echo (int) $a['id']; ?>">Questions</a>
                    <a class="btn btn-sm btn-outline-secondary" href="attempts.php?id=<?php echo (int) $a['id']; ?>">Attempts</a>
                    <?php if ($a['status'] !== 'published'): ?>
                        <form method="POST" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="action" value="publish"><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
                            <button class="btn btn-sm btn-success">Publish</button>
                        </form>
                    <?php endif; ?>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this assessment? This removes all its questions and every student\'s attempts/scores — this cannot be undone.');">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$assessments): ?><tr><td colspan="6" class="text-muted small">No assessments yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
