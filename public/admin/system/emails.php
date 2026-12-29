<?php
// public/admin/system/emails.php — dedicated SMTP mailboxes for specific kinds of outgoing email
// (admissions, finance, admin documents), on top of the one general mailbox at admin/settings/mail.php.
// Leaving a profile unconfigured here just means the general mailbox keeps handling that kind of email.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/mail_settings.php';
require_once __DIR__ . '/../../../app/v1/services/Mailer.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';

Middleware::requireAdmin();

$profiles = [
    'admissions' => ['label' => 'Admissions', 'email' => 'admissions@dazu.ac.ke', 'desc' => 'New-student registration emails: sign-in credentials and the admission letter.'],
    'finance'    => ['label' => 'Finance', 'email' => 'finance@dazu.ac.ke', 'desc' => 'Payment receipt emails.'],
    'admin_docs' => ['label' => 'Admin documents', 'email' => 'admin@dazu.ac.ke', 'desc' => 'The "resend academic documents" admin feature (brochure, admission letter, recommendation letter, certificate, transcript).'],
];
$profile = $_GET['profile'] ?? 'admissions';
if (!isset($profiles[$profile])) {
    $profile = 'admissions';
}

$error = null;
$testResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed. Please try again.';
    } else {
        $r = mail_settings_save($pdo, $_POST, $profile);
        if (!$r['ok']) {
            $error = $r['error'];
        } else {
            $to = trim((string) ($_POST['test_to'] ?? ''));
            if ($to !== '') {
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    $error = 'Settings saved, but the test address is not a valid email.';
                } else {
                    $cfg = mail_cfg_for($profile);
                    $cfg['enabled'] = true;
                    $res = (new Mailer($cfg))->send($to, 'Test', 'Test email from ' . ($cfg['from_name'] ?? 'Dazu Training Institute'),
                        '<div style="font-family:Arial,sans-serif"><h3 style="color:#15a24a">Email is working</h3><p>This is a test message sent from the ' . htmlspecialchars($profiles[$profile]['label']) . ' mailbox. If you can read this, the SMTP details are correct.</p></div>');
                    $testResult = ['ok' => !empty($res['ok']), 'message' => (string) ($res['message'] ?? ''), 'to' => $to];
                }
            }
            if (!$error) {
                SessionModel::setFlash('success', 'Email settings saved.' . ($testResult ? ($testResult['ok'] ? ' Test email sent to ' . htmlspecialchars($testResult['to']) . '.' : '') : ''));
                if ($testResult && !$testResult['ok']) {
                    SessionModel::setFlash('error', 'The test email FAILED: ' . htmlspecialchars($testResult['message']));
                }
                header('Location: emails.php?profile=' . urlencode($profile));
                exit();
            }
        }
    }
}

$flash = null;
if ($f = SessionModel::getFlash('success')) $flash = ['type' => 'success', 'msg' => $f];
elseif ($f = SessionModel::getFlash('error')) $flash = ['type' => 'error', 'msg' => $f];

$saved = mail_settings_read($profile);
$isSet = trim((string) ($saved['host'] ?? '')) !== '' && trim((string) ($saved['username'] ?? '')) !== '' && !empty($saved['password']);
$hasPassword = !empty($saved['password']);
$val = fn(string $k, $default = '') => htmlspecialchars((string) ($_POST[$k] ?? $saved[$k] ?? $default), ENT_QUOTES);
$enc = $_POST['encryption'] ?? (($saved['encryption'] ?? 'ssl') ?: 'none');
$enabled = $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['enabled']) : (($saved['enabled'] ?? '0') === '1');

$page_title = 'Email Accounts';
$breadcrumbs = [['label' => 'Email Accounts', 'active' => true]];
ob_start();
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h5 class="mb-1"><i class="fas fa-at me-2"></i>Email Accounts</h5>
        <div class="text-muted small">Dedicated mailboxes for specific kinds of outgoing email. Leave one unconfigured and it falls back to the <a href="<?php echo url('admin/settings/mail.php'); ?>">general mailbox</a>.</div>
    </div>
</div>

