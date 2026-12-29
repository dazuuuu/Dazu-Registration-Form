<?php
/**
 * API Playground docs & tester — shared by the tutor's view (tutor/apis/docs.php, showing any of their students
 * or themself) and the student's own page (students/apis/index.php). Expects: $e (escaper), $name, $token
 * (api_playground_tokens row), $active (bool), $base (the /api/sandbox URL, for the in-page tester), $absBase
 * (the same, but a full https://... URL, for Postman/Thunder Client/curl), $cardClass ('card-tutor' or
 * 'card-student'), $waiveHint (HTML shown when access has expired, telling them how to get it back).
 */
?>
<style>
.apx-verb{display:inline-block;min-width:62px;text-align:center;font-weight:700;font-size:.72rem;border-radius:6px;padding:2px 8px;color:#fff}
.apx-verb.GET{background:#0d6efd}.apx-verb.POST{background:#198754}.apx-verb.PATCH{background:#fd7e14}.apx-verb.DELETE{background:#dc3545}.apx-verb.PUT{background:#6f42c1}
.apx-row{cursor:pointer}.apx-row:hover{background:#f8f9fa}
#apxTry{position:sticky;top:12px}
</style>
<div class="<?php echo $cardClass; ?> p-3 p-md-4 mb-3">
    <h5 class="fw-bold mb-1"><i class="fas fa-plug text-success me-2"></i>API Playground<?php echo $name !== 'Yourself' ? ' — ' . $e($name) : ''; ?></h5>
    <?php $examLocked = !empty($token['exam_mode']) && (!empty($token['exam_closed_at']) || (int) $token['attempts_used'] >= (int) $token['max_attempts']); ?>
    <?php if (!empty($token['exam_mode']) && $examLocked): ?>
        <div class="alert alert-dark py-2 mb-2"><i class="fas fa-flag-checkered me-1"></i><strong>This API Exam is closed.</strong> Final score: <strong><?php echo (int) $token['exam_score']; ?></strong> (<?php echo (int) $token['attempts_used']; ?>/<?php echo (int) $token['max_attempts']; ?> connections used). No more requests will be accepted on this token.</div>
    <?php elseif (!$active): ?>
        <div class="alert alert-warning py-2 mb-2"><?php echo $waiveHint; ?></div>
    <?php elseif (!empty($token['exam_mode'])): ?>
        <div class="alert alert-warning py-2 mb-2 text-dark"><i class="fas fa-stopwatch me-1"></i><strong>API Exam in progress</strong> — <?php echo (int) $token['attempts_used']; ?> of <?php echo (int) $token['max_attempts']; ?> connections used, <?php echo (int) ($token['max_attempts'] - $token['attempts_used']); ?> remaining. Score so far: <strong><?php echo (int) $token['exam_score']; ?></strong>. Every request below counts — use them wisely. Window open until <?php echo $e(date('j M Y, H:i', strtotime($token['waived_until'] . ' UTC'))); ?> UTC.</div>
    <?php else: ?>
        <div class="alert alert-success py-2 mb-2">Access is open until <strong><?php echo $e(date('j M Y, H:i', strtotime($token['waived_until'] . ' UTC'))); ?> UTC</strong>.</div>
    <?php endif; ?>
    <div class="small">Your bearer token (keep it secret — anyone with it can use this sandbox as you):</div>
    <div class="input-group input-group-sm mb-2" style="max-width:520px">
        <input type="text" class="form-control font-monospace" id="apxToken" value="<?php echo $e($token['token']); ?>" readonly>
        <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('apxToken').value)">Copy</button>
    </div>
    <div class="small">Base URL (use this in Postman, Thunder Client, curl — anywhere outside this page):</div>
    <div class="input-group input-group-sm" style="max-width:520px">
        <input type="text" class="form-control font-monospace" id="apxBaseUrl" value="<?php echo $e($absBase); ?>" readonly>
        <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('apxBaseUrl').value)">Copy</button>
    </div>
</div>

<div class="<?php echo $cardClass; ?> p-3 p-md-4 mb-3">
    <h6 class="fw-bold mb-2"><i class="fas fa-mobile-screen-button me-1"></i>Testing outside the browser — Postman / Thunder Client / curl</h6>
    <p class="small text-muted mb-2">This is a real HTTP API, so you don't have to use the "Try it" box below at all — point any app at it the same way you'd point it at any other API:</p>
    <ol class="small text-muted mb-2">
        <li>URL = your base URL above + the endpoint path, e.g. <code><?php echo $e($absBase); ?>/users/index.php</code></li>
        <li>Add a header: <code>Authorization</code> = <code>Bearer <?php echo $e($token['token']); ?></code></li>
        <li>For POST/PATCH, set the body to raw JSON and add header <code>Content-Type: application/json</code></li>
    </ol>
    <div class="small text-muted mb-1">Example (curl):</div>
    <pre class="bg-dark text-light p-2 rounded small mb-0" style="white-space:pre-wrap"><?php echo $e("curl -H \"Authorization: Bearer " . $token['token'] . "\" \\\n  " . $absBase . "/users/index.php"); ?></pre>
</div>

<div class="<?php echo $cardClass; ?> p-3 p-md-4 mb-3">
    <h6 class="fw-bold mb-2">What do GET, POST, PATCH, DELETE mean?</h6>
    <table class="table table-sm mb-2"><tbody>
    <?php foreach (apx_verbs() as [$verb, $desc]): ?>
        <tr><td style="width:90px"><span class="apx-verb <?php echo $e($verb); ?>"><?php echo $e($verb); ?></span></td><td class="small"><?php echo $e($desc); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <p class="small text-muted mb-0">A <strong>bearer token</strong> is a secret string that proves who you are on every request, instead of logging in each time. You send it in a request header: <code>Authorization: Bearer &lt;your token&gt;</code>. Anyone who has your token can act as you, so never share it — that is also why your tutor had to "waive" (switch on) your access window first, just like a real system would check you are allowed to call it at all.</p>
</div>

<div class="row g-3">
<div class="col-lg-7">
<?php foreach (apx_modules() as $mod): ?>
    <div class="<?php echo $cardClass; ?> p-3 p-md-4 mb-3">
        <h6 class="fw-bold mb-1"><i class="fas <?php echo $e($mod['icon']); ?> text-success me-2"></i><?php echo $e($mod['label']); ?></h6>
        <p class="small text-muted"><?php echo $e($mod['intro']); ?></p>
        <table class="table table-sm mb-0">
            <tbody>
            <?php foreach ($mod['endpoints'] as $ep): ?>
                <tr class="apx-row" data-method="<?php echo $e($ep['method']); ?>" data-path="<?php echo $e($ep['path']); ?>" data-body="<?php echo $ep['body'] ? '1' : '0'; ?>">
                    <td style="width:90px"><span class="apx-verb <?php echo $e($ep['method']); ?>"><?php echo $e($ep['method']); ?></span></td>
                    <td class="font-monospace small"><?php echo $e($ep['path']); ?></td>
                    <td class="small text-muted"><?php echo $e($ep['desc']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endforeach; ?>
</div>

<div class="col-lg-5">
<div class="<?php echo $cardClass; ?> p-3 p-md-4" id="apxTry">
    <h6 class="fw-bold mb-2">Try it</h6>
    <p class="small text-muted">Click any endpoint on the left to load it here, change anything you like, then press Send.</p>
    <div class="d-flex gap-2 mb-2">
        <select id="apxMethod" class="form-select form-select-sm" style="width:auto">
            <?php foreach (['GET', 'POST', 'PATCH', 'DELETE'] as $m): ?><option value="<?php echo $m; ?>"><?php echo $m; ?></option><?php endforeach; ?>
        </select>
        <input type="text" id="apxPath" class="form-control form-control-sm font-monospace" value="/users/index.php">
    </div>
    <label class="small fw-semibold mb-0">Request body (JSON — only used for POST / PATCH)</label>
    <textarea id="apxBody" class="form-control form-control-sm font-monospace mb-2" rows="5" placeholder="{}"></textarea>
    <button class="btn btn-success btn-sm mb-2" id="apxSend"><i class="fas fa-paper-plane me-1"></i>Send</button>
    <div class="small text-muted mb-1">Response</div>
    <pre class="bg-dark text-light p-2 rounded small" id="apxResp" style="max-height:340px;overflow:auto;white-space:pre-wrap">—</pre>
</div>
</div>
</div>

<script>
(function () {
    var base = <?php echo json_encode($base); ?>;
    var token = <?php echo json_encode($token['token']); ?>;
    var methodSel = document.getElementById('apxMethod'), pathInp = document.getElementById('apxPath'),
        bodyTa = document.getElementById('apxBody'), resp = document.getElementById('apxResp');
    var samples = {
        '/users/index.php': {name: 'Ada Lovelace', email: 'ada@example.test', role: 'customer'},
        '/users/create.php': {name: 'Ada Lovelace', email: 'ada@example.test', role: 'customer'},
        '/users/create-admin.php': {name: 'Ada Lovelace', email: 'ada.admin@example.test', password: 'Passw0rd!'},
        '/users/create-customer.php': {name: 'Ada Lovelace', email: 'ada.customer@example.test', password: 'Passw0rd!'},
        '/users/create-seller.php': {name: 'Ada Lovelace', email: 'ada.seller@example.test', password: 'Passw0rd!', store_name: "Ada's Store"},
        '/users/show.php?id=1': {status: 'inactive'},
        '/inventory/index.php': {name: 'Wireless Mouse', category: 'Peripherals', price: 1999, stock: 50},
        '/inventory/show.php?id=1': {price: 2499, stock: 40},
        '/orders/index.php': {customer_name: 'Ada Lovelace', product_id: 1, quantity: 2},
        '/orders/show.php?id=1': {status: 'shipped'},
        '/payments/index.php': {order_id: 1, amount: 1999, method: 'mpesa'},
        '/payments/show.php?id=1': {status: 'confirmed'},
        '/auth/login.php': {email: 'james.mwangi1@example.test', password: 'Passw0rd!'}
    };
    document.querySelectorAll('.apx-row').forEach(function (row) {
        row.addEventListener('click', function () {
            var method = row.dataset.method, path = row.dataset.path;
            methodSel.value = method;
            pathInp.value = path;
            bodyTa.value = row.dataset.body === '1' ? JSON.stringify(samples[path] || {}, null, 2) : '';
            document.getElementById('apxTry').scrollIntoView({behavior: 'smooth', block: 'nearest'});
        });
    });
    document.getElementById('apxSend').addEventListener('click', function () {
        var method = methodSel.value, path = pathInp.value.trim();
        var opts = {method: method, headers: {'Authorization': 'Bearer ' + token}};
        if ((method === 'POST' || method === 'PATCH') && bodyTa.value.trim() !== '') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = bodyTa.value;
        }
        resp.textContent = 'Sending…';
        fetch(base + path, opts).then(function (r) {
            return r.json().then(function (j) { return {status: r.status, body: j}; });
        }).then(function (r) {
            resp.textContent = 'HTTP ' + r.status + '\n\n' + JSON.stringify(r.body, null, 2);
        }).catch(function (err) {
            resp.textContent = 'Request failed: ' + err;
        });
    });
})();
</script>
