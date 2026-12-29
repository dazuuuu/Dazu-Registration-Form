<?php
// app/v1/services/ApiPlaygroundService.php — API Playground: a training sandbox so tutors can teach students
// what a REST API is (GET/POST/PATCH/DELETE, Authorization: Bearer tokens) against safe, fake, bulk sample data
// (Auth, Users, Inventory, Orders, Payments). Nothing here reads or writes real student/course/payment data.
require_once __DIR__ . '/../helpers/tutor_active.php';

if (!function_exists('apx_installed')) {

    function apx_installed(PDO $db): bool
    {
        try { $db->query('SELECT token, waived_until FROM api_playground_tokens LIMIT 0'); $db->query('SELECT id FROM apx_users LIMIT 0'); return true; }
        catch (Throwable $e) { return false; }
    }

    function apx_sessions_installed(PDO $db): bool
    {
        try { $db->query('SELECT token FROM apx_sessions LIMIT 0'); return true; } catch (Throwable $e) { return false; }
    }

    /** The documentation shown to the trainee: one entry per module, each with its endpoints. Pure, no database. */
    function apx_modules(): array
    {
        $crud = fn(string $path, string $label) => [
            ['method' => 'GET', 'path' => $path . '/index.php', 'desc' => 'List every ' . $label . ' (sample data, dozens of rows).', 'body' => null],
            ['method' => 'GET', 'path' => $path . '/show.php?id=1', 'desc' => 'Get one ' . $label . ' by id.', 'body' => null],
            ['method' => 'POST', 'path' => $path . '/index.php', 'desc' => 'Create a new ' . $label . '.', 'body' => true],
            ['method' => 'PATCH', 'path' => $path . '/show.php?id=1', 'desc' => 'Change one or more fields of a ' . $label . '.', 'body' => true],
            ['method' => 'DELETE', 'path' => $path . '/show.php?id=1', 'desc' => 'Delete a ' . $label . '.', 'body' => null],
        ];
        return [
            'auth' => [
                'label' => 'Authentication & Authorization', 'icon' => 'fa-key',
                'intro' => 'Authentication = proving who you are (logging in). Authorization = what you are then allowed to do. Two ways to get a working token here: create a sample user (User Management) — the response includes a fresh token for that user straight away — or log in as a sample user that already exists, which returns a token too. Either way, you still need your OWN API Playground token (the one your tutor gave you) in the Authorization header to call /auth/login at all — that is the "you are allowed to use this sandbox" check; the new token you get back is "who you are acting as" inside it.',
                'endpoints' => [
                    ['method' => 'POST', 'path' => '/auth/login.php', 'desc' => 'Log in with a sample user\'s email + password. Returns a working bearer token for that user — use it for every call you make "as" them afterwards.', 'body' => true],
                    ['method' => 'GET', 'path' => '/auth/me.php', 'desc' => 'Who am I? With a sample-user token, returns that user; with your own token, returns your own identity.', 'body' => null],
                ],
            ],
            'users' => ['label' => 'User Management', 'icon' => 'fa-users', 'intro' => 'A classic "user directory" API: list, read, create, update and delete user records. Creating one also hands you back a bearer token for that user — copy it and use it as the Authorization header for your next calls, to act as them. Three explicit endpoints below create a specific account type directly (admin, customer, or a NovaTrend store owner/seller) instead of passing a free-text "role".', 'endpoints' => array_merge(
                [
                    ['method' => 'POST', 'path' => '/users/create.php', 'desc' => 'Create a new user — same as POST /users/index.php, just a clearer name. Returns a bearer token for the new user.', 'body' => true],
                    ['method' => 'POST', 'path' => '/users/create-admin.php', 'desc' => 'Create an admin account. Body: {"name": required, "email": required, "password": required}. Role is always forced to "admin" — sending a role field has no effect.', 'body' => true],
                    ['method' => 'POST', 'path' => '/users/create-customer.php', 'desc' => 'Create a customer (shopper) account. Body: {"name": required, "email": required, "password": required}. Role is always forced to "customer" — sending a role field has no effect.', 'body' => true],
                    ['method' => 'POST', 'path' => '/users/create-seller.php', 'desc' => 'Create a store owner / seller account — the people listing products. Body: {"name": required, "email": required, "password": required, "store_name": optional}. Role is always forced to "seller".', 'body' => true],
                ],
                $crud('/users', 'user')
            )],
            'inventory' => ['label' => 'Inventory Management', 'icon' => 'fa-boxes-stacked', 'intro' => 'Products in a warehouse: name, category, price and how many are in stock.', 'endpoints' => $crud('/inventory', 'product')],
            'orders' => ['label' => 'Orders & Shopping', 'icon' => 'fa-cart-shopping', 'intro' => 'A customer order for a product and quantity, with a status (pending, shipped, delivered, cancelled).', 'endpoints' => $crud('/orders', 'order')],
            'payments' => ['label' => 'Payments', 'icon' => 'fa-credit-card', 'intro' => 'A payment made against an order: amount, method, status and a reference number.', 'endpoints' => $crud('/payments', 'payment')],
        ];
    }

    /** Explains the HTTP verbs in plain language, for the top of the docs page. */
    function apx_verbs(): array
    {
        return [
            ['GET', 'Read / fetch data. Never changes anything on the server. "FETCH" is just the name of the JavaScript function (fetch()) you use to make any of these calls from a browser — it is not its own HTTP method.'],
            ['POST', 'Create something new (e.g. add a new user, place a new order).'],
            ['PATCH', 'Change only the fields you send, on something that already exists (e.g. update a product\'s price without touching anything else).'],
            ['PUT', 'Replace the whole record (not used in this sandbox — PATCH is used instead, since you usually only change a few fields).'],
            ['DELETE', 'Remove something permanently.'],
        ];
    }

    /** One token per account (student or tutor), reused every time — never regenerated unless the office asks for it. */
    function apx_issue_token(PDO $db, int $userId, string $role, ?int $createdBy = null): array
    {
        $st = $db->prepare('SELECT * FROM api_playground_tokens WHERE user_id = ?');
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
        $token = bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO api_playground_tokens (user_id, role, token, created_by, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())')
           ->execute([$userId, $role, $token, $createdBy]);
        $st->execute([$userId]);
        return $st->fetch(PDO::FETCH_ASSOC);
    }

    /** The tutor "waives" the access window for however long is needed, regardless of any real fee status — this is a training sandbox, not the real portal. Also turns exam mode off, so a plain waive always starts clean. */
    function apx_waive(PDO $db, int $userId, int $minutes): array
    {
        $minutes = max(1, min(10080, $minutes)); // up to 7 days
        $db->prepare("UPDATE api_playground_tokens SET waived_until = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE), exam_mode = 0, max_attempts = NULL, attempts_used = 0, exam_score = 0, exam_closed_at = NULL WHERE user_id = ?")->execute([$minutes, $userId]);
        $st = $db->prepare('SELECT * FROM api_playground_tokens WHERE user_id = ?');
        $st->execute([$userId]);
        return $st->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * An "API Exam": same waived-access window as apx_waive(), but every request the student makes through
     * their token now counts against $maxAttempts and earns points (apx_require_token / ApiSandboxBoot.php do
     * the counting). Once attempts run out — or the window ends — the token locks and apx_require_token starts
     * reporting the final score instead of serving requests.
     */
    function apx_waive_exam(PDO $db, int $userId, int $minutes, int $maxAttempts): array
    {
        $minutes = max(1, min(10080, $minutes));
        $maxAttempts = max(1, min(500, $maxAttempts));
        $db->prepare("UPDATE api_playground_tokens SET waived_until = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE), exam_mode = 1, max_attempts = ?, attempts_used = 0, exam_score = 0, exam_closed_at = NULL WHERE user_id = ?")
           ->execute([$minutes, $maxAttempts, $userId]);
        $st = $db->prepare('SELECT * FROM api_playground_tokens WHERE user_id = ?');
        $st->execute([$userId]);
        return $st->fetch(PDO::FETCH_ASSOC);
    }

    /** Revoke access (or end an exam early) right now, regardless of the waived window. */
    function apx_revoke(PDO $db, int $userId): void
    {
        $db->prepare("UPDATE api_playground_tokens SET waived_until = NULL, exam_closed_at = UTC_TIMESTAMP() WHERE user_id = ?")->execute([$userId]);
    }

    /**
     * Give one or more students a fresh time window — reopens a closed/expired exam and restarts the countdown,
     * without touching their score or attempts-so-far (those keep counting across resets, same connection log).
     */
    function apx_reset_timer(PDO $db, array $userIds, int $minutes): int
    {
        $minutes = max(1, min(10080, $minutes));
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$ids) return 0;
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $db->prepare("UPDATE api_playground_tokens SET waived_until = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE), exam_closed_at = NULL WHERE user_id IN ($in)");
        $st->execute(array_merge([$minutes], $ids));
        return $st->rowCount();
    }

    /**
     * Regenerate a student's bearer token — their old one stops working immediately (anyone who had it, e.g. shared
     * by mistake, loses access), and they get a brand new one. Also fully resets exam/access state, so this
     * doubles as a clean "start over" if the student got themselves stuck or their token leaked.
     */
    function apx_reset_token(PDO $db, int $userId): array
    {
        $newToken = bin2hex(random_bytes(32));
        $db->prepare("UPDATE api_playground_tokens SET token = ?, waived_until = NULL, exam_mode = 0, max_attempts = NULL, attempts_used = 0, exam_score = 0, exam_closed_at = NULL WHERE user_id = ?")
           ->execute([$newToken, $userId]);
        $st = $db->prepare('SELECT * FROM api_playground_tokens WHERE user_id = ?');
        $st->execute([$userId]);
        return $st->fetch(PDO::FETCH_ASSOC);
    }

    function apx_token_row(PDO $db, int $userId): ?array
    {
        $st = $db->prepare('SELECT * FROM api_playground_tokens WHERE user_id = ?');
        $st->execute([$userId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Auth for the sandbox API itself: the Authorization: Bearer <token> header, checked against api_playground_tokens. */
    function apx_auth_by_token(PDO $db, string $token): ?array
    {
        $st = $db->prepare('SELECT * FROM api_playground_tokens WHERE token = ?');
        $st->execute([$token]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $db->prepare('UPDATE api_playground_tokens SET last_used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int) $row['id']]);
        return $row;
    }

    /**
     * Creates a sample user, logs in as them, or creates a brand new sample user — any of these give you a
     * real, working bearer token for THAT sample user (not the same token every time), tied back to whoever
     * called it so the waived access window still applies. One session per (caller, sample user) pair, reused.
     */
    function apx_create_session(PDO $db, int $playgroundTokenId, int $apxUserId): array
    {
        if (!apx_sessions_installed($db)) return ['token' => null]; // migration 149 not run yet: callers just skip offering a token
        $st = $db->prepare('SELECT * FROM apx_sessions WHERE playground_token_id = ? AND apx_user_id = ?');
        $st->execute([$playgroundTokenId, $apxUserId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
        $token = bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO apx_sessions (playground_token_id, apx_user_id, token, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())')
           ->execute([$playgroundTokenId, $apxUserId, $token]);
        $st->execute([$playgroundTokenId, $apxUserId]);
        return $st->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * The one place every sandbox endpoint authenticates a request: accepts EITHER your own API Playground
     * token, OR a sample-user session token you got back from creating/logging in as a sample user. Either
     * way, access still depends on the same waived window (a session's window is its owner's window).
     * Returns null when the token is not recognized at all; otherwise an array with:
     *   'playground' => the api_playground_tokens row whose waived_until governs this request
     *   'apx_user'    => the sample apx_users row this request is acting as, or null (acting as yourself)
     */
    function apx_authenticate(PDO $db, string $token): ?array
    {
        if ($row = apx_auth_by_token($db, $token)) return ['playground' => $row, 'apx_user' => null];
        if (!apx_sessions_installed($db)) return null;
        $st = $db->prepare('SELECT s.*, u.id AS uid, u.name, u.email, u.role AS urole, u.status FROM apx_sessions s JOIN apx_users u ON u.id = s.apx_user_id WHERE s.token = ?');
        $st->execute([$token]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $db->prepare('UPDATE apx_sessions SET last_used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int) $row['id']]);
        $pg = $db->prepare('SELECT * FROM api_playground_tokens WHERE id = ?');
        $pg->execute([(int) $row['playground_token_id']]);
        $pgRow = $pg->fetch(PDO::FETCH_ASSOC);
        if (!$pgRow) return null; // the owning account's token was removed
        return ['playground' => $pgRow, 'apx_user' => ['id' => (int) $row['uid'], 'name' => $row['name'], 'email' => $row['email'], 'role' => $row['urole'], 'status' => $row['status']]];
    }

    /** Fills the sandbox with a lot of sample data, once. Safe to call every time — only inserts when empty. */
    function apx_seed_if_empty(PDO $db): void
    {
        if ((int) $db->query('SELECT COUNT(*) FROM apx_users')->fetchColumn() > 0) return;
        $first = ['James', 'Mary', 'Brian', 'Faith', 'Kevin', 'Grace', 'Peter', 'Ann', 'David', 'Joy', 'Samuel', 'Lucy', 'Daniel', 'Esther', 'Moses', 'Ruth', 'Felix', 'Nancy', 'Eric', 'Sarah'];
        $last = ['Mwangi', 'Otieno', 'Wanjiru', 'Kiptoo', 'Achieng', 'Njoroge', 'Kamau', 'Akinyi', 'Mutua', 'Chebet', 'Omondi', 'Wambui', 'Kipchoge', 'Nyambura', 'Barasa'];
        $roles = ['customer', 'staff', 'manager', 'admin'];
        $ins = $db->prepare('INSERT INTO apx_users (name, email, role, status, created_at) VALUES (?, ?, ?, ?, ?)');
        for ($i = 1; $i <= 160; $i++) {
            $n = $first[array_rand($first)] . ' ' . $last[array_rand($last)];
            $ins->execute([$n, strtolower(str_replace(' ', '.', $n)) . $i . '@example.test', $roles[array_rand($roles)], $i % 11 === 0 ? 'inactive' : 'active', gmdate('Y-m-d H:i:s', time() - random_int(0, 180 * 86400))]);
        }
        $cats = ['Laptops', 'Phones', 'Accessories', 'Audio', 'Networking', 'Storage', 'Monitors', 'Peripherals'];
        $names = ['Pro', 'Air', 'Lite', 'Max', 'Mini', 'Studio', 'Edge', 'Core', 'Flex', 'Go'];
        $insP = $db->prepare('INSERT INTO apx_products (sku, name, category, price, stock, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        for ($i = 1; $i <= 120; $i++) {
            $cat = $cats[array_rand($cats)];
            $insP->execute(['SKU-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT), $cat . ' ' . $names[array_rand($names)] . ' ' . random_int(10, 99), $cat, random_int(500, 150000) / 100, random_int(0, 500), gmdate('Y-m-d H:i:s', time() - random_int(0, 365 * 86400))]);
        }
        $statuses = ['pending', 'shipped', 'delivered', 'cancelled'];
        $insO = $db->prepare('INSERT INTO apx_orders (customer_name, product_id, quantity, status, total, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        $orderIds = [];
        for ($i = 1; $i <= 200; $i++) {
            $pid = random_int(1, 120); $qty = random_int(1, 5);
            $price = $db->query("SELECT price FROM apx_products WHERE id = $pid")->fetchColumn() ?: 10;
            $insO->execute([$first[array_rand($first)] . ' ' . $last[array_rand($last)], $pid, $qty, $statuses[array_rand($statuses)], round($price * $qty, 2), gmdate('Y-m-d H:i:s', time() - random_int(0, 200 * 86400))]);
            $orderIds[] = (int) $db->lastInsertId();
        }
        $methods = ['mpesa', 'card', 'bank_transfer', 'cash'];
        $pstatuses = ['pending', 'confirmed', 'failed', 'refunded'];
        $insPay = $db->prepare('INSERT INTO apx_payments (order_id, amount, method, status, reference, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($orderIds as $oid) {
            if (random_int(0, 100) < 8) continue; // a few orders have no payment yet, on purpose
            $total = $db->query("SELECT total FROM apx_orders WHERE id = $oid")->fetchColumn() ?: 10;
            $insPay->execute([$oid, $total, $methods[array_rand($methods)], $pstatuses[array_rand($pstatuses)], 'PMT-' . strtoupper(bin2hex(random_bytes(4))), gmdate('Y-m-d H:i:s', time() - random_int(0, 199 * 86400))]);
        }
    }
}