<ul class="nav nav-tabs mb-3">
    <?php foreach ($profiles as $key => $p): ?>
        <li class="nav-item"><a class="nav-link <?php echo $profile === $key ? 'active' : ''; ?>" href="emails.php?profile=<?php echo urlencode($key); ?>"><?php echo htmlspecialchars($p['label']); ?></a></li>
    <?php endforeach; ?>
</ul>

<?php if ($flash): ?><div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'danger'; ?>"><?php echo $flash['msg']; ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if (!empty($saved['password_unreadable'])): ?><div class="alert alert-warning">The saved password could not be read (its encryption key is missing). Enter the password again and save.</div><?php endif; ?>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card"><div class="card-header fw-semibold"><i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($profiles[$profile]['label']); ?> &mdash; <?php echo htmlspecialchars($profiles[$profile]['email']); ?></div><div class="card-body">
      <p class="text-muted small"><?php echo htmlspecialchars($profiles[$profile]['desc']); ?>
        <?php if ($isSet): ?><span class="badge bg-success">Configured</span><?php else: ?><span class="badge bg-secondary">Not configured &mdash; using the general mailbox</span><?php endif; ?></p>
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
          <div class="col-md-8"><label class="form-label">Username <span class="text-muted small">(the full mailbox address, e.g. <?php echo htmlspecialchars($profiles[$profile]['email']); ?>)</span></label><input name="username" class="form-control" value="<?php echo $val('username', $profiles[$profile]['email']); ?>" autocomplete="off" required></div>
          <div class="col-12"><label class="form-label">Password <span class="text-muted small">(the Hostinger mailbox password)</span></label>
            <input name="password" type="password" class="form-control" autocomplete="new-password" placeholder="<?php echo $hasPassword ? '•••••••• saved. Leave blank to keep it' : 'mailbox password'; ?>" <?php echo $hasPassword ? '' : 'required'; ?>>
            <div class="form-text">Stored encrypted. It is never shown again after saving.</div></div>
          <div class="col-md-6"><label class="form-label">"From" email</label><input name="from_email" type="email" class="form-control" value="<?php echo $val('from_email', $profiles[$profile]['email']); ?>" placeholder="<?php echo htmlspecialchars($profiles[$profile]['email']); ?>"></div>
          <div class="col-md-6"><label class="form-label">"From" name</label><input name="from_name" class="form-control" value="<?php echo $val('from_name', 'Dazu Training Institute ' . $profiles[$profile]['label']); ?>" maxlength="100"></div>
          <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="enabled" value="1" id="en" <?php echo $enabled ? 'checked' : ''; ?>><label class="form-check-label" for="en">Use this mailbox for <?php echo htmlspecialchars(strtolower($profiles[$profile]['label'])); ?> emails</label></div></div>
          <div class="col-12"><hr class="my-1"><label class="form-label mt-2">Send a test email to <span class="text-muted small">(optional; verifies the details right now)</span></label>
            <input name="test_to" type="email" class="form-control" value="<?php echo htmlspecialchars((string)($_POST['test_to'] ?? ($_SESSION['email'] ?? '')), ENT_QUOTES); ?>" placeholder="you@example.com"></div>
        </div>
        <button class="btn btn-primary mt-3"><i class="fas fa-paper-plane me-1"></i>Save and send test</button>
        <div class="form-text mt-1">Leave the test address empty to only save.</div>
      </form>
    </div></div>
  </div>
  <div class="col-lg-4">
    <div class="card"><div class="card-header fw-semibold">Hostinger mailbox setup</div><div class="card-body small">
      <p class="mb-2">Host <code>smtp.hostinger.com</code>, port <code>465</code> with SSL (or port <code>587</code> with TLS). Username is the full mailbox address (e.g. <?php echo htmlspecialchars($profiles[$profile]['email']); ?>), password is that mailbox's own password (set it in Hostinger → Emails if you haven't already).</p>
      <p class="mb-0 text-muted">If the test fails, the exact reason from the mail server is shown, so you can correct it here without touching any files.</p>
    </div></div>
  </div>
</div>
<?php $content = ob_get_clean(); require __DIR__ . '/../../templates/admin/layout.php';
