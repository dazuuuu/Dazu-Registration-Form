<?php
// GET /api/v1/auth/me — (Bearer token) -> the signed-in user's own profile.
require __DIR__ . '/../../../../app/v1/api/ApiBoot.php';

$user = api_current_user($pdo);   // 401s itself if the token is missing/invalid/expired

$users = new \UserModel($pdo);
$profile = $users->getProfile((int) $user['id']) ?: [];

api_ok([
    'id' => (int) $user['id'],
    'username' => $user['username'],
    'email' => $user['email'],
    'role' => $user['role_name'],
    'first_name' => $profile['first_name'] ?? null,
    'last_name' => $profile['last_name'] ?? null,
    'phone' => $profile['phone'] ?? null,
]);
