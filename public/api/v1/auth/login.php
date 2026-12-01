<?php
// POST /api/v1/auth/login — {email, password, device_name?} -> {token, expires_at, user}
// Reuses the exact same password check as the website's own login (public/auth/login.php); only the
// outcome differs: a Bearer token instead of a PHP session cookie, for clients with no cookie jar.
require __DIR__ . '/../../../../app/v1/api/ApiBoot.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_error('Method not allowed. Use POST.', 405, 'method_not_allowed');

$in = api_input();
$email = strtolower(trim((string) ($in['email'] ?? '')));
$password = (string) ($in['password'] ?? '');
$device = trim((string) ($in['device_name'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) api_error('Enter a valid email address.', 422, 'validation_error', ['email' => 'Enter a valid email address.']);
if ($password === '') api_error('Enter your password.', 422, 'validation_error', ['password' => 'Enter your password.']);

$users = new \UserModel($pdo);
$user = $users->getUserByEmail($email);
if (!$user || !password_verify($password, $user['password_hash'] ?? '')) {
    api_error('Incorrect email or password.', 401, 'invalid_credentials');
}
if (empty($user['is_active'])) api_error('This account is deactivated. Contact the office.', 403, 'account_inactive');

$issued = api_issue_token($pdo, (int) $user['id'], $device !== '' ? $device : null);

api_ok([
    'token' => $issued['token'],
    'expires_at' => $issued['expires_at'],
    'user' => [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'email' => $user['email'],
        'role' => $user['role_name'],
    ],
]);
