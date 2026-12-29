<?php
// POST /api/sandbox/auth/login — body: {"email": "...", "password": "..."}. Still needs your own API Playground
// bearer token in the Authorization header (that's what proves you're allowed to use the sandbox at all) —
// but logging in now gives back a REAL, working token for that specific sample user, not the same token every
// time. Use that new token as your Bearer for every call you make "as" this user afterwards.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_error('Use POST for this endpoint.', 405, 'method_not_allowed');
$caller = apx_require_token($pdo);

$in = api_input();
$email = trim((string) ($in['email'] ?? ''));
$password = (string) ($in['password'] ?? '');
if ($email === '' || $password === '') api_error('Send "email" and "password" in the request body.', 422, 'validation');

$st = $pdo->prepare('SELECT * FROM apx_users WHERE email = ?');
$st->execute([$email]);
$user = $st->fetch(PDO::FETCH_ASSOC);
if (!$user || $password !== $user['password']) api_error('Wrong email or password. Try one of the sample users from GET /users/index.php, password is "Passw0rd!" unless you changed it.', 401, 'invalid_credentials');

$session = apx_create_session($pdo, (int) $caller['id'], (int) $user['id']);
if (empty($session['token'])) api_error('Ask the office to run System Updates (migration 149) so logging in can hand back a real token.', 503, 'not_installed');

api_ok(['user' => ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']], 'token' => $session['token']]);
