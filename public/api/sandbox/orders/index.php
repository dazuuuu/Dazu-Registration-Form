<?php
// GET /api/sandbox/orders — list orders. POST /api/sandbox/orders — place one.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
apx_require_token($pdo);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $per = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
    $total = (int) $pdo->query('SELECT COUNT(*) FROM apx_orders')->fetchColumn();
    $st = $pdo->prepare('SELECT * FROM apx_orders ORDER BY id DESC LIMIT ? OFFSET ?');
    $st->bindValue(1, $per, PDO::PARAM_INT); $st->bindValue(2, ($page - 1) * $per, PDO::PARAM_INT);
    $st->execute();
    api_ok($st->fetchAll(PDO::FETCH_ASSOC), ['page' => $page, 'per_page' => $per, 'total' => $total]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $in = api_input();
    $pid = (int) ($in['product_id'] ?? 0);
    $qty = max(1, (int) ($in['quantity'] ?? 1));
    $customer = trim((string) ($in['customer_name'] ?? ''));
    if (!$pid || $customer === '') api_error('Send "customer_name" and "product_id".', 422, 'validation');
    $price = $pdo->prepare('SELECT price FROM apx_products WHERE id = ?'); $price->execute([$pid]);
    $p = $price->fetchColumn();
    if ($p === false) api_error('No product with that product_id.', 422, 'validation', ['product_id' => 'Not found.']);
    $pdo->prepare("INSERT INTO apx_orders (customer_name, product_id, quantity, status, total, created_at) VALUES (?, ?, ?, 'pending', ?, UTC_TIMESTAMP())")
        ->execute([$customer, $pid, $qty, round((float) $p * $qty, 2)]);
    $id = (int) $pdo->lastInsertId();
    $st = $pdo->prepare('SELECT * FROM apx_orders WHERE id = ?'); $st->execute([$id]);
    api_ok($st->fetch(PDO::FETCH_ASSOC), [], 201);
}
api_error('Use GET or POST for this endpoint.', 405, 'method_not_allowed');
