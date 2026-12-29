<?php
// app/v1/api/ApiSandboxBoot.php — common start for every endpoint under public/api/sandbox/ (the API Playground
// training sandbox: fake Auth/Users/Inventory/Orders/Payments modules over bulk sample data, for tutors to teach
// students what a REST API is). Same JSON envelope as the real API layer (ApiResponse.php), its own bearer-token
// auth against api_playground_tokens (never the real api_tokens table), and never touches real student data.
ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();

require_once __DIR__ . '/ApiResponse.php';

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        while (ob_get_level() > 0) ob_end_clean();
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => ['code' => 'server_error', 'message' => 'Something went wrong. Please try again.']]);
    }
});

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../models/Connection.php';
require_once __DIR__ . '/../services/ApiPlaygroundService.php';

/** @var PDO $pdo */
$pdo = \Models\Connection::getInstance()->getConnection();
if (!apx_installed($pdo)) api_error('The API Playground is not set up yet. Ask the office to run System Updates.', 503, 'not_installed');
apx_seed_if_empty($pdo);

// API Exams (migration 159): when the caller's token is in exam mode, every call made through it is counted —
// it never locks itself out on a count; only a tutor ending the exam (exam_closed_at), a reset, or the waived
// window expiring stops it. Scoring: a flat 1 point per distinct endpoint (method + path, ignoring query string
// and id) the FIRST time it's called successfully — calling the same endpoint again (even a different id, even
// again after a timer reset) never pays out twice. Scoring happens at shutdown, once the endpoint has actually
// produced its response, so a point is only ever awarded for a call that really succeeded.
register_shutdown_function(function () use ($pdo) {
    $ctx = $GLOBALS['__apx_exam'] ?? null;
    if (!$ctx) return;
    $status = http_response_code() ?: 0;
    $responseBytes = (int) ob_get_length();
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $endpoint = (string) parse_url($uri, PHP_URL_PATH);

    $points = 0;
    if ($status >= 200 && $status < 300) {
        $dupe = $pdo->prepare('SELECT 1 FROM api_playground_exam_events WHERE token_id = ? AND method = ? AND (path = ? OR path LIKE ?) AND points_awarded > 0 LIMIT 1');
        $dupe->execute([$ctx['token_id'], $method, $endpoint, $endpoint . '?%']);
        if (!$dupe->fetchColumn()) {
            $points = 1;
        }
    }
    if ($points > 0) {
        $pdo->prepare('UPDATE api_playground_tokens SET exam_score = exam_score + ? WHERE id = ?')->execute([$points, $ctx['token_id']]);
    }
    $pdo->prepare('INSERT INTO api_playground_exam_events (token_id, method, path, status_code, points_awarded, bytes_sent, bytes_received, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
        ->execute([$ctx['token_id'], $method, $uri, $status, $points, $ctx['request_bytes'], $responseBytes]);
});

/**
 * Require a valid Authorization: Bearer <token> — either your own API Playground token, or a sample-user
 * session token you got back from creating/logging in as a sample user (apx_authenticate() tells them apart).
 * Either way, access still depends on the same waived window. Exits with 401/403 otherwise.
 * Returns the api_playground_tokens row (unchanged shape, so existing callers keep working), with one new
 * key added: '_apx_user' — the sample apx_users row this request is acting as, or null when it's the trainee's
 * own token (acting as themself).
 */
function apx_require_token(PDO $pdo): array
{
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? (function_exists('getallheaders') ? (getallheaders()['Authorization'] ?? '') : '');
    if (!preg_match('/^Bearer\s+(.+)$/i', trim((string) $hdr), $m)) {
        api_error('Missing "Authorization: Bearer <your token>" header.', 401, 'missing_token');
    }
    $ctx = apx_authenticate($pdo, trim($m[1]));
    if (!$ctx) api_error('That token is not recognized. Ask your tutor for your API Playground token, or log in again to get a working sample-user token.', 401, 'invalid_token');
    $row = $ctx['playground'];
    if (empty($row['waived_until'])) {
        api_error('This is not a bug or a permissions error on your side: your token exists, but your tutor has never switched your access window on yet. Ask them to "Waive & allow access" for you in the API Playground.', 403, 'access_not_granted');
    }
    if (strtotime($row['waived_until'] . ' UTC') < time()) {
        api_error('Your access window has ended (it expired at ' . $row['waived_until'] . ' UTC). This is working correctly — ask your tutor to waive access again for more time.', 403, 'access_expired');
    }

    if (!empty($row['exam_mode'])) {
        if (!empty($row['exam_closed_at'])) {
            api_send([
                'success' => false,
                'error' => ['code' => 'exam_closed', 'message' => 'This API Exam has been closed by your tutor — no more connections are allowed.'],
                'data' => ['attempts_used' => (int) $row['attempts_used'], 'final_score' => (int) $row['exam_score']],
            ], 403);
        }
        // Every call just counts and scores — there is no attempt cap to run out of.
        $pdo->prepare('UPDATE api_playground_tokens SET attempts_used = attempts_used + 1 WHERE id = ?')->execute([(int) $row['id']]);
        $GLOBALS['__apx_exam'] = ['token_id' => (int) $row['id'], 'request_bytes' => (int) ($_SERVER['CONTENT_LENGTH'] ?? 0)];
    }

    $row['_apx_user'] = $ctx['apx_user'];
    return $row;
}

/** The {id} path segment, from ?id= (this sandbox has no URL rewriting of its own, so /users/{id} is called as show.php?id=). */
function apx_id(): int { return (int) ($_GET['id'] ?? 0); }
