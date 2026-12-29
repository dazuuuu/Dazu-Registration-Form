<?php
// GET /api/sandbox/payments — list payments. POST /api/sandbox/payments — record one against an order.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
apx_require_token($pdo);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $per = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
    $total = (int) $pdo->query('SELECT COUNT(*) FROM apx_payments')->fetchColumn();
    $st = $pdo->prepare('SELECT * FROM apx_payments ORDER BY id DESC LIMIT ? OFFSET ?');
    $st->bindValue(1, $per, PDO::PARAM_INT); $st->bindValue(2, ($page - 1) * $per, PDO::PARAM_INT);
    $st->execute();
    api_ok($st->fetchAll(PDO::FETCH_ASSOC), ['page' => $page, 'per_page' => $per, 'total' => $total]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $in = api_input();
    $oid = (int) ($in['order_id'] ?? 0);
    if (!$oid) api_error('Send "order_id".', 422, 'validation');
    $ord = $pdo->prepare('SELECT total FROM apx_orders WHERE id = ?'); $ord->execute([$oid]);
    $total = $ord->fetchColumn();
    if ($total === false) api_error('No order with that order_id.', 422, 'validation', ['order_id' => 'Not found.']);
    $methods = ['mpesa', 'card', 'bank_transfer', 'cash'];
    $method = in_array($in['method'] ?? '', $methods, true) ? $in['method'] : 'mpesa';
    $pdo->prepare("INSERT INTO apx_payments (order_id, amount, method, status, reference, created_at) VALUES (?, ?, ?, 'pending', ?, UTC_TIMESTAMP())")
        ->execute([$oid, (float) ($in['amount'] ?? $total), $method, 'PMT-' . strtoupper(bin2hex(random_bytes(4)))]);
    $id = (int) $pdo->lastInsertId();
    $st = $pdo->prepare('SELECT * FROM apx_payments WHERE id = ?'); $st->execute([$id]);
    api_ok($st->fetch(PDO::FETCH_ASSOC), [], 201);
}
api_error('Use GET or POST for this endpoint.', 405, 'method_not_allowed');
