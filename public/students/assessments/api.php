<?php
// public/students/assessments/api.php — ajax endpoint used by take.php: save_answer, violation, snapshot, submit.
// Every action re-checks the attempt belongs to the logged-in student and is still in_progress server-side —
// the client's fullscreen/timer JS is just UX, this is what actually enforces things.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/services/AssessmentService.php';

Middleware::requireStudent();
header('Content-Type: application/json');
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);

$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
$attemptId = (int) ($body['attempt_id'] ?? 0);
$attempt = asm_attempt_by_id($db, $attemptId);
if (!$attempt || (int) $attempt['user_id'] !== $uid) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Not your attempt.']);
    exit();
}

$action = (string) ($body['action'] ?? '');

if ($action === 'save_answer' && $attempt['status'] === 'in_progress') {
    asm_save_answer($db, $attemptId, (int) $body['question_id'], ['selected' => $body['selected'] ?? null, 'text' => $body['text'] ?? null]);
    echo json_encode(['ok' => true]);
} elseif ($action === 'violation' && $attempt['status'] === 'in_progress') {
    $r = asm_record_violation($db, $attemptId, (string) ($body['type'] ?? 'unknown'));
    echo json_encode(['ok' => true] + $r);
} elseif ($action === 'snapshot' && $attempt['status'] === 'in_progress') {
    $r = asm_save_snapshot($db, $attemptId, (string) ($body['image'] ?? ''));
    echo json_encode($r);
} elseif ($action === 'submit') {
    $r = asm_submit_attempt($db, $attemptId, false);
    echo json_encode($r);
} elseif ($action === 'status') {
    $attempt = asm_attempt_by_id($db, $attemptId);
    echo json_encode(['ok' => true, 'status' => $attempt['status'], 'seconds_left' => asm_seconds_left($attempt, asm_now()), 'violation_count' => (int) $attempt['violation_count']]);
} else {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown or unavailable action.']);
}
