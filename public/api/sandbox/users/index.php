<?php
// GET /api/sandbox/users — list every sample user (paginated). POST /api/sandbox/users — create one and
// get back a working bearer token for them, so you can immediately make the next few calls "as" this user.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
$caller = apx_require_token($pdo);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $per = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
    $total = (int) $pdo->query('SELECT COUNT(*) FROM apx_users')->fetchColumn();
    $st = $pdo->prepare('SELECT id, name, email, role, status, created_at FROM apx_users ORDER BY id DESC LIMIT ? OFFSET ?');
    $st->bindValue(1, $per, PDO::PARAM_INT); $st->bindValue(2, ($page - 1) * $per, PDO::PARAM_INT);
    $st->execute();
    api_ok($st->fetchAll(PDO::FETCH_ASSOC), ['page' => $page, 'per_page' => $per, 'total' => $total]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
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
}
api_error('Use GET or POST for this endpoint.', 405, 'method_not_allowed');
