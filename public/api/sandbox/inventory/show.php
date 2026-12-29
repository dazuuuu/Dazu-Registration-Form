<?php
// GET /api/sandbox/inventory/show?id= — one product. PATCH — change fields. DELETE — remove it.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
apx_require_token($pdo);
$id = apx_id();
if (!$id) api_error('Send ?id=<the product id>.', 422, 'validation');
$st = $pdo->prepare('SELECT * FROM apx_products WHERE id = ?');
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) api_error('No product with that id.', 404, 'not_found');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') api_ok($row);
if ($method === 'PATCH') {
    $in = api_input();
    $fields = []; $args = [];
    if (array_key_exists('name', $in)) { $fields[] = 'name = ?'; $args[] = (string) $in['name']; }
    if (array_key_exists('category', $in)) { $fields[] = 'category = ?'; $args[] = (string) $in['category']; }
    if (array_key_exists('price', $in)) { $fields[] = 'price = ?'; $args[] = (float) $in['price']; }
    if (array_key_exists('stock', $in)) { $fields[] = 'stock = ?'; $args[] = (int) $in['stock']; }
    if (!$fields) api_error('Send at least one field to change: name, category, price or stock.', 422, 'validation');
    $args[] = $id;
    $pdo->prepare('UPDATE apx_products SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($args);
    $st->execute([$id]);
    api_ok($st->fetch(PDO::FETCH_ASSOC));
}
if ($method === 'DELETE') {
    $pdo->prepare('DELETE FROM apx_products WHERE id = ?')->execute([$id]);
    api_ok(['deleted' => true, 'id' => $id]);
}
api_error('Use GET, PATCH or DELETE for this endpoint.', 405, 'method_not_allowed');
