<?php
// public/admin/system/staff_emails.php — personal SMTP mailboxes for individual staff members
// (tutors, secretaries, interns/employees, admins). Each one is optional: leaving a staff member
// unconfigured just means their emails keep going out from the general mailbox.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/mail_settings.php';
require_once __DIR__ . '/../../../app/v1/services/Mailer.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';

Middleware::requireAdmin();

$nameSql = "COALESCE(NULLIF(TRIM(CONCAT_WS(' ', up.first_name, up.last_name)), ''), u.username)";

$staff = $pdo->query(
    "SELECT u.id, u.email, r.role_name, " . $nameSql . " AS full_name
     FROM users u
     JOIN roles r ON r.id = u.role_id
     LEFT JOIN user_profiles up ON up.user_id = u.id
     WHERE r.role_name IN ('tutor', 'secretary', 'employee', 'intern', 'admin', 'superadmin')
     ORDER BY r.role_name, full_name"
)->fetchAll(PDO::FETCH_ASSOC);

$userId = (int) ($_GET['user_id'] ?? 0);
$person = null;
foreach ($staff as $s) {
    if ((int) $s['id'] === $userId) { $person = $s; break; }
}

$error = null;
$testResult = null;

if ($person && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed. Please try again.';
    } else {
        $profile = mail_profile_for_user($userId);
        $r = mail_settings_save($pdo, $_POST, $profile);
        if (!$r['ok']) {
            $error = $r['error'];
        } else {
            $to = trim((string) ($_POST['test_to'] ?? ''));
            if ($to !== '') {
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    $error = 'Settings saved, but the test address is not a valid email.';
                } else {
                    $cfg = mail_cfg_for_user($userId);
                    $cfg['enabled'] = true;
                    $res = (new Mailer($cfg))->send($to, 'Test', 'Test email from ' . ($cfg['from_name'] ?? 'Dazu Training Institute'),
                        '<div style="font-family:Arial,sans-serif"><h3 style="color:#15a24a">Email is working</h3><p>This is a test message sent from ' . htmlspecialchars($person['full_name']) . "'s mailbox. If you can read this, the SMTP details are correct.</p></div>");
                    $testResult = ['ok' => !empty($res['ok']), 'message' => (string) ($res['message'] ?? ''), 'to' => $to];
                }
            }
            if (!$error) {
                SessionModel::setFlash('success', 'Email settings saved.' . ($testResult ? ($testResult['ok'] ? ' Test email sent to ' . htmlspecialchars($testResult['to']) . '.' : '') : ''));
                if ($testResult && !$testResult['ok']) {
                    SessionModel::setFlash('error', 'The test email FAILED: ' . htmlspecialchars($testResult['message']));
                }
                header('Location: staff_emails.php?user_id=' . $userId);
                exit();
            }
        }
    }
}

$flash = null;
if ($f = SessionModel::getFlash('success')) $flash = ['type' => 'success', 'msg' => $f];
elseif ($f = SessionModel::getFlash('error')) $flash = ['type' => 'error', 'msg' => $f];

$configured = [];
foreach ($staff as $s) {
    $saved = mail_settings_read(mail_profile_for_user((int) $s['id']));
    $configured[$s['id']] = trim((string) ($saved['host'] ?? '')) !== '' && trim((string) ($saved['username'] ?? '')) !== '' && !empty($saved['password']);
}

$saved = $person ? mail_settings_read(mail_profile_for_user($userId)) : [];
$isSet = $person ? ($configured[$userId] ?? false) : false;
$hasPassword = !empty($saved['password']);
$val = fn(string $k, $default = '') => htmlspecialchars((string) ($_POST[$k] ?? $saved[$k] ?? $default), ENT_QUOTES);
$enc = $_POST['encryption'] ?? (($saved['encryption'] ?? 'ssl') ?: 'none');
$enabled = $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['enabled']) : (($saved['enabled'] ?? '0') === '1');

$page_title = 'Staff Mailboxes';
$breadcrumbs = [['label' => 'Staff Mailboxes', 'active' => true]];
ob_start();
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h5 class="mb-1"><i class="fas fa-user-tag me-2"></i>Staff Mailboxes</h5>
        <div class="text-muted small">A personal mailbox for one staff member at a time. Leave someone unconfigured and their emails keep using the <a href="<?php echo url('admin/settings/mail.php'); ?>">general mailbox</a>.</div>
    </div>
</div>

