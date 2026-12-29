<?php
/**
 * Secretary / Superadmin staff ID panel — the same idea as components/tutor_id/panel.php, trimmed (no certificate
 * preview, no photo crop tool: the photo is simply their existing profile photo). Expects: $db, $t (sid_person()
 * row), $kind ('secretary'|'superadmin'), $tidAdmin (bool), $tidSelf (URL the forms post to).
 * POSTs (sid_action=…) are handled by sid_handle_post() in the page before this is included.
 */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$uidT = (int) $t['user_id'];
$photoAbs = idc_student_photo_file($db, $uidT);
$photoSrc = user_photo_url($db, $uidT);
$sigUri = sig_data_uri($t['signature_path'] ?? null);
$idStatus = sid_id_status($t);
$tone = ['ok' => 'success', 'approved' => 'success', 'needs_update' => 'warning', 'requested' => 'danger', 'none' => 'secondary',
         'preview_ready' => 'success', 'sent_to_print' => 'primary', 'printed' => 'dark', 'not_created' => 'secondary'];
$pill = fn(string $k, string $label) => '<span class="badge rounded-pill bg-' . $tone[$k] . ($tone[$k] === 'warning' ? ' text-dark' : '') . '">' . $e($label) . '</span>';
$tidCard = 'card border-0 shadow-sm';
$cardPdf = url('id_cards/pdf.php?staff2=' . $kind . ':' . $uidT) . '&v=' . md5(($t['updated_at'] ?? '') . ($t['signature_path'] ?? '') . ($photoAbs ?: ''));
$flash = $_SESSION['sid_flash'] ?? null;
unset($_SESSION['sid_flash']);
?>
<?php if ($flash): ?><div class="alert alert-<?php echo ['success' => 'success', 'error' => 'danger'][$flash[0]] ?? 'info'; ?> py-2"><?php echo $e($flash[1]); ?></div><?php endif; ?>

