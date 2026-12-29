<?php
// public/students/assessments/take.php — the locked-down exam view: fullscreen, camera/mic required,
// violation detection (3 strikes auto-submits), server-authoritative countdown, autosave per answer.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/AssessmentService.php';

Middleware::requireStudent();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$attemptId = (int) ($_GET['attempt'] ?? 0);
$attempt = asm_attempt_by_id($db, $attemptId);
if (!$attempt || (int) $attempt['user_id'] !== $uid) {
    header('Location: index.php');
    exit();
}
$assessment = asm_get($db, (int) $attempt['assessment_id']);
if ($attempt['status'] !== 'in_progress') {
    header('Location: result.php?attempt=' . $attemptId);
    exit();
}

$allQuestions = asm_questions($db, (int) $attempt['assessment_id']);
$byId = [];
foreach ($allQuestions as $q) $byId[(int) $q['id']] = $q;
$order = json_decode((string) $attempt['question_order'], true) ?: array_keys($byId);
$questions = array_values(array_filter(array_map(fn($qid) => $byId[$qid] ?? null, $order)));
$secondsLeft = asm_seconds_left($attempt, asm_now());
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo $e($assessment['title']); ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
body{background:#f4f6f8;user-select:none}
#asmTimer{position:fixed;top:12px;right:12px;z-index:1050;font:700 1.1rem monospace;background:#1d1b1c;color:#fff;padding:6px 14px;border-radius:8px}
#asmCam{position:fixed;bottom:12px;right:12px;width:120px;border-radius:8px;border:2px solid #198754;z-index:1050}
#asmGate{position:fixed;inset:0;background:#111;color:#fff;z-index:2000;display:flex;align-items:center;justify-content:center;flex-direction:column;text-align:center;padding:24px}
.asm-q{background:#fff;border-radius:10px;padding:16px;margin-bottom:14px}
</style>
</head>
<body oncontextmenu="return false" onselectstart="return false">

<div id="asmGate">
    <i class="fas fa-video fa-2x mb-3"></i>
    <h5>Camera &amp; microphone required</h5>
    <p class="small text-muted" style="max-width:420px">Click below to allow access and enter fullscreen. Don't exit fullscreen or switch tabs once you've started — you get 3 warnings before it submits automatically.</p>
    <button class="btn btn-success" id="asmBeginBtn">Allow &amp; start</button>
</div>

<div id="asmTimer">--:--</div>
<video id="asmCam" autoplay muted playsinline></video>
<canvas id="asmCanvas" style="display:none"></canvas>

<div class="container py-4" id="asmBody" style="display:none">
    <h5 class="fw-bold mb-3"><?php echo $e($assessment['title']); ?></h5>
    <div id="asmWarn" class="alert alert-danger" style="display:none"></div>
    <form id="asmForm">
    <?php foreach ($questions as $i => $q): ?>
        <div class="asm-q" data-qid="<?php echo (int) $q['id']; ?>">
            <div class="fw-semibold mb-2"><?php echo $i + 1; ?>. <?php echo $e($q['question_text']); ?> <span class="text-muted small">(<?php echo $e($q['points']); ?> pt)</span></div>
            <?php if ($q['type'] === 'mcq'): ?>
                <?php foreach ($q['options'] as $o): ?>
                    <div class="form-check"><input class="form-check-input asm-ans" type="radio" name="q<?php echo (int) $q['id']; ?>" value="<?php echo (int) $o['id']; ?>">
                        <label class="form-check-label"><?php echo $e($o['option_text']); ?></label></div>
                <?php endforeach; ?>
            <?php elseif ($q['type'] === 'multi_select'): ?>
                <?php foreach ($q['options'] as $o): ?>
                    <div class="form-check"><input class="form-check-input asm-ans" type="checkbox" name="q<?php echo (int) $q['id']; ?>" value="<?php echo (int) $o['id']; ?>">
                        <label class="form-check-label"><?php echo $e($o['option_text']); ?></label></div>
                <?php endforeach; ?>
            <?php else: ?>
                <textarea class="form-control asm-ans" name="q<?php echo (int) $q['id']; ?>" rows="3"></textarea>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <button type="button" class="btn btn-success" id="asmSubmitBtn">Submit assessment</button>
    </form>
</div>

<script>
(function () {
    var attemptId = <?php echo (int) $attemptId; ?>;
    var api = 'api.php';
    var violations = 0;
    var submitted = false;

    function post(body) {
        body.attempt_id = attemptId;
        return fetch(api, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)}).then(r => r.json());
    }

    function doSubmit() {
        if (submitted) return;
        submitted = true;
        post({action: 'submit'}).finally(function () {
            if (document.fullscreenElement) document.exitFullscreen().catch(function(){});
            window.location.href = 'result.php?attempt=' + attemptId;
        });
    }

    function reportViolation(type) {
        if (submitted) return;
        post({action: 'violation', type: type}).then(function (r) {
            if (!r.ok) return;
            violations = r.count;
            var warn = document.getElementById('asmWarn');
            if (r.auto_submitted) { doSubmit(); return; }
            warn.style.display = '';
            warn.textContent = 'Warning ' + violations + ' of 3: ' + type.replace('_', ' ') + '. One more after this and your assessment auto-submits.';
        });
    }

    document.getElementById('asmBeginBtn').addEventListener('click', function () {
        navigator.mediaDevices.getUserMedia({video: true, audio: true}).then(function (stream) {
            document.getElementById('asmCam').srcObject = stream;
            return document.documentElement.requestFullscreen();
        }).then(function () {
            document.getElementById('asmGate').style.display = 'none';
            document.getElementById('asmBody').style.display = '';
            startTimer();
            startSnapshots();
        }).catch(function () {
            alert('Camera, microphone and fullscreen are all required to start. Please allow access and try again.');
        });
    });

    document.addEventListener('fullscreenchange', function () {
        if (!document.fullscreenElement && document.getElementById('asmBody').style.display !== 'none') reportViolation('fullscreen_exit');
    });
    document.addEventListener('visibilitychange', function () {
        if (document.hidden && document.getElementById('asmBody').style.display !== 'none') reportViolation('tab_hidden');
    });
    window.addEventListener('contextmenu', function (e) { e.preventDefault(); if (document.getElementById('asmBody').style.display !== 'none') reportViolation('right_click'); });

    var saveTimers = {};
    document.addEventListener('change', function (e) {
        if (!e.target.classList || !e.target.classList.contains('asm-ans')) return;
        var qEl = e.target.closest('.asm-q');
        var qid = qEl.dataset.qid;
        clearTimeout(saveTimers[qid]);
        saveTimers[qid] = setTimeout(function () {
            var type = e.target.type;
            if (type === 'radio') {
                post({action: 'save_answer', question_id: qid, selected: [e.target.value]});
            } else if (type === 'checkbox') {
                var vals = Array.from(qEl.querySelectorAll('input[type=checkbox]:checked')).map(function (c) { return c.value; });
                post({action: 'save_answer', question_id: qid, selected: vals});
            } else {
                post({action: 'save_answer', question_id: qid, text: e.target.value});
            }
        }, 400);
    });

    document.getElementById('asmSubmitBtn').addEventListener('click', function () {
        if (confirm('Submit your assessment? You cannot change your answers after this.')) doSubmit();
    });

    function startTimer() {
        var left = <?php echo (int) $secondsLeft; ?>;
        var el = document.getElementById('asmTimer');
        var tick = setInterval(function () {
            left--;
            if (left <= 0) { clearInterval(tick); doSubmit(); return; }
            var m = Math.floor(left / 60), s = left % 60;
            el.textContent = m + ':' + (s < 10 ? '0' : '') + s;
        }, 1000);
        // re-sync with the server every 30s in case of clock drift
        setInterval(function () {
            post({action: 'status'}).then(function (r) {
                if (!r.ok) return;
                if (r.status !== 'in_progress') doSubmit();
                left = r.seconds_left;
            });
        }, 30000);
    }

    function startSnapshots() {
        var video = document.getElementById('asmCam'), canvas = document.getElementById('asmCanvas');
        setInterval(function () {
            if (submitted || !video.videoWidth) return;
            canvas.width = video.videoWidth; canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0);
            post({action: 'snapshot', image: canvas.toDataURL('image/jpeg', 0.6)});
        }, 35000);
    }
})();
</script>
</body>
</html>
