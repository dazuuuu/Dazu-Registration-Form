<?php
// GET/POST /api/sandbox/v2/resource.php?r=products — list (GET) or create (POST) records of one resource.
require_once __DIR__ . '/../../../../app/v1/api/ApiSandboxGenBoot.php';

$instance = apisbx_require_instance($pdo);
$resource = (string) ($_GET['r'] ?? '');
$spec = apisbx_resource_spec($instance, $resource);
if (!$spec) api_error('Unknown resource "' . $resource . '". See GET /meta.php for the list for this sandbox.', 404, 'unknown_resource');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $result = apisbx_list($pdo, (int) $instance['id'], $resource, (int) ($_GET['page'] ?? 1), (int) ($_GET['per_page'] ?? 20));
    api_ok($result['items'], ['page' => $result['page'], 'per_page' => $result['per_page'], 'total' => $result['total']]);
}

if ($method === 'POST') {
    $fields = apisbx_req_body();
    unset($fields['id']);
    $r = apisbx_create($pdo, $instance, $resource, $fields, $_FILES);
    if (!$r['ok']) api_error($r['error'], 422, 'create_failed');
    api_ok($r['record'], [], 201);
}

api_error('Method not allowed. Use GET or POST.', 405, 'method_not_allowed');
