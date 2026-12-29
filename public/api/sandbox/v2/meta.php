<?php
// GET /api/sandbox/v2/meta.php — the current instance's template manifest (resources, fields, example
// endpoints). This is what the student page's docs/tester panel renders.
require_once __DIR__ . '/../../../../app/v1/api/ApiSandboxGenBoot.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') api_error('Method not allowed.', 405, 'method_not_allowed');

$instance = apisbx_require_instance($pdo);
$tpl = apisbx_template($instance['template_key']);

$resources = [];
foreach ($tpl['resources'] as $key => $spec) {
    $resources[] = [
        'resource' => $key,
        'label' => $spec['label'],
        'fields' => $spec['fields'],
        'upload_field' => $spec['upload_field'] ?? null,
        'endpoints' => [
            ['method' => 'GET', 'path' => '/resource.php?r=' . $key, 'desc' => 'List every ' . $spec['label'] . '.'],
            ['method' => 'GET', 'path' => '/record.php?r=' . $key . '&id=1', 'desc' => 'Get one by id.'],
            ['method' => 'POST', 'path' => '/resource.php?r=' . $key, 'desc' => 'Create a new one.' . (!empty($spec['upload_field']) ? ' Send as multipart/form-data to include an "' . $spec['upload_field'] . '" file.' : '')],
            ['method' => 'PATCH', 'path' => '/record.php?r=' . $key . '&id=1', 'desc' => 'Change one or more fields.'],
            ['method' => 'DELETE', 'path' => '/record.php?r=' . $key . '&id=1', 'desc' => 'Delete it.'],
        ],
    ];
}

api_ok([
    'template' => $instance['template_key'],
    'label' => $tpl['label'],
    'description' => $tpl['description'],
    'expires_at' => $instance['expires_at'],
    'auth' => [
        ['method' => 'POST', 'path' => '/auth.php?action=signup', 'desc' => 'Create a fake user inside this sandbox (name, email, password). Returns a session token.'],
        ['method' => 'POST', 'path' => '/auth.php?action=login', 'desc' => 'Log in as a sandbox user (email, password). Returns a session token.'],
        ['method' => 'POST', 'path' => '/auth.php?action=logout', 'desc' => 'Invalidate a session token (send it as the Bearer token for this call).'],
    ],
    'resources' => $resources,
]);
