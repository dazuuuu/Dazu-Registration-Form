<?php
// app/v1/api/ApiSandboxGenBoot.php — common start for every endpoint under public/api/sandbox/v2/ (the
// self-service API Sandbox Generator: a student's own isolated, auto-seeded, auto-expiring instance of one
// of 5 domain templates). Separate from ApiSandboxBoot.php (the older, tutor-granted, single shared
// Playground) — unrelated tables, unrelated tokens, nothing shared.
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
header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../models/Connection.php';
require_once __DIR__ . '/../services/ApiSandboxService.php';

/** @var PDO $pdo */
$pdo = \Models\Connection::getInstance()->getConnection();
if (!apisbx_installed($pdo)) {
    api_error('The API Sandbox Generator is not set up yet. Ask the office to run System Updates.', 503, 'not_installed');
}

function apisbx_bearer_token(): ?string
{
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? (function_exists('getallheaders') ? (getallheaders()['Authorization'] ?? '') : '');
    return preg_match('/^Bearer\s+(.+)$/i', trim((string) $hdr), $m) ? trim($m[1]) : null;
}

/** Require a valid, live instance token. Exits with 401/410 otherwise. Returns the instance row. */
function apisbx_require_instance(PDO $pdo): array
{
    $token = apisbx_bearer_token();
    if (!$token) api_error('Missing "Authorization: Bearer <your sandbox token>" header.', 401, 'missing_token');
    $instance = apisbx_authenticate_instance($pdo, $token);
    if (!$instance) api_error('That sandbox token is not recognized.', 401, 'invalid_token');
    if ($instance['status'] !== 'active') {
        api_error('This sandbox has expired. Go back to your API Sandbox page and regenerate it.', 410, 'sandbox_expired');
    }
    apisbx_log_request($pdo, (int) $instance['id']);
    return $instance;
}

/** The {id} path segment, from ?id= (no URL rewriting here, same convention as the older sandbox). */
function apisbx_id(): int { return (int) ($_GET['id'] ?? 0); }

/** Body for POST/PATCH/PUT: JSON body if sent as JSON, otherwise $_POST (so multipart/form-data uploads work too). */
function apisbx_req_body(): array
{
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ct, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $j = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($j) ? $j : [];
    }
    return $_POST;
}
