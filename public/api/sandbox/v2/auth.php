<?php
// /api/sandbox/v2/auth.php?action=signup|login|logout|me — the sandbox's own fake signup/login/logout,
// separate from the instance's bearer token (that proves "you may use this sandbox at all"; this proves
// "which fake user you are logged in as inside it").
require_once __DIR__ . '/../../../../app/v1/api/ApiSandboxGenBoot.php';

$action = (string) ($_GET['action'] ?? '');

if ($action === 'me') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') api_error('Method not allowed. Use GET.', 405, 'method_not_allowed');
    $token = apisbx_bearer_token();
    if (!$token) api_error('Send your session token (from login) as the Authorization: Bearer header.', 401, 'missing_token');
    $user = apisbx_profile_by_session_token($pdo, $token);
    if (!$user) api_error('That session token is not recognized or you are logged out. Log in again.', 401, 'invalid_session');
    api_ok(['user' => $user]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_error('Method not allowed. Use POST.', 405, 'method_not_allowed');

if ($action === 'logout') {
    $token = apisbx_bearer_token();
    if (!$token) api_error('Send the session token to log out as the Authorization: Bearer header.', 401, 'missing_token');
    $ok = apisbx_logout($pdo, $token);
    api_ok(['logged_out' => $ok]);
}

$instance = apisbx_require_instance($pdo);
$body = apisbx_req_body();

if ($action === 'signup') {
    $r = apisbx_signup($pdo, (int) $instance['id'], trim((string) ($body['name'] ?? '')), trim((string) ($body['email'] ?? '')), (string) ($body['password'] ?? ''), (string) ($body['role'] ?? 'customer'));
    if (!$r['ok']) api_error($r['error'], 422, 'signup_failed');
    api_ok(['user' => $r['user'], 'token' => $r['token']], [], 201);
}

if ($action === 'login') {
    $r = apisbx_login($pdo, (int) $instance['id'], trim((string) ($body['email'] ?? '')), (string) ($body['password'] ?? ''));
    if (!$r['ok']) api_error($r['error'], 401, 'login_failed');
    api_ok(['user' => $r['user'], 'token' => $r['token']]);
}

api_error('Unknown action. Use ?action=signup, ?action=login, ?action=logout or ?action=me.', 400, 'unknown_action');
