<?php
// POST /api/sandbox/users/create.php — explicit "create a user" endpoint (identical to POST /users/index.php;
// this one exists only because its name makes the action obvious when you're new to APIs). Returns a working
// bearer token for the new user, so you can keep going and create products/orders/payments "as" them.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
$caller = apx_require_token($pdo);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_error('Use POST for this endpoint.', 405, 'method_not_allowed');

$in = api_input();
$name = trim((string) ($in['name'] ?? ''));
$email = trim((string) ($in['email'] ?? ''));
if ($name === '' || $email === '') api_error('Send "name" and "email".', 422, 'validation', ['name' => $name === '' ? 'Required.' : null, 'email' => $email === '' ? 'Required.' : null]);
$pdo->prepare("INSERT INTO apx_users (name, email, role, status, created_at) VALUES (?, ?, ?, 'active', UTC_TIMESTAMP())")
    ->execute([$name, $email, (string) ($in['role'] ?? 'customer')]);
$id = (int) $pdo->lastInsertId();
$st = $pdo->prepare('SELECT id, name, email, role, status, created_at FROM apx_users WHERE id = ?'); $st->execute([$id]);
$user = $st->fetch(PDO::FETCH_ASSOC);
$session = apx_create_session($pdo, (int) $caller['id'], $id);
if (!empty($session['token'])) $user['token'] = $session['token'];
api_ok($user, [], 201);
