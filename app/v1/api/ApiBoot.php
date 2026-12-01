<?php
// app/v1/api/ApiBoot.php
// Common start for every endpoint under public/api/v1/: JSON-only output (even a fatal PHP error comes
// back as JSON, never an HTML error page a client can't parse), permissive CORS (this API is meant to be
// called from other origins: a mobile app, a separately-hosted React/Flutter app, ...), and $pdo ready to use.
// Usage: the very first line of an endpoint file is `require __DIR__ . '/../../../../app/v1/api/ApiBoot.php';`
ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();

require_once __DIR__ . '/ApiResponse.php';

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        while (ob_get_level() > 0) ob_end_clean();
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => ['code' => 'server_error', 'message' => 'Something went wrong. Please try again.']]);
    }
});

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../models/Connection.php';
require_once __DIR__ . '/ApiAuth.php';

/** @var PDO $pdo */
$pdo = \Models\Connection::getInstance()->getConnection();
