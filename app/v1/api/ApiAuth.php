<?php
// app/v1/api/ApiAuth.php
// Token-based auth for the JSON API: issue a token on login, and read/validate it on every protected
// endpoint via a Bearer header. Separate from the website's own PHP-session login (public/auth/login.php) —
// a mobile/React/Flutter client has no browser cookie jar to carry a PHP session, so it needs a token it can
// store itself and send back on every request instead. Table: migration 143.
require_once __DIR__ . '/ApiResponse.php';
require_once __DIR__ . '/../models/UserModel.php';

if (!function_exists('api_token_hash')) {

    function api_token_hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return array{token:string, expires_at:string} */
    function api_issue_token(PDO $db, int $userId, ?string $deviceName = null, int $ttlDays = 90): array
    {
        $token = bin2hex(random_bytes(32));
        $expires = gmdate('Y-m-d H:i:s', time() + $ttlDays * 86400);
        $db->prepare('INSERT INTO api_tokens (user_id, token_hash, device_name, created_at, expires_at) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')
            ->execute([$userId, api_token_hash($token), $deviceName !== null ? mb_substr($deviceName, 0, 100) : null, $expires]);
        return ['token' => $token, 'expires_at' => $expires];
    }

    function api_revoke_token(PDO $db, string $rawToken): void
    {
        $db->prepare('UPDATE api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE token_hash = ?')->execute([api_token_hash($rawToken)]);
    }

    function api_bearer_token(): ?string
    {
        $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if ($hdr === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) if (strcasecmp($k, 'Authorization') === 0) { $hdr = $v; break; }
        }
        return preg_match('/^Bearer\s+(.+)$/i', trim((string) $hdr), $m) ? trim($m[1]) : null;
    }

    /**
     * The authenticated user (users.* + role_name), or null. When $required, a missing/invalid/expired
     * token or an inactive account ends the request immediately with a 401 JSON error.
     */
    function api_current_user(PDO $db, bool $required = true): ?array
    {
        $raw = api_bearer_token();
        if ($raw === null) {
            if ($required) api_error('Missing or invalid Authorization header. Expected: Bearer <token>.', 401, 'unauthenticated');
            return null;
        }
        $st = $db->prepare('SELECT * FROM api_tokens WHERE token_hash = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())');
        $st->execute([api_token_hash($raw)]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            if ($required) api_error('That token is invalid, expired or revoked. Please sign in again.', 401, 'unauthenticated');
            return null;
        }
        $db->prepare('UPDATE api_tokens SET last_used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int) $row['id']]);
        $user = (new \UserModel($db))->getUserById((int) $row['user_id']);
        if (!$user || !$user['is_active']) {
            if ($required) api_error('This account is no longer active.', 403, 'account_inactive');
            return null;
        }
        return $user;
    }
}
