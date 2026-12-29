<?php
// GET /api/sandbox/orders/show?id= — one order. PATCH — change its status/quantity. DELETE — remove it.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
apx_require_token($pdo);
$id = apx_id();
if (!$id) api_error('Send ?id=<the order id>.', 422, 'validation');
$st = $pdo->prepare('SELECT * FROM apx_orders WHERE id = ?');
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) api_error('No order with that id.', 404, 'not_found');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') api_ok($row);
if ($method === 'PATCH') {
    $in = api_input();
    $fields = []; $args = [];
    if (array_key_exists('status', $in)) {
        if (!in_array($in['status'], ['pending', 'shipped', 'delivered', 'cancelled'], true)) api_error('status must be one of: pending, shipped, delivered, cancelled.', 422, 'validation');
        $fields[] = 'status = ?'; $args[] = (string) $in['status'];
    }
    if (array_key_exists('quantity', $in)) { $fields[] = 'quantity = ?'; $args[] = max(1, (int) $in['quantity']); }
    if (!$fields) api_error('Send at least one field to change: status or quantity.', 422, 'validation');
    $args[] = $id;
    $pdo->prepare('UPDATE apx_orders SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($args);
    $st->execute([$id]);
    api_ok($st->fetch(PDO::FETCH_ASSOC));
}
if ($method === 'DELETE') {
    $pdo->prepare('DELETE FROM apx_orders WHERE id = ?')->execute([$id]);
    api_ok(['deleted' => true, 'id' => $id]);
}
api_error('Use GET, PATCH or DELETE for this endpoint.', 405, 'method_not_allowed');
