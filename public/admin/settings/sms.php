<?php
// public/admin/settings/sms.php — Taifa Mobile SMS gateway credentials for every SMS the system sends.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/helpers/sms_settings.php';
require_once __DIR__ . '/../../../app/v1/services/SmsService.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';

Middleware::requireAdmin();

$error = null;
$testResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed. Please try again.';
    } else {
        $r = sms_settings_save($pdo, $_POST);
        if (!$r['ok']) {
            $error = $r['error'];
        } else {
            $to = trim((string) ($_POST['test_to'] ?? ''));
            if ($to !== '') {
                if (SmsService::normalizePhone($to) === null) {
                    $error = 'Settings saved, but the test number is not a valid Kenyan mobile number.';
                } else {
                    $cfg = require __DIR__ . '/../../../app/v1/config/sms.php';
                    $cfg['enabled'] = true;
                    $res = (new SmsService($cfg))->send($to, 'Test message from ' . ($cfg['sender_name'] ?: 'Dazu Training Institute') . ' — SMS is working.');
                    $testResult = ['ok' => !empty($res['ok']), 'message' => (string) ($res['message'] ?? ''), 'to' => $to];
                }
            }
            if (!$error) {
                SessionModel::setFlash('success', 'SMS settings saved.' . ($testResult ? ($testResult['ok'] ? ' Test message sent to ' . htmlspecialchars($testResult['to']) . '.' : '') : ''));
                if ($testResult && !$testResult['ok']) {
                    SessionModel::setFlash('error', 'The test SMS FAILED: ' . htmlspecialchars($testResult['message']));
                }
                header('Location: sms.php');
                exit();
            }
        }
    }
}

$cfg = require __DIR__ . '/../../../app/v1/config/sms.php';
$saved = sms_settings_read();
$hasKey = (string) ($cfg['api_key'] ?? '') !== '';
$isSet = $hasKey && trim((string) ($cfg['sender_name'] ?? '')) !== '';
$val = fn(string $k, $default = '') => htmlspecialchars((string) ($_POST[$k] ?? $cfg[$k] ?? $default), ENT_QUOTES);
$enabled = $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['enabled']) : !empty($cfg['enabled']);

$balance = null;
if ($isSet) {
    $b = (new SmsService(array_merge($cfg, ['enabled' => true])))->checkBalance();
    if (!empty($b['ok'])) {
        $balance = $b['balance'];
    }
}

$page_title = 'SMS settings';
$breadcrumbs = [['label' => 'Settings', 'url' => url('admin/settings/index.php')], ['label' => 'SMS', 'active' => true]];
ob_start();
?>
<?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if (!empty($saved['api_key_unreadable'])): ?><div class="alert alert-warning">The saved API key could not be read (its encryption key is missing). Enter the key again and save.</div><?php endif; ?>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card"><div class="card-header fw-semibold"><i class="fas fa-comment-sms me-2"></i>Taifa Mobile SMS gateway</div><div class="card-body">
      <p class="text-muted small">One setup for every SMS the system sends: booking confirmations, payment receipts, admission notices and sign-in credentials.
        <?php if ($isSet): ?><span class="badge bg-success">Configured</span><?php else: ?><span class="badge bg-danger">Not configured</span><?php endif; ?>
        <?php if ($balance !== null): ?><span class="badge bg-info text-dark ms-1">Balance: KES <?php echo htmlspecialchars($balance); ?></span><?php endif; ?></p>
      <form method="POST" autocomplete="off"><?php echo csrf_field(); ?>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">Sender ID <span class="text-muted small">(registered with Taifa Mobile)</span></label><input name="sender_name" class="form-control" value="<?php echo $val('sender_name'); ?>" maxlength="20" placeholder="DazuTI" required></div>
          <div class="col-12"><label class="form-label">API key</label>
            <input name="api_key" type="password" class="form-control" autocomplete="new-password" placeholder="<?php echo $hasKey ? '•••••••• saved. Leave blank to keep it' : '64-character hex API key'; ?>" <?php echo $hasKey ? '' : 'required'; ?>>
            <div class="form-text">From My Account → API Key on the Taifa Mobile portal. Stored encrypted and never shown again after saving.</div></div>
          <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="enabled" value="1" id="en" <?php echo $enabled ? 'checked' : ''; ?>><label class="form-check-label" for="en">Send SMS from the system</label></div></div>
          <div class="col-12"><hr class="my-1"><label class="form-label mt-2">Send a test SMS to <span class="text-muted small">(optional; verifies the details right now)</span></label>
            <input name="test_to" type="tel" class="form-control" value="<?php echo htmlspecialchars((string)($_POST['test_to'] ?? ''), ENT_QUOTES); ?>" placeholder="0712 345 678"></div>
        </div>
        <button class="btn btn-primary mt-3"><i class="fas fa-paper-plane me-1"></i>Save and send test</button>
        <div class="form-text mt-1">Leave the test number empty to only save.</div>
      </form>
    </div></div>
  </div>
  <div class="col-lg-4">
    <div class="card"><div class="card-header fw-semibold">When SMS is sent</div><div class="card-body small">
      <ul class="mb-0 ps-3">
        <li class="mb-2">A booking fee is confirmed (manual code or M-Pesa STK) — booking reference and receipt.</li>
        <li class="mb-2">A payment is recorded or approved — payment receipt.</li>
        <li class="mb-2">A registration is approved (admission) — registration number and sign-in details.</li>
        <li class="mb-0">A student is enrolled by the admin, or has their sign-in details resent — registration number and password.</li>
      </ul>
      <p class="mt-3 mb-0 text-muted">If SMS is disabled or not configured, these events still happen normally — only the text message is skipped.</p>
    </div></div>
  </div>
</div>
<?php $content = ob_get_clean(); require __DIR__ . '/../../templates/admin/layout.php';
