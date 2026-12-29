<?php
// Admin: resend a student's academic documents (brochure, admission letter, recommendation letter,
// certificate, transcript) in one email, from the admin-documents mailbox (admin@dazu.ac.ke).
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/StudentModel.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/StudentNotifier.php';
require_once __DIR__ . '/../../../app/v1/services/AdmissionLetterGenerator.php';
require_once __DIR__ . '/../../../app/v1/services/CourseBrochureGenerator.php';
require_once __DIR__ . '/../../../app/v1/services/RecommendationService.php';
require_once __DIR__ . '/../../../app/v1/services/TranscriptService.php';
require_once __DIR__ . '/../../../app/v1/helpers/certificate_pdf.php';
require_once __DIR__ . '/../../../app/v1/helpers/transcript_pdf.php';

use Models\Connection;
use Models\StudentModel;

Middleware::requireAdmin();

$pdo = Connection::getInstance()->getConnection();
$studentModel = new StudentModel($pdo);
$id = (int) ($_GET['id'] ?? 0);
$reg = $studentModel->getById($id);
if (!$reg) {
    SessionModel::setFlash('error', 'Student record not found.');
    header('Location: ' . url('admin/students/index.php')); exit();
}
$course = $reg['course_id'] ? $pdo->query("SELECT * FROM courses WHERE id = " . (int) $reg['course_id'])->fetch(PDO::FETCH_ASSOC) : null;
$self = basename($_SERVER['PHP_SELF']) . '?id=' . $id;

/** What's available to resend for this student right now, each with a callable that returns PDF bytes. */
function docs_available(PDO $pdo, array $reg, ?array $course): array
{
    $docs = [];

    if ($course) {
        $docs['brochure'] = ['label' => 'Course brochure', 'file' => CourseBrochureGenerator::fileName($course), 'check' => fn() => CourseBrochureGenerator::pdf($course)];
    }

    $docs['admission_letter'] = ['label' => 'Admission letter', 'file' => AdmissionLetterGenerator::fileName($reg), 'check' => fn() => AdmissionLetterGenerator::pdf($reg, $course ?: [])];

    $lor = lor_get_by_reg($pdo, (int) $reg['id']);
    if ($lor) {
        $docs['recommendation'] = ['label' => 'Recommendation letter', 'file' => lor_pdf_filename($lor), 'check' => fn() => lor_pdf_bytes($lor)];
    }

    $st = $pdo->prepare("SELECT id FROM certificates WHERE registration_id = ? AND status <> 'withdrawn' LIMIT 1");
    $st->execute([(int) $reg['id']]);
    if ($certId = $st->fetchColumn()) {
        require_once __DIR__ . '/../../../app/v1/models/CertificateModel.php';
        $cert = (new \Models\CertificateModel($pdo))->getCertificateById((int) $certId);
        if ($cert) {
            $docs['certificate'] = ['label' => 'Certificate', 'file' => 'Certificate_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) $cert['certificate_no']) . '.pdf', 'check' => fn() => cert_pdf_bytes($cert)];
        }
    }

    if (!empty($reg['user_id']) && $reg['course_id'] && tr_installed($pdo)) {
        $released = tr_released($pdo, (int) $reg['user_id'], (int) $reg['course_id']);
        if ($released) {
            $docs['transcript'] = ['label' => 'Transcript', 'file' => 'Transcript-' . $released['transcript_no'] . '.pdf', 'check' => fn() => tr_pdf(tr_print_data($pdo, $released, null))];
        }
    }

    return $docs;
}

$available = docs_available($pdo, $reg, $course);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Your session expired. Please try again.');
        header('Location: ' . $self); exit();
    }
    $chosen = array_intersect((array) ($_POST['docs'] ?? []), array_keys($available));
    if (!$chosen) {
        SessionModel::setFlash('error', 'Choose at least one document to resend.');
        header('Location: ' . $self); exit();
    }
    $attachments = [];
    $temps = [];
    foreach ($chosen as $key) {
        try {
            $bytes = ($available[$key]['check'])();
        } catch (\Throwable $e) {
            $bytes = null;
        }
        if (!$bytes) continue;
        $tmp = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($tmp, $bytes);
        $temps[] = $tmp;
        $attachments[] = ['path' => $tmp, 'name' => $available[$key]['file']];
    }
    if (!$attachments) {
        SessionModel::setFlash('error', 'Those documents could not be generated right now.');
        header('Location: ' . $self); exit();
    }
    $res = (new \StudentNotifier($pdo))->sendDocumentsBundle($reg, $attachments);
    foreach ($temps as $t) @unlink($t);
    SessionModel::setFlash($res['ok'] ? 'success' : 'error', $res['ok']
        ? 'Sent ' . count($attachments) . ' document(s) to ' . htmlspecialchars((string) $reg['email']) . '.'
        : ($res['message'] ?? 'Could not send the email.'));
    header('Location: ' . $self); exit();
}

$flash = null;
if ($f = SessionModel::getFlash('success')) $flash = ['type' => 'success', 'msg' => $f];
elseif ($f = SessionModel::getFlash('error')) $flash = ['type' => 'error', 'msg' => $f];

$page_title = 'Resend Academic Documents';
$breadcrumbs = [['label' => 'Students', 'url' => url('admin/students/index.php')], ['label' => (string) $reg['full_name'], 'url' => url('admin/students/view.php?id=' . $id)], ['label' => 'Resend Documents', 'active' => true]];

ob_start();
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h5 class="mb-1"><i class="fas fa-file-export me-2"></i>Resend academic documents</h5>
        <div class="text-muted small"><?php echo htmlspecialchars((string) $reg['full_name']); ?> &middot; <?php echo htmlspecialchars((string) $reg['email']); ?></div>
    </div>
    <a href="<?php echo url('admin/students/view.php?id=' . $id); ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Back to student</a>
</div>

<?php if ($flash): ?><div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'danger'; ?>"><?php echo $flash['msg']; ?></div><?php endif; ?>

<div class="card">
    <div class="card-body">
        <?php if (!$available): ?>
            <p class="text-muted mb-0">No documents are available to resend for this student yet.</p>
        <?php else: ?>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <p class="small text-muted">Select which documents to send &mdash; they'll go out as one email, from <strong>admin@dazu.ac.ke</strong>.</p>
                <?php foreach ($available as $key => $d): ?>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="docs[]" value="<?php echo htmlspecialchars($key); ?>" id="doc_<?php echo htmlspecialchars($key); ?>" checked>
                        <label class="form-check-label" for="doc_<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($d['label']); ?></label>
                    </div>
                <?php endforeach; ?>
                <button class="btn btn-primary mt-2"><i class="fas fa-paper-plane me-1"></i>Resend selected</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/admin/layout.php';