<?php if ($flash): ?><div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'danger'; ?>"><?php echo $flash['msg']; ?></div><?php endif; ?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header fw-semibold">Staff</div>
      <div class="list-group list-group-flush" style="max-height:560px;overflow-y:auto;">
        <?php $lastRole = null; foreach ($staff as $s): ?>
          <?php if ($s['role_name'] !== $lastRole): $lastRole = $s['role_name']; ?>
            <div class="list-group-item bg-light small fw-semibold text-uppercase text-muted"><?php echo htmlspecialchars(ucfirst($lastRole)); ?></div>
          <?php endif; ?>
          <a href="staff_emails.php?user_id=<?php echo (int) $s['id']; ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $userId === (int) $s['id'] ? 'active' : ''; ?>">
            <span><?php echo htmlspecialchars($s['full_name']); ?><br><span class="small text-muted"><?php echo htmlspecialchars($s['email']); ?></span></span>
            <?php if (!empty($configured[$s['id']])): ?><span class="badge bg-success">Configured</span><?php endif; ?>
          </a>
        <?php endforeach; ?>
        <?php if (!$staff): ?><div class="list-group-item text-muted small">No staff accounts found.</div><?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <?php if (!$person): ?>
      <div class="card"><div class="card-body text-muted">Choose a staff member on the left to configure their mailbox.</div></div>
    <?php else: ?>
      <div class="card"><div class="card-header fw-semibold"><i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($person['full_name']); ?> &mdash; <?php echo htmlspecialchars($person['email']); ?></div><div class="card-body">
        <p class="text-muted small"><?php if ($isSet): ?><span class="badge bg-success">Configured</span><?php else: ?><span class="badge bg-secondary">Not configured &mdash; using the general mailbox</span><?php endif; ?></p>
        <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <?php if (!empty($saved['password_unreadable'])): ?><div class="alert alert-warning">The saved password could not be read (its encryption key is missing). Enter the password again and save.</div><?php endif; ?>
        <form method="POST" autocomplete="off"><?php echo csrf_field(); ?>
          <div class="row g-3">
            <div class="col-md-8"><label class="form-label">SMTP host</label><input name="host" class="form-control" value="<?php echo $val('host', 'smtp.hostinger.com'); ?>" placeholder="smtp.hostinger.com" required></div>
            <div class="col-md-4"><label class="form-label">Port</label><input name="port" type="number" class="form-control" value="<?php echo $val('port', 465); ?>" min="1" max="65535" required></div>
            <div class="col-md-4"><label class="form-label">Encryption</label>
              <select name="encryption" class="form-select">
                <option value="ssl" <?php echo $enc === 'ssl' ? 'selected' : ''; ?>>SSL (port 465)</option>
                <option value="tls" <?php echo $enc === 'tls' ? 'selected' : ''; ?>>TLS (port 587)</option>
                <option value="none" <?php echo $enc === 'none' ? 'selected' : ''; ?>>None</option>
              </select></div>
            <div class="col-md-8"><label class="form-label">Username <span class="text-muted small">(their full mailbox address)</span></label><input name="username" class="form-control" value="<?php echo $val('username', $person['email']); ?>" autocomplete="off" required></div>
            <div class="col-12"><label class="form-label">Password <span class="text-muted small">(the Hostinger mailbox password)</span></label>
              <input name="password" type="password" class="form-control" autocomplete="new-password" placeholder="<?php echo $hasPassword ? '•••••••• saved. Leave blank to keep it' : 'mailbox password'; ?>" <?php echo $hasPassword ? '' : 'required'; ?>>
              <div class="form-text">Stored encrypted. It is never shown again after saving.</div></div>
            <div class="col-md-6"><label class="form-label">"From" email</label><input name="from_email" type="email" class="form-control" value="<?php echo $val('from_email', $person['email']); ?>" placeholder="<?php echo htmlspecialchars($person['email']); ?>"></div>
            <div class="col-md-6"><label class="form-label">"From" name</label><input name="from_name" class="form-control" value="<?php echo $val('from_name', $person['full_name']); ?>" maxlength="100"></div>
            <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="enabled" value="1" id="en" <?php echo $enabled ? 'checked' : ''; ?>><label class="form-check-label" for="en">Use this mailbox for <?php echo htmlspecialchars($person['full_name']); ?>'s emails</label></div></div>
            <div class="col-12"><hr class="my-1"><label class="form-label mt-2">Send a test email to <span class="text-muted small">(optional; verifies the details right now)</span></label>
              <input name="test_to" type="email" class="form-control" value="<?php echo htmlspecialchars((string) ($_POST['test_to'] ?? ($_SESSION['email'] ?? '')), ENT_QUOTES); ?>" placeholder="you@example.com"></div>
          </div>
          <button class="btn btn-primary mt-3"><i class="fas fa-paper-plane me-1"></i>Save and send test</button>
          <div class="form-text mt-1">Leave the test address empty to only save.</div>
        </form>
      </div></div>
    <?php endif; ?>
  </div>
</div>
<?php $content = ob_get_clean(); require __DIR__ . '/../../templates/admin/layout.php';