<div class="row g-3">
    <div class="col-lg-6" id="sid-photo">
        <div class="<?php echo $tidCard; ?> p-3 p-md-4 h-100">
            <h6 class="fw-bold mb-2">Passport photo</h6>
            <div class="d-flex gap-3 align-items-start flex-wrap">
                <div style="width:120px;aspect-ratio:4/5;border:3px solid #44A024;border-radius:10px;overflow:hidden;background:#f3f5f1;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                    <?php if ($photoSrc): ?><img src="<?php echo $e($photoSrc); ?>" alt="" style="width:100%;height:100%;object-fit:cover">
                    <?php else: ?><i class="fas fa-user fa-2x text-muted"></i><?php endif; ?>
                </div>
                <div class="flex-grow-1" style="min-width:200px">
                    <p class="small text-muted mb-2">A clear, front-facing photo on a plain background. It is also used as your portal avatar.</p>
                    <?php if (!$tidAdmin): ?>
                    <form method="POST" enctype="multipart/form-data" action="<?php echo $e($tidSelf); ?>"><?php echo csrf_field(); ?><input type="hidden" name="sid_action" value="photo">
                        <input type="file" name="photo" class="form-control form-control-sm mb-2" accept="image/jpeg,image/png,image/webp" required>
                        <button class="btn btn-sm btn-success"><i class="fas fa-upload me-1"></i><?php echo $photoSrc ? 'Change photo' : 'Upload photo'; ?></button>
                        <div class="form-text">JPG, PNG or WebP, up to 5 MB.</div>
                    </form>
                    <?php elseif (!$photoSrc): ?>
                        <p class="small text-warning mb-0"><i class="fas fa-triangle-exclamation me-1"></i>No photo yet — ask them to upload one from their own dashboard.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-6" id="sid-signature">
        <div class="<?php echo $tidCard; ?> p-3 p-md-4 h-100">
            <div class="d-flex justify-content-between align-items-start mb-2"><h6 class="fw-bold mb-0">Signature</h6><?php echo $pill($sigUri ? ($t['signature_status'] === 'none' ? 'ok' : $t['signature_status']) : 'none', $sigUri ? ($t['signature_status'] === 'none' ? 'Uploaded' : ucfirst(str_replace('_', ' ', $t['signature_status']))) : 'No signature'); ?></div>
            <div class="d-flex flex-wrap gap-3 align-items-center">
                <div style="width:200px;height:84px;border-radius:10px;display:flex;align-items:center;justify-content:center;border:1px solid #e3e6e0;background:#fff"><?php if ($sigUri): ?><img src="<?php echo $e($sigUri); ?>" style="max-width:186px;max-height:72px" alt=""><?php else: ?><span class="small text-muted">No signature yet</span><?php endif; ?></div>
                <form method="POST" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
                    <?php echo csrf_field(); ?><input type="hidden" name="sid_action" value="signature">
                    <input type="file" name="signature" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" required style="max-width:220px">
                    <button class="btn btn-sm btn-success">Save</button>
                </form>
            </div>
            <p class="small text-muted mt-2 mb-0">A clear photo of your signature on plain paper, JPG/PNG/WebP, up to 5 MB.</p>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="<?php echo $tidCard; ?> p-3 p-md-4 h-100">
            <h6 class="fw-bold mb-2">Edit info</h6>
            <form method="POST" class="row g-2">
                <?php echo csrf_field(); ?><input type="hidden" name="sid_action" value="display">
                <div class="col-12"><label class="form-label small mb-0">Full name as printed</label>
                    <input name="display_name" class="form-control" maxlength="150" required value="<?php echo $e(sid_name($t)); ?>"></div>
                <div class="col-12"><label class="form-label small mb-0">Title</label>
                    <input name="display_role" class="form-control" maxlength="120" required value="<?php echo $e(sid_role($t, $kind)); ?>" placeholder="<?php echo $e(SID_KINDS[$kind]['role']); ?>"></div>
                <div class="col-12"><label class="form-label small mb-0">Email on the card</label>
                    <input type="email" name="card_email" class="form-control" maxlength="190" value="<?php echo $e($t['card_email'] ?? ''); ?>" placeholder="<?php echo $e($t['email'] ?? ''); ?>"></div>
                <div class="col-12"><button class="btn btn-success btn-sm">Save</button></div>
            </form>
            <?php if ($tidAdmin): ?>
            <hr>
            <form method="POST" class="row g-2">
                <?php echo csrf_field(); ?><input type="hidden" name="sid_action" value="staff_no">
                <div class="col-7"><label class="form-label small mb-0">ID number</label>
                    <input name="staff_no" class="form-control form-control-sm text-uppercase" maxlength="30" value="<?php echo $e($t['staff_no'] ?? ''); ?>"></div>
                <div class="col-5 d-flex align-items-end"><button class="btn btn-outline-dark btn-sm w-100">Save</button></div>
            </form>
            <form method="POST" class="row g-2 mt-1">
                <?php echo csrf_field(); ?><input type="hidden" name="sid_action" value="valid_until">
                <div class="col-7"><label class="form-label small mb-0">Valid until (year)</label>
                    <input type="number" name="valid_until" class="form-control form-control-sm" min="<?php echo date('Y'); ?>" max="2100" value="<?php echo (int) ($t['valid_until'] ?? ((int) date('Y') + 1)); ?>"></div>
                <div class="col-5 d-flex align-items-end"><button class="btn btn-outline-dark btn-sm w-100">Save</button></div>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6" id="sid-card">
        <div class="<?php echo $tidCard; ?> p-3 p-md-4 h-100">
            <div class="d-flex justify-content-between align-items-start mb-2"><h6 class="fw-bold mb-0">Staff ID card</h6><?php echo $pill($idStatus, ['not_created' => 'Not created yet', 'preview_ready' => 'Preview ready', 'sent_to_print' => 'Sent to print', 'printed' => 'Printed'][$idStatus]); ?></div>
            <div class="row g-2 mb-2" style="max-width:420px">
                <div class="col-6"><div class="small text-muted mb-1">Front</div><canvas data-pdf="<?php echo $e($cardPdf); ?>" data-page="1" style="width:100%;height:auto;border-radius:10px;box-shadow:0 2px 10px rgba(0,0,0,.12);background:#fff;display:block"></canvas></div>
                <div class="col-6"><div class="small text-muted mb-1">Back (QR code)</div><canvas data-pdf="<?php echo $e($cardPdf); ?>" data-page="2" style="width:100%;height:auto;border-radius:10px;box-shadow:0 2px 10px rgba(0,0,0,.12);background:#fff;display:block"></canvas></div>
            </div>
            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?php echo $e($cardPdf); ?>"><i class="fas fa-eye me-1"></i>Open full preview</a>
            <?php if ($tidAdmin): ?>
            <a class="btn btn-sm btn-outline-dark" href="<?php echo $e(url('id_cards/pdf.php?staff2=' . $kind . ':' . $uidT . '&print=1&dl=1')); ?>"><i class="fas fa-print me-1"></i>Print file</a>
            <form method="POST" class="d-inline-flex align-items-center gap-2 mt-2">
                <?php echo csrf_field(); ?><input type="hidden" name="sid_action" value="id_status">
                <select name="status" class="form-select form-select-sm" style="width:auto">
                    <?php foreach (['not_created' => 'Not created', 'preview_ready' => 'Preview ready', 'sent_to_print' => 'Sent to print', 'printed' => 'Printed'] as $k => $l): ?>
                        <option value="<?php echo $k; ?>" <?php echo $idStatus === $k ? 'selected' : ''; ?>><?php echo $l; ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-sm btn-outline-dark">Save</button>
            </form>
            <?php else: ?>
            <a class="btn btn-sm btn-outline-dark" href="<?php echo $e(url('id_cards/pdf.php?staff2=' . $kind . ':' . $uidT . '&dl=1')); ?>"><i class="fas fa-download me-1"></i>Download</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="<?php echo $e(url('assets/vendor/pdfjs/pdf.min.js')); ?>"></script>
