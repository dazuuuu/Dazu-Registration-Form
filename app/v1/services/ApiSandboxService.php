<?php
// app/v1/services/ApiSandboxService.php — the one generic engine behind the self-service API Sandbox
// Generator. A student picks a template (ApiSandboxTemplates.php) and gets an isolated, auto-seeded,
// auto-expiring (7 days) instance; every resource of every template is served by the same generic CRUD
// below, over api_sandbox_records, instead of one hand-written table/endpoint per template.
require_once __DIR__ . '/ApiSandboxTemplates.php';
require_once __DIR__ . '/../helpers/uploads.php';

if (!function_exists('apisbx_installed')) {

    function apisbx_installed(PDO $db): bool
    {
        try { $db->query('SELECT id FROM api_sandbox_instances LIMIT 0'); return true; } catch (Throwable $e) { return false; }
    }

    function apisbx_upload_dir(int $instanceId): string
    {
        return __DIR__ . '/../../public/uploads/api_sandbox/' . $instanceId;
    }

    function apisbx_upload_web_dir(int $instanceId): string
    {
        return url('uploads/api_sandbox/' . $instanceId);
    }

    function apisbx_rrmdir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            $path = $dir . '/' . $f;
            is_dir($path) ? apisbx_rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /** The student's current instance (any status), or null if they've never generated one. */
    function apisbx_my_instance(PDO $db, int $userId): ?array
    {
        $st = $db->prepare('SELECT * FROM api_sandbox_instances WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    function apisbx_is_live(array $instance): bool
    {
        return $instance['status'] === 'active' && strtotime($instance['expires_at'] . ' UTC') >= time();
    }

    /** Seeds every resource of a template into api_sandbox_records for one instance. */
    function apisbx_seed(PDO $db, int $instanceId, string $templateKey): void
    {
        $tpl = apisbx_template($templateKey);
        if (!$tpl) return;
        $ins = $db->prepare('INSERT INTO api_sandbox_records (instance_id, resource, local_id, data, created_at, updated_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())');
        $seededIds = [];
        foreach ($tpl['resources'] as $resource => $spec) {
            $ids = [];
            for ($i = 1; $i <= (int) $spec['seed_count']; $i++) {
                $row = ($spec['seed'])($i, $seededIds);
                $ins->execute([$instanceId, $resource, $i, json_encode($row, JSON_UNESCAPED_SLASHES)]);
                $ids[] = $i;
            }
            $seededIds[$resource] = $ids;
        }
    }

    /** The fixed password every seeded sandbox account uses — fine for a disposable, token-gated sandbox. */
    if (!defined('APISBX_SEED_PASSWORD')) define('APISBX_SEED_PASSWORD', 'Sandbox123!');

    /** Seeds one ready-made login per role the template defines (admin, staff/tutor/doctor, etc.),
     * so the student can log in "as" each kind of user immediately instead of having to sign up first. */
    function apisbx_seed_role_accounts(PDO $db, int $instanceId, string $templateKey): array
    {
        $tpl = apisbx_template($templateKey);
        $roles = $tpl['roles'] ?? ['admin'];
        $accounts = [];
        foreach ($roles as $role) {
            $email = $role . '@sandbox.local';
            apisbx_signup($db, $instanceId, ucfirst($role) . ' Demo', $email, APISBX_SEED_PASSWORD, $role);
            $accounts[] = ['role' => $role, 'email' => $email, 'password' => APISBX_SEED_PASSWORD];
        }
        return $accounts;
    }

    /** Deletes every record/user/session + uploaded file for one instance (used by replace and regenerate). */
    function apisbx_wipe(PDO $db, int $instanceId): void
    {
        $db->prepare('DELETE FROM api_sandbox_records WHERE instance_id = ?')->execute([$instanceId]);
        $db->prepare('DELETE FROM api_sandbox_sessions WHERE instance_id = ?')->execute([$instanceId]);
        $db->prepare('DELETE FROM api_sandbox_users WHERE instance_id = ?')->execute([$instanceId]);
        $db->prepare('DELETE FROM api_sandbox_requests WHERE instance_id = ?')->execute([$instanceId]);
        apisbx_rrmdir(apisbx_upload_dir($instanceId));
    }

    /** Fire-and-forget: records one call to this instance (method, path, status) once the response is sent. */
    function apisbx_log_request(PDO $db, int $instanceId): void
    {
        register_shutdown_function(function () use ($db, $instanceId) {
            try {
                $path = (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
                $db->prepare('INSERT INTO api_sandbox_requests (instance_id, method, path, status_code, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())')
                   ->execute([$instanceId, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), mb_substr($path, 0, 255), (int) http_response_code()]);
            } catch (Throwable $e) {
            }
        });
    }

    /** Insights for the student's Sandbox page: request totals, status breakdown, recent calls, record counts. */
    function apisbx_insights(PDO $db, array $instance): array
    {
        $instanceId = (int) $instance['id'];
        $st = $db->prepare('SELECT COUNT(*) FROM api_sandbox_requests WHERE instance_id = ?');
        $st->execute([$instanceId]);
        $total = (int) $st->fetchColumn();

        $st = $db->prepare("SELECT
                SUM(status_code BETWEEN 200 AND 299) AS ok,
                SUM(status_code BETWEEN 400 AND 499) AS client_err,
                SUM(status_code >= 500) AS server_err
            FROM api_sandbox_requests WHERE instance_id = ?");
        $st->execute([$instanceId]);
        $byStatus = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        $st = $db->prepare('SELECT method, path, status_code, created_at FROM api_sandbox_requests WHERE instance_id = ? ORDER BY id DESC LIMIT 25');
        $st->execute([$instanceId]);
        $recent = $st->fetchAll(PDO::FETCH_ASSOC);

        $st = $db->prepare('SELECT resource, COUNT(*) AS total FROM api_sandbox_records WHERE instance_id = ? GROUP BY resource');
        $st->execute([$instanceId]);
        $records = $st->fetchAll(PDO::FETCH_ASSOC);

        return [
            'total' => $total,
            'ok' => (int) ($byStatus['ok'] ?? 0),
            'client_err' => (int) ($byStatus['client_err'] ?? 0),
            'server_err' => (int) ($byStatus['server_err'] ?? 0),
            'recent' => $recent,
            'records' => $records,
        ];
    }

    /** Creates a fresh instance for this template, replacing (deleting) any existing one for this user. */
    function apisbx_create_instance(PDO $db, int $userId, string $templateKey): array
    {
        if (!apisbx_template($templateKey)) {
            return ['ok' => false, 'error' => 'Unknown template.'];
        }
        $existing = apisbx_my_instance($db, $userId);
        if ($existing) {
            apisbx_wipe($db, (int) $existing['id']);
            $db->prepare('DELETE FROM api_sandbox_instances WHERE id = ?')->execute([(int) $existing['id']]);
        }
        $token = bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO api_sandbox_instances (user_id, template_key, token, status, created_at, expires_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 7 DAY))')
           ->execute([$userId, $templateKey, $token, 'active']);
        $id = (int) $db->lastInsertId();
        apisbx_seed($db, $id, $templateKey);
        $accounts = apisbx_seed_role_accounts($db, $id, $templateKey);
        return ['ok' => true, 'instance' => apisbx_my_instance($db, $userId), 'accounts' => $accounts];
    }

    /** Wipes and re-seeds the student's current instance, resets the 7-day expiry, keeps the same token. */
    function apisbx_regenerate(PDO $db, int $userId): array
    {
        $instance = apisbx_my_instance($db, $userId);
        if (!$instance) return ['ok' => false, 'error' => 'No sandbox to regenerate yet.'];
        $id = (int) $instance['id'];
        apisbx_wipe($db, $id);
        $db->prepare("UPDATE api_sandbox_instances SET status = 'active', expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 7 DAY), regenerated_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$id]);
        apisbx_seed($db, $id, $instance['template_key']);
        $accounts = apisbx_seed_role_accounts($db, $id, $instance['template_key']);
        return ['ok' => true, 'instance' => apisbx_my_instance($db, $userId), 'accounts' => $accounts];
    }

    /** Looks up an instance by its bearer token. Returns null if unknown, or the row with status live-checked. */
    function apisbx_authenticate_instance(PDO $db, string $token): ?array
    {
        $st = $db->prepare('SELECT * FROM api_sandbox_instances WHERE token = ?');
        $st->execute([$token]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        if ($row['status'] === 'active' && strtotime($row['expires_at'] . ' UTC') < time()) {
            $db->prepare("UPDATE api_sandbox_instances SET status = 'expired' WHERE id = ?")->execute([(int) $row['id']]);
            $row['status'] = 'expired';
        }
        return $row;
    }

    /** Marks instances past their expiry as expired; hard-deletes (rows + files) ones expired 3+ days ago. */
    function apisbx_expire_sweep(PDO $db): array
    {
        $expired = $db->prepare("UPDATE api_sandbox_instances SET status = 'expired' WHERE status = 'active' AND expires_at < UTC_TIMESTAMP()");
        $expired->execute();
        $flagged = $expired->rowCount();

        $old = $db->query("SELECT id FROM api_sandbox_instances WHERE status = 'expired' AND expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 3 DAY)")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($old as $id) {
            apisbx_wipe($db, (int) $id);
            $db->prepare('DELETE FROM api_sandbox_instances WHERE id = ?')->execute([(int) $id]);
        }
        return ['flagged_expired' => $flagged, 'hard_deleted' => count($old)];
    }

    /* ---------- Generic CRUD over api_sandbox_records ---------- */

    function apisbx_resource_spec(array $instance, string $resource): ?array
    {
        $tpl = apisbx_template($instance['template_key']);
        return $tpl['resources'][$resource] ?? null;
    }

    function apisbx_row_out(array $row): array
    {
        $data = json_decode($row['data'], true) ?: [];
        return ['id' => (int) $row['local_id']] + $data;
    }

    function apisbx_list(PDO $db, int $instanceId, string $resource, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $countSt = $db->prepare('SELECT COUNT(*) FROM api_sandbox_records WHERE instance_id = ? AND resource = ?');
        $countSt->execute([$instanceId, $resource]);
        $total = (int) $countSt->fetchColumn();
        $st = $db->prepare('SELECT * FROM api_sandbox_records WHERE instance_id = ? AND resource = ? ORDER BY local_id ASC LIMIT ? OFFSET ?');
        $st->bindValue(1, $instanceId, PDO::PARAM_INT);
        $st->bindValue(2, $resource, PDO::PARAM_STR);
        $st->bindValue(3, $perPage, PDO::PARAM_INT);
        $st->bindValue(4, ($page - 1) * $perPage, PDO::PARAM_INT);
        $st->execute();
        return ['items' => array_map('apisbx_row_out', $st->fetchAll(PDO::FETCH_ASSOC)), 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }

    function apisbx_get(PDO $db, int $instanceId, string $resource, int $localId): ?array
    {
        $st = $db->prepare('SELECT * FROM api_sandbox_records WHERE instance_id = ? AND resource = ? AND local_id = ?');
        $st->execute([$instanceId, $resource, $localId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ? apisbx_row_out($row) : null;
    }

    function apisbx_next_local_id(PDO $db, int $instanceId, string $resource): int
    {
        $st = $db->prepare('SELECT COALESCE(MAX(local_id), 0) + 1 FROM api_sandbox_records WHERE instance_id = ? AND resource = ?');
        $st->execute([$instanceId, $resource]);
        return (int) $st->fetchColumn();
    }

    /** Saves an uploaded file for a resource's upload_field, returning the web path, or null if none given. */
    function apisbx_handle_upload(int $instanceId, string $resource, ?array $spec, array $files): ?string
    {
        $field = $spec['upload_field'] ?? null;
        if (!$field || empty($files[$field]['name'])) return null;
        $up = upload_image($files[$field], apisbx_upload_dir($instanceId) . '/' . $resource, apisbx_upload_web_dir($instanceId) . '/' . $resource);
        return $up['ok'] ? $up['path'] : null;
    }

    function apisbx_create(PDO $db, array $instance, string $resource, array $fields, array $files = []): array
    {
        $instanceId = (int) $instance['id'];
        $spec = apisbx_resource_spec($instance, $resource);
        if (!$spec) return ['ok' => false, 'error' => 'Unknown resource.'];
        $path = apisbx_handle_upload($instanceId, $resource, $spec, $files);
        if ($path && !empty($spec['upload_field'])) $fields[$spec['upload_field']] = $path;
        $localId = apisbx_next_local_id($db, $instanceId, $resource);
        $db->prepare('INSERT INTO api_sandbox_records (instance_id, resource, local_id, data, created_at, updated_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())')
           ->execute([$instanceId, $resource, $localId, json_encode($fields, JSON_UNESCAPED_SLASHES)]);
        return ['ok' => true, 'record' => apisbx_get($db, $instanceId, $resource, $localId)];
    }

    function apisbx_update(PDO $db, array $instance, string $resource, int $localId, array $fields, array $files = []): array
    {
        $instanceId = (int) $instance['id'];
        $spec = apisbx_resource_spec($instance, $resource);
        $st = $db->prepare('SELECT * FROM api_sandbox_records WHERE instance_id = ? AND resource = ? AND local_id = ?');
        $st->execute([$instanceId, $resource, $localId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$spec || !$row) return ['ok' => false, 'error' => 'Not found.'];
        $existing = json_decode($row['data'], true) ?: [];
        $path = apisbx_handle_upload($instanceId, $resource, $spec, $files);
        if ($path) {
            if (!empty($spec['upload_field']) && !empty($existing[$spec['upload_field']])) {
                @unlink(__DIR__ . '/../../public/' . ltrim(str_replace(url(''), '', $existing[$spec['upload_field']]), '/'));
            }
            $fields[$spec['upload_field']] = $path;
        }
        $merged = array_merge($existing, $fields);
        $db->prepare('UPDATE api_sandbox_records SET data = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?')
           ->execute([json_encode($merged, JSON_UNESCAPED_SLASHES), (int) $row['id']]);
        return ['ok' => true, 'record' => apisbx_get($db, $instanceId, $resource, $localId)];
    }

    function apisbx_delete(PDO $db, array $instance, string $resource, int $localId): bool
    {
        $instanceId = (int) $instance['id'];
        $spec = apisbx_resource_spec($instance, $resource);
        $st = $db->prepare('SELECT * FROM api_sandbox_records WHERE instance_id = ? AND resource = ? AND local_id = ?');
        $st->execute([$instanceId, $resource, $localId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return false;
        if ($spec && !empty($spec['upload_field'])) {
            $data = json_decode($row['data'], true) ?: [];
            if (!empty($data[$spec['upload_field']])) {
                @unlink(__DIR__ . '/../../public/' . ltrim(str_replace(url(''), '', $data[$spec['upload_field']]), '/'));
            }
        }
        $db->prepare('DELETE FROM api_sandbox_records WHERE id = ?')->execute([(int) $row['id']]);
        return true;
    }

    /* ---------- Sandbox-local signup / login / logout (a second, separate token namespace) ---------- */

    function apisbx_signup(PDO $db, int $instanceId, string $name, string $email, string $password, string $role = 'customer'): array
    {
        if ($name === '' || $email === '' || $password === '') return ['ok' => false, 'error' => 'name, email and password are required.'];
        $st = $db->prepare('SELECT id FROM api_sandbox_users WHERE instance_id = ? AND email = ?');
        $st->execute([$instanceId, $email]);
        if ($st->fetch()) return ['ok' => false, 'error' => 'That email is already signed up in this sandbox.'];
        $localSt = $db->prepare('SELECT COALESCE(MAX(local_id), 0) + 1 FROM api_sandbox_users WHERE instance_id = ?');
        $localSt->execute([$instanceId]);
        $localId = (int) $localSt->fetchColumn();
        $db->prepare('INSERT INTO api_sandbox_users (instance_id, local_id, name, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
           ->execute([$instanceId, $localId, $name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
        $userId = (int) $db->lastInsertId();
        $session = apisbx_start_session($db, $instanceId, $userId);
        return ['ok' => true, 'user' => ['id' => $localId, 'name' => $name, 'email' => $email, 'role' => $role], 'token' => $session['token']];
    }

    function apisbx_login(PDO $db, int $instanceId, string $email, string $password): array
    {
        $st = $db->prepare('SELECT * FROM api_sandbox_users WHERE instance_id = ? AND email = ?');
        $st->execute([$instanceId, $email]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u || !password_verify($password, $u['password_hash'])) return ['ok' => false, 'error' => 'Incorrect email or password.'];
        $session = apisbx_start_session($db, $instanceId, (int) $u['id']);
        return ['ok' => true, 'user' => ['id' => (int) $u['local_id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']], 'token' => $session['token']];
    }

    function apisbx_start_session(PDO $db, int $instanceId, int $sandboxUserId): array
    {
        $token = bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO api_sandbox_sessions (instance_id, sandbox_user_id, token, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())')
           ->execute([$instanceId, $sandboxUserId, $token]);
        return ['token' => $token];
    }

    function apisbx_logout(PDO $db, string $sessionToken): bool
    {
        $st = $db->prepare('DELETE FROM api_sandbox_sessions WHERE token = ?');
        $st->execute([$sessionToken]);
        return $st->rowCount() > 0;
    }

    function apisbx_user_by_session(PDO $db, int $instanceId, string $sessionToken): ?array
    {
        $st = $db->prepare('SELECT u.* FROM api_sandbox_sessions s JOIN api_sandbox_users u ON u.id = s.sandbox_user_id WHERE s.instance_id = ? AND s.token = ?');
        $st->execute([$instanceId, $sessionToken]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) return null;
        $db->prepare('UPDATE api_sandbox_sessions SET last_used_at = UTC_TIMESTAMP() WHERE token = ?')->execute([$sessionToken]);
        return ['id' => (int) $u['local_id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']];
    }

    /** Every fake account created in this sandbox (seeded demo accounts + anything the student signed up), for their dashboard. */
    function apisbx_list_users(PDO $db, int $instanceId): array
    {
        $st = $db->prepare('SELECT local_id, name, email, role, created_at FROM api_sandbox_users WHERE instance_id = ? ORDER BY local_id ASC');
        $st->execute([$instanceId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Edits one account's name/email/role from the student's dashboard (not through the public API). */
    function apisbx_update_user(PDO $db, int $instanceId, int $localId, string $name, string $email, string $role): array
    {
        if ($name === '' || $email === '') return ['ok' => false, 'error' => 'Name and email are required.'];
        $dupe = $db->prepare('SELECT id FROM api_sandbox_users WHERE instance_id = ? AND email = ? AND local_id != ?');
        $dupe->execute([$instanceId, $email, $localId]);
        if ($dupe->fetch()) return ['ok' => false, 'error' => 'Another account in this sandbox already uses that email.'];
        $st = $db->prepare('UPDATE api_sandbox_users SET name = ?, email = ?, role = ? WHERE instance_id = ? AND local_id = ?');
        $st->execute([$name, $email, $role !== '' ? $role : 'customer', $instanceId, $localId]);
        return ['ok' => $st->rowCount() > 0];
    }

    /** Deletes one account from the student's dashboard, along with its sessions. */
    function apisbx_delete_user(PDO $db, int $instanceId, int $localId): bool
    {
        $st = $db->prepare('SELECT id FROM api_sandbox_users WHERE instance_id = ? AND local_id = ?');
        $st->execute([$instanceId, $localId]);
        $id = (int) $st->fetchColumn();
        if (!$id) return false;
        $db->prepare('DELETE FROM api_sandbox_sessions WHERE sandbox_user_id = ?')->execute([$id]);
        $db->prepare('DELETE FROM api_sandbox_users WHERE id = ?')->execute([$id]);
        return true;
    }

    /** GET /me: looks a logged-in sandbox user up by their session token alone (no instance bearer needed). */
    function apisbx_profile_by_session_token(PDO $db, string $sessionToken): ?array
    {
        $st = $db->prepare('SELECT u.* FROM api_sandbox_sessions s JOIN api_sandbox_users u ON u.id = s.sandbox_user_id WHERE s.token = ?');
        $st->execute([$sessionToken]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) return null;
        $db->prepare('UPDATE api_sandbox_sessions SET last_used_at = UTC_TIMESTAMP() WHERE token = ?')->execute([$sessionToken]);
        return ['id' => (int) $u['local_id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'], 'created_at' => $u['created_at']];
    }
}
