<?php
// POST /api/v1/auth/logout — (Bearer token) -> revokes just this one token/device, others keep working.
require __DIR__ . '/../../../../app/v1/api/ApiBoot.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_error('Method not allowed. Use POST.', 405, 'method_not_allowed');

$raw = api_bearer_token();
if ($raw === null) api_error('Missing or invalid Authorization header. Expected: Bearer <token>.', 401, 'unauthenticated');
api_revoke_token($pdo, $raw);
api_ok(['message' => 'Signed out.']);