<script>
(function () {
    // Draws the real front/back PDF onto canvases (a plain <iframe src="...pdf"> is unreliable across
    // browsers/mobile and can render blank — this is the same approach the tutor's own ID card preview uses).
    if (!window.pdfjsLib) return;
    pdfjsLib.GlobalWorkerOptions.workerSrc = <?php echo json_encode(url('assets/vendor/pdfjs/pdf.worker.min.js')); ?>;
    var docs = {};
    document.querySelectorAll('#sid-card canvas[data-pdf]').forEach(function (cv) {
        var src = cv.dataset.pdf;
        docs[src] = docs[src] || pdfjsLib.getDocument({ url: src, withCredentials: true }).promise;
        docs[src].then(function (pdf) { return pdf.getPage(+cv.dataset.page); }).then(function (page) {
            var vp = page.getViewport({ scale: 1 }), scale = Math.min(4, 800 / vp.width), v = page.getViewport({ scale: scale });
            cv.width = v.width; cv.height = v.height;
            return page.render({ canvasContext: cv.getContext('2d'), viewport: v }).promise;
        }).catch(function (err) {
            var s = err && err.status, msg = s === 401 ? 'Your session has ended. Log in again to see this preview.'
                : s === 403 ? 'This preview is not available for this account.'
                : s === 404 ? 'Not found yet. Upload a photo first, then come back.'
                : 'The preview could not be drawn. Use "Open full preview" instead.';
            cv.replaceWith(Object.assign(document.createElement('div'), { className: 'small text-muted p-3 border rounded', textContent: msg }));
        });
    });
})();
</script>
