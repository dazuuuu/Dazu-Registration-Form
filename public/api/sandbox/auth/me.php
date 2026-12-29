<?php
// GET /api/sandbox/auth/me — who does this bearer token belong to? If you're using a sample-user token (from
// /auth/login or from creating a user), this returns THAT sample user's identity, not your own.
require __DIR__ . '/../../../../app/v1/api/ApiSandboxBoot.php';
$row = apx_require_token($pdo);
if ($row['_apx_user']) {
    api_ok(['acting_as' => 'sample_user', 'user' => $row['_apx_user']]);
}
api_ok(['acting_as' => 'yourself', 'user_id' => (int) $row['user_id'], 'role' => $row['role'], 'waived_until' => $row['waived_until'], 'last_used_at' => $row['last_used_at']]);
