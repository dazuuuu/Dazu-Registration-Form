<?php
// GET/PATCH/PUT/DELETE /api/sandbox/v2/record.php?r=products&id=5 — one record of one resource.
// To replace an uploaded image on update (PHP only parses file uploads on POST), send POST with a
// multipart body and either ?_method=PATCH or a form field _method=PATCH.
require_once __DIR__ . '/../../../../app/v1/api/ApiSandboxGenBoot.php';

$instance = apisbx_require_instance($pdo);
$resource = (string) ($_GET['r'] ?? '');
$spec = apisbx_resource_spec($instance, $resource);
if (!$spec) api_error('Unknown resource "' . $resource . '". See GET /meta.php for the list for this sandbox.', 404, 'unknown_resource');
$id = apisbx_id();
if ($id <= 0) api_error('Missing or invalid ?id=.', 400, 'missing_id');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    $override = strtoupper((string) ($_GET['_method'] ?? $_POST['_method'] ?? ''));
    if (in_array($override, ['PATCH', 'PUT'], true)) $method = $override;
}

if ($method === 'GET') {
    $record = apisbx_get($pdo, (int) $instance['id'], $resource, $id);
    if (!$record) api_error('Not found.', 404, 'not_found');
    api_ok($record);
}

if (in_array($method, ['PATCH', 'PUT'], true)) {
    $fields = apisbx_req_body();
    unset($fields['id'], $fields['_method']);
    $r = apisbx_update($pdo, $instance, $resource, $id, $fields, $_FILES);
    if (!$r['ok']) api_error($r['error'], 404, 'not_found');
    api_ok($r['record']);
}

if ($method === 'DELETE') {
    $ok = apisbx_delete($pdo, $instance, $resource, $id);
    if (!$ok) api_error('Not found.', 404, 'not_found');
    api_ok(['deleted' => true]);
}

api_error('Method not allowed. Use GET, PATCH, PUT or DELETE.', 405, 'method_not_allowed');
