<?php
// public/tutor/assessments/edit.php — settings for one assessment: title, timing, attempts, rules.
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
    } elseif (($_POST['action'] ?? '') === 'delete') {
        asm_delete($db, $id, $tutorId);
        SessionModel::setFlash('success', 'Assessment deleted.');
        header('Location: index.php');
        exit();
    } else {
        asm_update($db, $id, $tutorId, [
            'course_id' => $_POST['course_id'] !== '' ? (int) $_POST['course_id'] : null,
            'title' => $_POST['title'] ?? '',
            'instructions' => $_POST['instructions'] ?? '',
            'rules' => $_POST['rules'] ?? '',
            'time_limit_minutes' => $_POST['time_limit_minutes'] ?? 60,
            'max_attempts' => $_POST['max_attempts'] ?? 3,
            'open_at' => $_POST['open_at'] ?? null,
            'close_at' => $_POST['close_at'] ?? null,
            'shuffle_questions' => !empty($_POST['shuffle_questions']),
            'audience' => $_POST['audience'] ?? 'all',
            'pass_percent' => $_POST['pass_percent'] ?? 70,
            'target_user_ids' => $_POST['target_user_ids'] ?? [],
        ]);
        SessionModel::setFlash('success', 'Saved.');
    }
    header('Location: edit.php?id=' . $id);
    exit();
}

$assessment = asm_get($db, $id);
$page_title = 'Edit Assessment';
ob_start();
$flash = SessionModel::getFlash('success') ?: SessionModel::getFlash('error');
$students = asm_tutor_students($db, $tutorId);
$targetIds = asm_targets($db, $id);
?>
<?php if ($flash): ?><div class="alert alert-info"><?php echo $e($flash); ?></div><?php endif; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="fw-bold mb-0"><?php echo $e($assessment['title']); ?></h5>
    <div><a class="btn btn-sm btn-outline-secondary" href="questions.php?id=<?php echo $id; ?>">Questions (<?php echo asm_question_count($db, $id); ?>)</a>
         <a class="btn btn-sm btn-outline-secondary" href="attempts.php?id=<?php echo $id; ?>">Attempts</a>
         <a class="btn btn-sm btn-outline-secondary" href="index.php">Back</a></div>
</div>
<form method="POST" class="card-student p-3 p-md-4">
    <?php echo csrf_field(); ?>
    <div class="mb-3"><label class="form-label small fw-semibold">Title</label>
        <input type="text" name="title" class="form-control" value="<?php echo $e($assessment['title']); ?>" required></div>
    <div class="mb-3"><label class="form-label small fw-semibold">Course ID (leave blank to apply to all your students)</label>
        <input type="number" name="course_id" class="form-control" value="<?php echo $e($assessment['course_id']); ?>" style="max-width:200px"></div>
    <div class="mb-3"><label class="form-label small fw-semibold">Instructions (shown before the rules)</label>
        <textarea name="instructions" class="form-control" rows="2"><?php echo $e($assessment['instructions']); ?></textarea></div>
    <div class="row g-3 mb-3">
        <div class="col-md-3"><label class="form-label small fw-semibold">Time limit (minutes)</label>
            <input type="number" name="time_limit_minutes" class="form-control" value="<?php echo (int) $assessment['time_limit_minutes']; ?>" min="1" required></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Max attempts</label>
            <input type="number" name="max_attempts" class="form-control" value="<?php echo (int) $assessment['max_attempts']; ?>" min="1" required></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Pass mark (%)</label>
            <input type="number" step="0.5" name="pass_percent" class="form-control" value="<?php echo $e($assessment['pass_percent']); ?>" min="1" max="100" required></div>
        <div class="col-md-3"><label class="form-label small fw-semibold d-block">&nbsp;</label>
            <div class="form-check mt-2"><input type="checkbox" class="form-check-input" name="shuffle_questions" id="sq" <?php echo $assessment['shuffle_questions'] ? 'checked' : ''; ?>>
                <label class="form-check-label small" for="sq">Shuffle question order per student</label></div></div>
    </div>
    <div class="mb-3">
        <label class="form-label small fw-semibold">Who can see this assessment</label>
        <div class="d-flex gap-3 mb-2">
            <div class="form-check"><input class="form-check-input" type="radio" name="audience" id="audAll" value="all" <?php echo $assessment['audience'] === 'all' ? 'checked' : ''; ?> onclick="asmAud()"><label class="form-check-label small" for="audAll">All my students</label></div>
            <div class="form-check"><input class="form-check-input" type="radio" name="audience" id="audCourse" value="course" <?php echo $assessment['audience'] === 'course' ? 'checked' : ''; ?> onclick="asmAud()"><label class="form-check-label small" for="audCourse">Only students in the Course ID above</label></div>
            <div class="form-check"><input class="form-check-input" type="radio" name="audience" id="audStudents" value="students" <?php echo $assessment['audience'] === 'students' ? 'checked' : ''; ?> onclick="asmAud()"><label class="form-check-label small" for="audStudents">Only the students I pick</label></div>
        </div>
        <div id="audPicker" class="border rounded p-2" style="max-height:220px;overflow:auto;<?php echo $assessment['audience'] === 'students' ? '' : 'display:none'; ?>">
            <?php foreach ($students as $s): ?>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="target_user_ids[]" value="<?php echo (int) $s['user_id']; ?>" <?php echo in_array((int) $s['user_id'], $targetIds, true) ? 'checked' : ''; ?>>
                    <label class="form-check-label small"><?php echo $e($s['name']); ?></label></div>
            <?php endforeach; ?>
            <?php if (!$students): ?><div class="text-muted small">No students yet.</div><?php endif; ?>
        </div>
        <script>function asmAud(){document.getElementById('audPicker').style.display = document.getElementById('audStudents').checked ? '' : 'none';}</script>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Opens at</label>
            <input type="datetime-local" name="open_at" class="form-control" value="<?php echo $e($assessment['open_at'] ? str_replace(' ', 'T', substr($assessment['open_at'], 0, 16)) : ''); ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Closes at (optional)</label>
            <input type="datetime-local" name="close_at" class="form-control" value="<?php echo $e($assessment['close_at'] ? str_replace(' ', 'T', substr($assessment['close_at'], 0, 16)) : ''); ?>"></div>
    </div>
    <div class="mb-3"><label class="form-label small fw-semibold">Rules (students must accept these before starting)</label>
        <textarea name="rules" class="form-control" rows="6"><?php echo $e($assessment['rules']); ?></textarea></div>
    <button class="btn btn-success">Save</button>
</form>
<form method="POST" class="mt-2" onsubmit="return confirm('Delete this assessment? This removes all its questions and every student\'s attempts/scores — this cannot be undone.');">
    <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete">
    <button class="btn btn-sm btn-outline-danger">Delete this assessment</button>
</form>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
