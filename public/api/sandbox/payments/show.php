<?php
// GET /api/sandbox/payments/show?id= — one payment. PATCH — change its status. DELETE — remove it.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
apx_require_token($pdo);
$id = apx_id();
if (!$id) api_error('Send ?id=<the payment id>.', 422, 'validation');
$st = $pdo->prepare('SELECT * FROM apx_payments WHERE id = ?');
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) api_error('No payment with that id.', 404, 'not_found');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') api_ok($row);
if ($method === 'PATCH') {
    $in = api_input();
    if (!array_key_exists('status', $in)) api_error('Send "status": pending, confirmed, failed or refunded.', 422, 'validation');
    if (!in_array($in['status'], ['pending', 'confirmed', 'failed', 'refunded'], true)) api_error('status must be one of: pending, confirmed, failed, refunded.', 422, 'validation');
    $pdo->prepare('UPDATE apx_payments SET status = ? WHERE id = ?')->execute([(string) $in['status'], $id]);
    $st->execute([$id]);
    api_ok($st->fetch(PDO::FETCH_ASSOC));
}
if ($method === 'DELETE') {
    $pdo->prepare('DELETE FROM apx_payments WHERE id = ?')->execute([$id]);
    api_ok(['deleted' => true, 'id' => $id]);
}
api_error('Use GET, PATCH or DELETE for this endpoint.', 405, 'method_not_allowed');
