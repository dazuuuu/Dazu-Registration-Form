<?php
// public/tutor/assessments/questions.php — add questions manually, or upload a template document to extract them.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/TutorModel.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/AssessmentService.php';
require_once __DIR__ . '/../../../app/v1/services/AssessmentDocParser.php';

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
        header('Location: questions.php?id=' . $id);
        exit();
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'add') {
        $type = (string) ($_POST['type'] ?? 'mcq');
        $text = trim((string) ($_POST['question_text'] ?? ''));
        $points = (float) ($_POST['points'] ?? 1);
        $options = [];
        if (in_array($type, ['mcq', 'multi_select'], true)) {
            foreach ((array) ($_POST['option_text'] ?? []) as $i => $t) {
                $t = trim((string) $t);
                if ($t === '') continue;
                $options[] = ['text' => $t, 'correct' => in_array((string) $i, (array) ($_POST['correct'] ?? []), true)];
            }
        }
        if ($text === '') {
            SessionModel::setFlash('error', 'Question text is required.');
        } else {
            asm_add_question($db, $id, $type, $text, $points, $options, 'manual');
            SessionModel::setFlash('success', 'Question added.');
        }
    } elseif ($action === 'delete') {
        asm_delete_question($db, (int) ($_POST['question_id'] ?? 0));
        SessionModel::setFlash('success', 'Question removed.');
    } elseif ($action === 'upload') {
        if (empty($_FILES['doc']['tmp_name']) || !is_uploaded_file($_FILES['doc']['tmp_name'])) {
            SessionModel::setFlash('error', 'Choose a file to upload.');
        } else {
            try {
                $parsed = asm_parse_document($_FILES['doc']['tmp_name']);
                foreach ($parsed as $q) {
                    asm_add_question($db, $id, $q['type'], $q['text'], 1, $q['options'], 'document');
                }
                SessionModel::setFlash('success', count($parsed) . ' question(s) extracted — review them below before publishing.');
            } catch (Throwable $ex) {
                SessionModel::setFlash('error', $ex->getMessage());
            }
        }
    }
    header('Location: questions.php?id=' . $id);
    exit();
}

$page_title = 'Questions';
ob_start();
$questions = asm_questions($db, $id);
$flash = SessionModel::getFlash('success') ?: SessionModel::getFlash('error');
?>
<?php if ($flash): ?><div class="alert alert-info"><?php echo $e($flash); ?></div><?php endif; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="fw-bold mb-0"><?php echo $e($assessment['title']); ?> — Questions (<?php echo count($questions); ?> / 30 min)</h5>
    <a class="btn btn-sm btn-outline-secondary" href="edit.php?id=<?php echo $id; ?>">Back to settings</a>
</div>

<div class="card-student p-3 p-md-4 mb-3">
    <h6 class="fw-bold mb-2">Upload a document</h6>
    <p class="small text-muted">Use the template pattern: a line like <code>Q1. Your question [TYPE: mcq]</code>, followed by options <code>A) text</code> (mark the correct one(s) with a trailing <code>*</code>). Types: <code>mcq</code>, <code>multi_select</code>, <code>short</code>. Extracted questions are added as drafts here for you to check before publishing — nothing publishes automatically. <a href="<?php echo url('assets/templates/assessment_question_template.txt'); ?>" download>Download the template (.txt)</a> — a Word <code>.docx</code> saved with the same lines works too.</p>
    <form method="POST" enctype="multipart/form-data" class="d-flex gap-2"><?php echo csrf_field(); ?><input type="hidden" name="action" value="upload">
        <input type="file" name="doc" accept=".docx,.txt" class="form-control" required>
        <button class="btn btn-outline-success flex-shrink-0">Extract questions</button>
    </form>
</div>

<div class="card-student p-3 p-md-4 mb-3">
    <h6 class="fw-bold mb-2">Add a question manually</h6>
    <form method="POST" id="qForm"><?php echo csrf_field(); ?><input type="hidden" name="action" value="add">
        <div class="row g-2 mb-2">
            <div class="col-md-3"><select name="type" id="qType" class="form-select form-select-sm" onchange="asmToggleOpts()">
                <option value="mcq">Multiple choice (single answer)</option>
                <option value="multi_select">Multiple select</option>
                <option value="short_answer">Short answer (typed, manually graded)</option>
            </select></div>
            <div class="col-md-2"><input type="number" step="0.5" name="points" class="form-control form-control-sm" value="1" placeholder="Points"></div>
            <div class="col-md-7"><input type="text" name="question_text" class="form-control form-control-sm" placeholder="Question text" required></div>
        </div>
        <div id="qOpts">
            <?php for ($i = 0; $i < 4; $i++): ?>
            <div class="input-group input-group-sm mb-1">
                <span class="input-group-text"><input type="checkbox" name="correct[]" value="<?php echo $i; ?>"></span>
                <input type="text" name="option_text[]" class="form-control" placeholder="Option <?php echo $e(chr(65 + $i)); ?>">
            </div>
            <?php endfor; ?>
        </div>
        <button class="btn btn-sm btn-success mt-1">Add question</button>
    </form>
    <script>
    function asmToggleOpts(){document.getElementById('qOpts').style.display = document.getElementById('qType').value === 'short_answer' ? 'none' : '';}
    </script>
</div>

<div class="card-student p-3 p-md-4">
    <?php foreach ($questions as $i => $q): ?>
    <div class="border-bottom pb-2 mb-2">
        <div class="d-flex justify-content-between">
            <div><span class="badge bg-secondary me-2"><?php echo $i + 1; ?></span><span class="badge bg-light text-dark border me-2"><?php echo $e($q['type']); ?></span><?php echo $e($q['points']); ?> pt<?php if ($q['source'] === 'document'): ?> <span class="badge bg-warning text-dark">from document — review</span><?php endif; ?></div>
            <form method="POST" onsubmit="return confirm('Remove this question?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="question_id" value="<?php echo (int) $q['id']; ?>">
                <button class="btn btn-sm btn-link text-danger p-0">Remove</button></form>
        </div>
        <div class="small"><?php echo $e($q['question_text']); ?></div>
        <?php if ($q['options']): ?>
        <ul class="small text-muted mb-0">
            <?php foreach ($q['options'] as $o): ?><li><?php echo $e($o['option_text']); ?><?php if ($o['is_correct']): ?> <span class="text-success">(correct)</span><?php endif; ?></li><?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php if (!$questions): ?><div class="text-muted small">No questions yet.</div><?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
