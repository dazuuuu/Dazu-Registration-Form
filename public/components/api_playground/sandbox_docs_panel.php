<?php
/**
 * API Sandbox Generator docs & tester — for public/students/apis/sandbox.php and public/tutor/apis/sandbox.php.
 * Expects: $e (escaper), $instance (api_sandbox_instances row), $tpl (the template manifest, from
 * apisbx_template()), $base (the /api/sandbox/v2 URL, for the in-page tester), $absBase (same, full URL),
 * $cardClass (optional, 'card-student' or 'card-tutor' — defaults to 'card-student').
 */
$cardClass = $cardClass ?? 'card-student';

/** A realistic example value for one field's documented type, for the "Try it" sample body. */
$apxExampleValue = function (string $type) {
    if (preg_match('/\(([^)]+)\)/', $type, $m) && str_contains($m[1], '|')) {
        return explode('|', $m[1])[0];
    }
    if (str_contains($type, 'boolean')) return true;
    if (str_contains($type, 'decimal')) return 99.5;
    if (str_contains($type, 'integer')) return 1;
    if (str_contains($type, 'datetime')) return gmdate('Y-m-d H:i:s');
    if (str_contains($type, 'optional')) return null;
    return 'Example';
};
/** Sample JSON body for creating/updating one resource, skipping its file-upload field (that's multipart, not JSON). */
$apxSampleBody = function (array $spec) use ($apxExampleValue): string {
    $sample = [];
    foreach ($spec['fields'] as $field => $type) {
        if (!empty($spec['upload_field']) && $field === $spec['upload_field']) continue;
        $sample[$field] = $apxExampleValue($type);
    }
    return json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
};
?>
<style>
.apx-verb{display:inline-block;min-width:62px;text-align:center;font-weight:700;font-size:.72rem;border-radius:6px;padding:2px 8px;color:#fff}
.apx-verb.GET{background:#0d6efd}.apx-verb.POST{background:#198754}.apx-verb.PATCH{background:#fd7e14}.apx-verb.DELETE{background:#dc3545}.apx-verb.PUT{background:#6f42c1}
.apx-row{cursor:pointer}.apx-row:hover{background:#f8f9fa}
#apxTry{position:sticky;top:12px}
</style>
<div class="<?php echo $e($cardClass); ?> p-3 p-md-4 mb-3">
    <h5 class="fw-bold mb-1"><i class="fas fa-plug text-success me-2"></i><?php echo $e($tpl['label']); ?> API Sandbox</h5>
    <?php $expires = strtotime($instance['expires_at'] . ' UTC'); $daysLeft = max(0, ceil(($expires - time()) / 86400)); ?>
    <div class="alert alert-success py-2 mb-2">Active — expires in <strong><?php echo $daysLeft; ?> day<?php echo $daysLeft === 1 ? '' : 's'; ?></strong> (<?php echo $e(date('j M Y, H:i', $expires)); ?> UTC). Regenerate anytime for a fresh one.</div>
    <div class="small">Your sandbox token (keep it secret):</div>
    <div class="input-group input-group-sm mb-2" style="max-width:520px">
        <input type="text" class="form-control font-monospace" id="apxToken" value="<?php echo $e($instance['token']); ?>" readonly>
        <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('apxToken').value)">Copy</button>
    </div>
    <div class="small">Base URL (use this in Postman, Thunder Client, curl, or your own app):</div>
    <div class="input-group input-group-sm" style="max-width:520px">
        <input type="text" class="form-control font-monospace" id="apxBaseUrl" value="<?php echo $e($absBase); ?>" readonly>
        <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('apxBaseUrl').value)">Copy</button>
    </div>
</div>

<div class="<?php echo $e($cardClass); ?> p-3 p-md-4 mb-3">
    <h6 class="fw-bold mb-2">Signup / login / logout</h6>
    <p class="small text-muted mb-2">Every sandbox has its own fake accounts, separate from your real account. Create one, log in to get a session token, and use that for any calls you want to make "as" that user. Pass any <code>role</code> you like &mdash; for this project, try: <?php foreach (($tpl['roles'] ?? ['admin']) as $i => $role) echo ($i ? ', ' : '') . '<code>' . $e($role) . '</code>'; ?>. A ready-made account for each already exists (see "Demo accounts" above) &mdash; or sign up your own with a new email.</p>
    <table class="table table-sm mb-0"><tbody>
        <?php $firstRole = ($tpl['roles'] ?? ['admin'])[0] ?? 'admin'; ?>
        <tr class="apx-row" data-method="POST" data-path="/auth.php?action=signup" data-body='<?php echo $e(json_encode(['name' => 'Your Name', 'email' => 'yourname@example.com', 'password' => 'YourPassword1', 'role' => $firstRole], JSON_PRETTY_PRINT)); ?>'>
            <td style="width:90px"><span class="apx-verb POST">POST</span></td><td class="font-monospace small">/auth.php?action=signup</td><td class="small text-muted">name, email, password, role (optional, defaults to "customer") &mdash; use a new email, the demo accounts above already exist</td></tr>
        <tr class="apx-row" data-method="POST" data-path="/auth.php?action=login" data-body='<?php echo $e(json_encode(['email' => $firstRole . '@sandbox.local', 'password' => defined('APISBX_SEED_PASSWORD') ? APISBX_SEED_PASSWORD : 'Sandbox123!'], JSON_PRETTY_PRINT)); ?>'>
            <td><span class="apx-verb POST">POST</span></td><td class="font-monospace small">/auth.php?action=login</td><td class="small text-muted">email, password &mdash; returns a session token, use it as Bearer for logout</td></tr>
        <tr class="apx-row" data-method="POST" data-path="/auth.php?action=logout" data-body="">
            <td><span class="apx-verb POST">POST</span></td><td class="font-monospace small">/auth.php?action=logout</td><td class="small text-muted">send the session token from login as Bearer (instead of your sandbox token)</td></tr>
        <tr class="apx-row" data-method="GET" data-path="/auth.php?action=me" data-body="">
            <td><span class="apx-verb GET">GET</span></td><td class="font-monospace small">/auth.php?action=me</td><td class="small text-muted">your own profile (name, email, role) &mdash; send the session token from login as Bearer</td></tr>
    </tbody></table>
</div>

<div class="row g-3">
<div class="col-lg-7">
<?php foreach ($tpl['resources'] as $key => $spec): ?>
    <div class="<?php echo $e($cardClass); ?> p-3 p-md-4 mb-3">
        <h6 class="fw-bold mb-1"><?php echo $e($spec['label']); ?></h6>
        <p class="small text-muted mb-2">Fields: <?php echo $e(implode(', ', array_keys($spec['fields']))); ?><?php if (!empty($spec['upload_field'])): ?> &mdash; "<?php echo $e($spec['upload_field']); ?>" is a real uploaded image file, saved on our server and served back as a URL. Use the image uploader below, not the JSON tester, to set it.<?php endif; ?></p>
        <table class="table table-sm mb-0"><tbody>
            <tr class="apx-row" data-method="GET" data-path="/resource.php?r=<?php echo $e($key); ?>" data-body=""><td style="width:90px"><span class="apx-verb GET">GET</span></td><td class="font-monospace small">/resource.php?r=<?php echo $e($key); ?></td><td class="small text-muted">List</td></tr>
            <tr class="apx-row" data-method="GET" data-path="/record.php?r=<?php echo $e($key); ?>&id=1" data-body=""><td><span class="apx-verb GET">GET</span></td><td class="font-monospace small">/record.php?r=<?php echo $e($key); ?>&id=1</td><td class="small text-muted">Get one</td></tr>
            <tr class="apx-row" data-method="POST" data-path="/resource.php?r=<?php echo $e($key); ?>" data-body='<?php echo $e($apxSampleBody($spec)); ?>'><td><span class="apx-verb POST">POST</span></td><td class="font-monospace small">/resource.php?r=<?php echo $e($key); ?></td><td class="small text-muted">Create<?php echo !empty($spec['upload_field']) ? ' (JSON only — no image; use the uploader for that)' : ''; ?></td></tr>
            <tr class="apx-row" data-method="PATCH" data-path="/record.php?r=<?php echo $e($key); ?>&id=1" data-body='<?php echo $e($apxSampleBody($spec)); ?>'><td><span class="apx-verb PATCH">PATCH</span></td><td class="font-monospace small">/record.php?r=<?php echo $e($key); ?>&id=1</td><td class="small text-muted">Update</td></tr>
            <tr class="apx-row" data-method="DELETE" data-path="/record.php?r=<?php echo $e($key); ?>&id=1" data-body=""><td><span class="apx-verb DELETE">DELETE</span></td><td class="font-monospace small">/record.php?r=<?php echo $e($key); ?>&id=1</td><td class="small text-muted">Delete</td></tr>
        </tbody></table>
    </div>
<?php endforeach; ?>
</div>

<div class="col-lg-5">
<div class="<?php echo $e($cardClass); ?> p-3 p-md-4" id="apxTry">
    <h6 class="fw-bold mb-2">Try it</h6>
    <p class="small text-muted">Click any endpoint on the left to load it here, change anything you like, then press Send.</p>
    <label class="small fw-semibold mb-0">Bearer token</label>
    <p class="small text-muted mb-1">Your sandbox token by default. After a login call, paste the <code>token</code> from its response here instead, to call endpoints "as" that logged-in user (needed for logout).</p>
    <input type="text" id="apxToken2" class="form-control form-control-sm font-monospace mb-2" value="<?php echo $e($instance['token']); ?>">
    <div class="d-flex gap-2 mb-2">
        <select id="apxMethod" class="form-select form-select-sm" style="width:auto">
            <?php foreach (['GET', 'POST', 'PATCH', 'DELETE'] as $m): ?><option value="<?php echo $m; ?>"><?php echo $m; ?></option><?php endforeach; ?>
        </select>
        <input type="text" id="apxPath" class="form-control form-control-sm font-monospace" value="/resource.php?r=<?php echo $e(array_key_first($tpl['resources'])); ?>">
    </div>
    <label class="small fw-semibold mb-0">Request body (JSON — only used for POST / PATCH)</label>
    <textarea id="apxBody" class="form-control form-control-sm font-monospace mb-2" rows="5" placeholder="{}"></textarea>
    <button class="btn btn-success btn-sm mb-2" id="apxSend"><i class="fas fa-paper-plane me-1"></i>Send</button>
    <div class="small text-muted mb-1">Response</div>
    <pre class="bg-dark text-light p-2 rounded small" id="apxResp" style="max-height:340px;overflow:auto;white-space:pre-wrap">—</pre>
</div>

<?php $uploadResources = array_filter($tpl['resources'], fn($s) => !empty($s['upload_field'])); if ($uploadResources): ?>
<div class="<?php echo $e($cardClass); ?> p-3 p-md-4 mt-3">
    <h6 class="fw-bold mb-2"><i class="fas fa-image text-success me-2"></i>Upload a real image</h6>
    <p class="small text-muted mb-2">Picks a real file, uploads it to our server, and attaches it to a new or existing record. The response's URL is a real, working image you can open.</p>
    <div class="d-flex gap-2 mb-2">
        <select id="apxUpRes" class="form-select form-select-sm">
            <?php foreach ($uploadResources as $key => $spec): ?><option value="<?php echo $e($key); ?>" data-field="<?php echo $e($spec['upload_field']); ?>"><?php echo $e($spec['label']); ?></option><?php endforeach; ?>
        </select>
        <input type="text" id="apxUpId" class="form-control form-control-sm" placeholder="id to update (blank = create new)">
    </div>
    <input type="file" id="apxUpFile" accept="image/*" class="form-control form-control-sm mb-2">
    <button class="btn btn-success btn-sm mb-2" id="apxUpSend"><i class="fas fa-upload me-1"></i>Upload</button>
    <pre class="bg-dark text-light p-2 rounded small" id="apxUpResp" style="max-height:220px;overflow:auto;white-space:pre-wrap">—</pre>
</div>
<?php endif; ?>
</div>
</div>

<script>
(function () {
    var base = <?php echo json_encode($base); ?>;
    var methodSel = document.getElementById('apxMethod'), pathInp = document.getElementById('apxPath'),
        bodyTa = document.getElementById('apxBody'), resp = document.getElementById('apxResp'), tokenInp = document.getElementById('apxToken2');
    document.querySelectorAll('.apx-row').forEach(function (row) {
        row.addEventListener('click', function () {
            methodSel.value = row.dataset.method;
            pathInp.value = row.dataset.path;
            bodyTa.value = row.dataset.body || '';
            document.getElementById('apxTry').scrollIntoView({behavior: 'smooth', block: 'nearest'});
        });
    });
    document.getElementById('apxSend').addEventListener('click', function () {
        var method = methodSel.value, path = pathInp.value.trim();
        var opts = {method: method, headers: {'Authorization': 'Bearer ' + tokenInp.value.trim()}};
        if ((method === 'POST' || method === 'PATCH') && bodyTa.value.trim() !== '') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = bodyTa.value;
        }
        resp.textContent = 'Sending…';
        fetch(base + path, opts).then(function (r) {
            return r.json().then(function (j) {
                if (j && j.success && j.data && j.data.token) tokenInp.value = j.data.token;
                return {status: r.status, body: j};
            });
        }).then(function (r) {
            resp.textContent = 'HTTP ' + r.status + '\n\n' + JSON.stringify(r.body, null, 2);
        }).catch(function (err) {
            resp.textContent = 'Request failed: ' + err;
        });
    });

    var upResSel = document.getElementById('apxUpRes'), upId = document.getElementById('apxUpId'),
        upFile = document.getElementById('apxUpFile'), upSend = document.getElementById('apxUpSend'), upResp = document.getElementById('apxUpResp');
    if (upSend) {
        upSend.addEventListener('click', function () {
            if (!upFile.files[0]) { upResp.textContent = 'Choose an image file first.'; return; }
            var resource = upResSel.value, field = upResSel.selectedOptions[0].dataset.field, id = upId.value.trim();
            var fd = new FormData();
            fd.append(field, upFile.files[0]);
            var path = '/resource.php?r=' + encodeURIComponent(resource), method = 'POST';
            if (id) { path = '/record.php?r=' + encodeURIComponent(resource) + '&id=' + encodeURIComponent(id) + '&_method=PATCH'; }
            upResp.textContent = 'Uploading…';
            fetch(base + path, {method: 'POST', headers: {'Authorization': 'Bearer ' + tokenInp.value.trim()}, body: fd}).then(function (r) {
                return r.json().then(function (j) { return {status: r.status, body: j}; });
            }).then(function (r) {
                upResp.textContent = 'HTTP ' + r.status + '\n\n' + JSON.stringify(r.body, null, 2);
            }).catch(function (err) {
                upResp.textContent = 'Request failed: ' + err;
            });
        });
    }
})();
</script>
