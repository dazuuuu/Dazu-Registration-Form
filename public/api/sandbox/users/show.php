<?php
// GET /api/sandbox/users/show?id= — one user. PATCH — change fields. DELETE — remove it.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
apx_require_token($pdo);
$id = apx_id();
if (!$id) api_error('Send ?id=<the user id>.', 422, 'validation');
$st = $pdo->prepare('SELECT id, name, email, role, status, created_at FROM apx_users WHERE id = ?');
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) api_error('No user with that id.', 404, 'not_found');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') api_ok($row);
if ($method === 'PATCH') {
    $in = api_input();
    $fields = []; $args = [];
    foreach (['name', 'email', 'role', 'status'] as $f) if (array_key_exists($f, $in)) { $fields[] = "$f = ?"; $args[] = (string) $in[$f]; }
    if (!$fields) api_error('Send at least one field to change: name, email, role or status.', 422, 'validation');
    $args[] = $id;
    $pdo->prepare('UPDATE apx_users SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($args);
    $st->execute([$id]);
    api_ok($st->fetch(PDO::FETCH_ASSOC));
}
if ($method === 'DELETE') {
    $pdo->prepare('DELETE FROM apx_users WHERE id = ?')->execute([$id]);
    api_ok(['deleted' => true, 'id' => $id]);
}
api_error('Use GET, PATCH or DELETE for this endpoint.', 405, 'method_not_allowed');
