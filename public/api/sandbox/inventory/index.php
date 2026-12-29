<?php
// GET /api/sandbox/inventory — list products. POST /api/sandbox/inventory — create one.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
apx_require_token($pdo);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $per = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
    $total = (int) $pdo->query('SELECT COUNT(*) FROM apx_products')->fetchColumn();
    $st = $pdo->prepare('SELECT * FROM apx_products ORDER BY id DESC LIMIT ? OFFSET ?');
    $st->bindValue(1, $per, PDO::PARAM_INT); $st->bindValue(2, ($page - 1) * $per, PDO::PARAM_INT);
    $st->execute();
    api_ok($st->fetchAll(PDO::FETCH_ASSOC), ['page' => $page, 'per_page' => $per, 'total' => $total]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $in = api_input();
    $name = trim((string) ($in['name'] ?? ''));
    if ($name === '') api_error('Send at least "name".', 422, 'validation', ['name' => 'Required.']);
    $pdo->prepare('INSERT INTO apx_products (sku, name, category, price, stock, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())')
        ->execute(['SKU-' . strtoupper(bin2hex(random_bytes(3))), $name, (string) ($in['category'] ?? 'General'), (float) ($in['price'] ?? 0), (int) ($in['stock'] ?? 0)]);
    $id = (int) $pdo->lastInsertId();
    $st = $pdo->prepare('SELECT * FROM apx_products WHERE id = ?'); $st->execute([$id]);
    api_ok($st->fetch(PDO::FETCH_ASSOC), [], 201);
}
api_error('Use GET or POST for this endpoint.', 405, 'method_not_allowed');
