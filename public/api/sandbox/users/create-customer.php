<?php
// POST /api/sandbox/users/create-customer.php — explicit "create a customer account" endpoint (a NovaTrend
// shopper). Same shape as POST /users/index.php, but the role is always forced to "customer".
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
$caller = apx_require_token($pdo);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_error('Use POST for this endpoint.', 405, 'method_not_allowed');

$in = api_input();
$name = trim((string) ($in['name'] ?? ''));
$email = trim((string) ($in['email'] ?? ''));
$password = (string) ($in['password'] ?? '');
if ($name === '' || $email === '' || $password === '') api_error('Send "name", "email" and "password".', 422, 'validation', ['name' => $name === '' ? 'Required.' : null, 'email' => $email === '' ? 'Required.' : null, 'password' => $password === '' ? 'Required.' : null]);
$pdo->prepare("INSERT INTO apx_users (name, email, password, role, status, created_at) VALUES (?, ?, ?, 'customer', 'active', UTC_TIMESTAMP())")
    ->execute([$name, $email, $password]);
$id = (int) $pdo->lastInsertId();
$st = $pdo->prepare('SELECT id, name, email, role, status, created_at FROM apx_users WHERE id = ?'); $st->execute([$id]);
$user = $st->fetch(PDO::FETCH_ASSOC);
$session = apx_create_session($pdo, (int) $caller['id'], $id);
if (!empty($session['token'])) $user['token'] = $session['token'];
api_ok($user, [], 201);
