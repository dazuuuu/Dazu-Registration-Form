<?php
// POST /api/sandbox/users/create-seller.php — explicit "create a store owner (seller) account" endpoint — the
// people listing products on NovaTrend. Same shape as POST /users/index.php, role forced to "seller", plus an
// optional "store_name".
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
$caller = apx_require_token($pdo);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_error('Use POST for this endpoint.', 405, 'method_not_allowed');

$in = api_input();
$name = trim((string) ($in['name'] ?? ''));
$email = trim((string) ($in['email'] ?? ''));
$password = (string) ($in['password'] ?? '');
$storeName = trim((string) ($in['store_name'] ?? ''));
if ($name === '' || $email === '' || $password === '') api_error('Send "name", "email" and "password".', 422, 'validation', ['name' => $name === '' ? 'Required.' : null, 'email' => $email === '' ? 'Required.' : null, 'password' => $password === '' ? 'Required.' : null]);
$pdo->prepare("INSERT INTO apx_users (name, email, password, role, store_name, status, created_at) VALUES (?, ?, ?, 'seller', ?, 'active', UTC_TIMESTAMP())")
    ->execute([$name, $email, $password, $storeName !== '' ? $storeName : null]);
$id = (int) $pdo->lastInsertId();
$st = $pdo->prepare('SELECT id, name, email, role, store_name, status, created_at FROM apx_users WHERE id = ?'); $st->execute([$id]);
$user = $st->fetch(PDO::FETCH_ASSOC);
$session = apx_create_session($pdo, (int) $caller['id'], $id);
if (!empty($session['token'])) $user['token'] = $session['token'];
api_ok($user, [], 201);
