<?php
// public/admin/sms-broadcast/index.php — send a custom SMS to all registered students and/or their parents/guardians.
// Recipients come straight from the registrations table (approved registrations only); no separate list to maintain.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/services/SmsService.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';

Middleware::requireAdmin();

/**
 * Registered students and their parent/guardian contacts, deduplicated by normalised phone number.
 * One registration can contribute up to two recipients: the student's own phone and their secondary
 * (parent/guardian) phone. A number is only ever sent to once, even if it belongs to more than one person.
 *
 * @return array<int, array{phone:string, name:string, role:string}>
 */
function sms_broadcast_recipients(PDO $pdo, string $audience): array
{
    $rows = $pdo->query(
        "SELECT full_name, phone, secondary_phone FROM registrations WHERE status = 'approved'"
    )->fetchAll(PDO::FETCH_ASSOC);

    $byPhone = [];
    foreach ($rows as $row) {
        $name = trim((string) $row['full_name']) ?: 'Student';
        if ($audience !== 'parents') {
            $norm = SmsService::normalizePhone((string) $row['phone']);
            if ($norm !== null && !isset($byPhone[$norm])) {
                $byPhone[$norm] = ['phone' => $norm, 'name' => $name, 'role' => 'Student'];
            }
        }
        if ($audience !== 'students') {
            $norm = SmsService::normalizePhone((string) ($row['secondary_phone'] ?? ''));
            if ($norm !== null && !isset($byPhone[$norm])) {
                $byPhone[$norm] = ['phone' => $norm, 'name' => $name, 'role' => 'Parent/Guardian'];
            }
        }
    }

    return array_values($byPhone);
}

$error = null;
$result = null;
$audience = $_POST['audience'] ?? 'both';
if (!in_array($audience, ['students', 'parents', 'both'], true)) {
    $audience = 'both';
}
$message = trim((string) ($_POST['message'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed. Please try again.';
    } elseif ($message === '') {
        $error = 'Write the message you want to send.';
    } else {
        $sms = new SmsService();
        if (!$sms->isEnabled()) {
            $error = 'The SMS gateway is not configured or is disabled. Set it up under Settings &rarr; SMS first.';
        } else {
            $recipients = sms_broadcast_recipients($pdo, $audience);
            if (empty($recipients)) {
                $error = 'No valid phone numbers were found for the selected audience.';
            } else {
                @ini_set('max_execution_time', '0');
                @set_time_limit(0);
                $sent = 0;
                $failed = 0;
                $failures = [];
                foreach ($recipients as $r) {
                    $res = $sms->send($r['phone'], $message);
                    if (!empty($res['ok'])) {
                        $sent++;
                    } else {
                        $failed++;
                        $failures[] = $r['name'] . ' (' . $r['phone'] . '): ' . ($res['message'] ?? 'Send failed');
                    }
                }
                $result = [
                    'total' => count($recipients),
                    'sent' => $sent,
                    'failed' => $failed,
                    'failures' => array_slice($failures, 0, 20),
                ];
                SessionModel::setFlash('success', "Bulk SMS done: {$sent} sent, {$failed} failed, out of " . count($recipients) . ' recipient(s).');
            }
        }
    }
}

$previewCount = count(sms_broadcast_recipients($pdo, $audience));

$page_title = 'Bulk SMS';
$breadcrumbs = [['label' => 'Settings', 'url' => url('admin/settings/index.php')], ['label' => 'Bulk SMS', 'active' => true]];
ob_start();
?>
<?php if ($error): ?><div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>

<?php if ($result): ?>
<div class="alert alert-<?php echo $result['failed'] > 0 ? 'warning' : 'success'; ?>">
  <strong>Sent <?php echo (int) $result['sent']; ?> of <?php echo (int) $result['total']; ?></strong>
  <?php if ($result['failed'] > 0): ?>&mdash; <?php echo (int) $result['failed']; ?> failed.<?php endif; ?>
  <?php if (!empty($result['failures'])): ?>
    <ul class="mb-0 mt-2 small">
      <?php foreach ($result['failures'] as $f): ?><li><?php echo htmlspecialchars($f); ?></li><?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card"><div class="card-header fw-semibold"><i class="fas fa-comment-sms me-2"></i>Send a custom SMS</div>
      <div class="card-body">
        <p class="text-muted small">Sends to every <strong>registered student</strong> (approved registrations) and/or their <strong>parent/guardian</strong> contact number. Staff and tutors are never included. Duplicate phone numbers are sent to only once.</p>
        <form method="POST" id="bulkSmsForm"><?php echo csrf_field(); ?>
          <div class="mb-3">
            <label class="form-label">Send to</label>
            <select name="audience" id="audienceSelect" class="form-select" style="max-width:320px">
              <option value="both" <?php echo $audience === 'both' ? 'selected' : ''; ?>>Students &amp; parents/guardians</option>
              <option value="students" <?php echo $audience === 'students' ? 'selected' : ''; ?>>Students only</option>
              <option value="parents" <?php echo $audience === 'parents' ? 'selected' : ''; ?>>Parents/guardians only</option>
            </select>
            <div class="form-text">Estimated recipients right now: <strong id="recipientCount"><?php echo (int) $previewCount; ?></strong> unique phone number(s).</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Message</label>
            <textarea name="message" id="smsMessage" class="form-control" rows="5" maxlength="1600" required placeholder="Type your message..."><?php echo htmlspecialchars($message); ?></textarea>
            <div class="form-text"><span id="smsCharCount">0</span> characters</div>
          </div>
          <button type="submit" class="btn btn-primary" id="sendBtn" onclick="return confirm('Send this SMS to all selected recipients now? This cannot be undone.');">
            <i class="fas fa-paper-plane me-1"></i>Send bulk SMS
          </button>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card"><div class="card-header fw-semibold">Notes</div><div class="card-body small">
      <ul class="mb-0 ps-3">
        <li class="mb-2">Recipients are read live from approved registrations — nothing is imported or stored separately.</li>
        <li class="mb-2">A student's own number uses the <em>phone</em> field; the parent/guardian number uses the <em>secondary phone</em> field on their registration.</li>
        <li class="mb-2">Make sure the SMS gateway is enabled and configured under <a href="<?php echo url('admin/settings/sms.php'); ?>">Settings &rarr; SMS</a>.</li>
        <li class="mb-0">Sending to a large list can take a little while &mdash; stay on this page until it finishes.</li>
      </ul>
    </div></div>
  </div>
</div>

<script>
(function () {
  var ta = document.getElementById('smsMessage');
  var count = document.getElementById('smsCharCount');
  function upd() { count.textContent = ta.value.length; }
  ta.addEventListener('input', upd);
  upd();

  var sel = document.getElementById('audienceSelect');
  var rc = document.getElementById('recipientCount');
  var counts = <?php
    echo json_encode([
        'students' => count(sms_broadcast_recipients($pdo, 'students')),
        'parents' => count(sms_broadcast_recipients($pdo, 'parents')),
        'both' => count(sms_broadcast_recipients($pdo, 'both')),
    ]);
  ?>;
  sel.addEventListener('change', function () { rc.textContent = counts[sel.value] ?? 0; });
})();
</script>
<?php $content = ob_get_clean(); require __DIR__ . '/../../templates/admin/layout.php';
