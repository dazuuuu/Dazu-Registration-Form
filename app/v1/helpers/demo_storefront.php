<?php
// app/v1/helpers/demo_storefront.php — shared bits for the "NovaTrend" demo storefront (public/students/apis/demo/*):
// a real little e-commerce site that calls the actual API Playground sandbox endpoints (so browsing it is real
// traffic through a student's token — it counts toward an API Exam the same as any Postman/curl call would).

if (!function_exists('demo_call_sandbox')) {
    /** Calls one of our own /api/sandbox endpoints as the given playground token, over real HTTP (so apx_require_token's
     * attempt-counting and exam scoring apply exactly as they would to any other client). Returns the decoded body. */
    function demo_call_sandbox(string $path, string $token, string $method = 'GET', ?array $body = null): array
    {
        $url = course_share_absolute_url(url('api/sandbox' . $path));
        $ch = curl_init($url);
        $headers = ['Authorization: Bearer ' . $token, 'Accept: application/json'];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false, // same-server call, local hostname cert quirks are not a real risk here
        ];
        $method = strtoupper($method);
        if ($method !== 'GET') {
            $opts[CURLOPT_CUSTOMREQUEST] = $method;
            if ($body !== null) {
                $opts[CURLOPT_POSTFIELDS] = json_encode($body);
                $headers[] = 'Content-Type: application/json';
            }
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        curl_close($ch);
        $data = json_decode((string) $raw, true);
        return is_array($data) ? $data : ['success' => false, 'error' => ['message' => 'The sandbox API did not respond.']];
    }

    /** Row 1 of demo_storefront_settings (hero_image, about_image), created by migration 160. */
    function demo_settings(PDO $db): array
    {
        $row = $db->query('SELECT hero_image, about_image FROM demo_storefront_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        return $row ?: ['hero_image' => null, 'about_image' => null];
    }

    /** A stored image path (already a full url() path from upload_image) or null -> an <img> tag, or a placeholder div. */
    function demo_image_tag(?string $path, string $class, string $alt, string $emoji = '🛍️'): string
    {
        $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        if ($path) {
            return '<img src="' . $e($path) . '" alt="' . $e($alt) . '" class="' . $e($class) . '" loading="lazy">';
        }
        return '<div class="' . $e($class) . ' nt-placeholder"><span>' . $emoji . '</span></div>';
    }

    /* ---------------- Accounts (session-based, no API Playground token needed) ---------------- */

    /** The signed-in demo account (admin/seller/customer), or null. Totally separate from api_playground_tokens. */
    function demo_current_user(PDO $db): ?array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $id = (int) ($_SESSION['demo_uid'] ?? 0);
        if (!$id) {
            return null;
        }
        $st = $db->prepare('SELECT id, name, email, role, store_name, status, created_at FROM apx_users WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['status'] !== 'active') {
            unset($_SESSION['demo_uid']);
            return null;
        }
        return $row;
    }

    function demo_login(PDO $db, string $email, string $password): ?array
    {
        $st = $db->prepare('SELECT * FROM apx_users WHERE email = ?');
        $st->execute([trim($email)]);
        $user = $st->fetch(PDO::FETCH_ASSOC);
        if (!$user || $password !== $user['password'] || $user['status'] !== 'active') {
            return null;
        }
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['demo_uid'] = (int) $user['id'];
        return $user;
    }

    /** @return array{ok:bool, user?:array, error?:string} */
    function demo_signup(PDO $db, string $name, string $email, string $password, string $role, ?string $storeName): array
    {
        $name = trim($name);
        $email = trim($email);
        if ($name === '' || $email === '' || $password === '') {
            return ['ok' => false, 'error' => 'Please fill in your name, email and password.'];
        }
        if (!in_array($role, ['customer', 'seller'], true)) {
            $role = 'customer';
        }
        $st = $db->prepare('SELECT id FROM apx_users WHERE email = ?');
        $st->execute([$email]);
        if ($st->fetch()) {
            return ['ok' => false, 'error' => 'An account with that email already exists — try logging in instead.'];
        }
        $db->prepare('INSERT INTO apx_users (name, email, password, role, store_name, status, created_at) VALUES (?, ?, ?, ?, ?, \'active\', UTC_TIMESTAMP())')
           ->execute([$name, $email, $password, $role, $role === 'seller' ? ($storeName ?: null) : null]);
        $id = (int) $db->lastInsertId();
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['demo_uid'] = $id;
        $st = $db->prepare('SELECT id, name, email, role, store_name, status, created_at FROM apx_users WHERE id = ?');
        $st->execute([$id]);
        return ['ok' => true, 'user' => $st->fetch(PDO::FETCH_ASSOC)];
    }

    function demo_logout(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        unset($_SESSION['demo_uid']);
    }

    /* ---------------- Cart (session-based, demo only) ---------------- */

    function demo_cart(): array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['demo_cart']) || !is_array($_SESSION['demo_cart'])) {
            $_SESSION['demo_cart'] = [];
        }
        return $_SESSION['demo_cart'];
    }

    function demo_cart_count(): int
    {
        return array_sum(demo_cart());
    }

    function demo_cart_add(int $productId, int $qty): void
    {
        $cart = demo_cart();
        $cart[$productId] = max(1, ($cart[$productId] ?? 0) + $qty);
        $_SESSION['demo_cart'] = $cart;
    }

    function demo_cart_set(int $productId, int $qty): void
    {
        $cart = demo_cart();
        if ($qty <= 0) {
            unset($cart[$productId]);
        } else {
            $cart[$productId] = $qty;
        }
        $_SESSION['demo_cart'] = $cart;
    }

    function demo_cart_remove(int $productId): void
    {
        $cart = demo_cart();
        unset($cart[$productId]);
        $_SESSION['demo_cart'] = $cart;
    }

    function demo_cart_clear(): void
    {
        $_SESSION['demo_cart'] = [];
    }

    /** Cart lines with product info attached (from the DB directly — just display, not an API call). */
    function demo_cart_lines(PDO $db): array
    {
        $cart = demo_cart();
        if (!$cart) {
            return [];
        }
        $ids = array_map('intval', array_keys($cart));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $db->prepare("SELECT id, name, category, price, stock, image_url FROM apx_products WHERE id IN ({$in})");
        $st->execute($ids);
        $products = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $products[(int) $p['id']] = $p;
        }
        $lines = [];
        foreach ($cart as $pid => $qty) {
            if (!isset($products[(int) $pid])) {
                continue;
            }
            $p = $products[(int) $pid];
            $lines[] = ['product' => $p, 'qty' => (int) $qty, 'line_total' => round((float) $p['price'] * (int) $qty, 2)];
        }
        return $lines;
    }

    function demo_cart_total(PDO $db): float
    {
        $total = 0.0;
        foreach (demo_cart_lines($db) as $line) {
            $total += $line['line_total'];
        }
        return round($total, 2);
    }

    function demo_nav(string $active, string $base, int $cartCount = 0, ?array $user = null): string
    {
        $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $links = ['index' => 'Home', 'about' => 'About Us', 'products' => 'Products'];
        $html = '<div class="nt-promo">Free Shipping Over $50 &nbsp;·&nbsp; Summer Sale Up To 70% Off &nbsp;·&nbsp; Limited Time Flash Deals</div>';
        $html .= '<nav class="nt-nav"><a class="nt-brand" href="' . $base . '/index.php">Nova<span>Trend</span></a><div class="nt-links">';
        foreach ($links as $key => $label) {
            $html .= '<a href="' . $base . '/' . $key . '.php" class="' . ($key === $active ? 'active' : '') . '">' . $label . '</a>';
        }
        if ($user && $user['role'] === 'customer') {
            $html .= '<a href="' . $base . '/orders.php" class="' . ($active === 'orders' ? 'active' : '') . '">Track Orders</a>';
        }
        if ($user && $user['role'] === 'seller') {
            $html .= '<a href="' . $base . '/seller.php" class="' . ($active === 'seller' ? 'active' : '') . '">Seller Dashboard</a>';
        }
        if ($user && $user['role'] === 'admin') {
            $html .= '<a href="' . $base . '/admin.php" class="' . ($active === 'admin' ? 'active' : '') . '">Admin</a>';
        }
        $html .= '</div><div class="nt-icons">';
        if ($user) {
            $html .= '<span class="nt-user-pill" title="' . $e($user['email']) . '">' . $e($user['name']) . ' <small>(' . $e($user['role']) . ')</small></span>';
            $html .= '<form method="POST" action="' . $base . '/account.php" style="display:inline"><input type="hidden" name="action" value="logout">' . csrf_field() . '<button type="submit" class="nt-logout-btn" title="Log out"><i class="fas fa-right-from-bracket"></i></button></form>';
        } else {
            $html .= '<a href="' . $base . '/account.php" title="Sign in"><i class="fas fa-user"></i></a>';
        }
        $html .= '<a href="' . $base . '/cart.php" class="nt-cart-link" title="Cart"><i class="fas fa-shopping-bag"></i>';
        if ($cartCount > 0) {
            $html .= '<span class="nt-cart-count">' . $cartCount . '</span>';
        }
        $html .= '</a></div></nav>';
        return $html;
    }

    function demo_styles(): string
    {
        return <<<CSS
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
        .nt-body{font-family:-apple-system,Segoe UI,Roboto,sans-serif;background:#fff;color:#111827;margin:0}
        .nt-promo{background:#111827;color:#e5e7eb;text-align:center;font-size:12px;padding:8px;letter-spacing:.02em}
        .nt-nav{background:#fff;color:#111827;padding:16px 32px;display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;z-index:10;border-bottom:1px solid #f0f0f0}
        .nt-brand{color:#111827;text-decoration:none;font-weight:800;font-size:22px}
        .nt-brand span{color:#ff5a3c}
        .nt-links a{color:#374151;text-decoration:none;margin-left:22px;font-size:14px;font-weight:600}
        .nt-links a.active,.nt-links a:hover{color:#ff5a3c}
        .nt-icons{color:#374151;font-size:15px;display:flex;align-items:center}
        .nt-icons a{color:#374151;margin-left:18px;cursor:pointer;text-decoration:none;position:relative}
        .nt-cart-count{position:absolute;top:-8px;right:-10px;background:#ff5a3c;color:#fff;font-size:10px;font-weight:700;border-radius:999px;padding:1px 5px;line-height:1.4}
        .nt-user-pill{font-size:12px;color:#374151;margin-left:18px;white-space:nowrap}
        .nt-user-pill small{color:#9ca3af}
        .nt-logout-btn{background:none;border:none;color:#374151;margin-left:8px;cursor:pointer;font-size:15px;padding:0}
        .nt-logout-btn:hover{color:#ff5a3c}
        .nt-auth-grid{display:grid;grid-template-columns:1fr 1fr;gap:30px;max-width:900px;margin:0 auto}
        .nt-auth-card{border:1px solid #ececec;border-radius:14px;padding:26px}
        .nt-auth-card h3{font-size:18px;margin-bottom:16px}
        .nt-role-toggle{display:flex;gap:10px;margin-bottom:14px}
        .nt-role-toggle label{flex:1;border:1px solid #d1d5db;border-radius:8px;padding:8px;text-align:center;cursor:pointer;font-size:13px;font-weight:600}
        @media(max-width:700px){.nt-auth-grid{grid-template-columns:1fr}}
        .nt-hero{background:#f8f8f8;padding:70px 32px;display:grid;grid-template-columns:1fr 1fr;gap:40px;align-items:center;max-width:1200px;margin:0 auto}
        .nt-hero-copy .eyebrow{color:#ff5a3c;font-weight:700;font-size:13px;letter-spacing:.08em;text-transform:uppercase}
        .nt-hero-copy h1{font-size:46px;line-height:1.15;margin:10px 0}
        .nt-hero-copy p{opacity:.7;font-size:16px;max-width:460px;margin:0 0 26px}
        .nt-btn{display:inline-block;background:#111827;color:#fff;text-decoration:none;padding:13px 28px;border-radius:8px;font-weight:700;font-size:14px;margin-right:10px;border:1px solid #111827;cursor:pointer}
        .nt-btn.alt{background:#fff;color:#111827;border:1px solid #d1d5db}
        .nt-hero-img{border-radius:18px;overflow:hidden;background:linear-gradient(135deg,#fce7e2,#fef3f0);min-height:360px;display:flex;align-items:center;justify-content:center}
        .nt-hero-img img{width:100%;height:100%;object-fit:cover;display:block}
        .nt-trust{display:flex;flex-wrap:wrap;justify-content:center;gap:46px;padding:34px 20px;border-bottom:1px solid #f0f0f0;max-width:1200px;margin:0 auto}
        .nt-trust div{text-align:center;font-size:12px;color:#6b7280;max-width:150px}
        .nt-trust i{font-size:22px;color:#111827;display:block;margin-bottom:8px}
        .nt-main{max-width:1200px;margin:0 auto;padding:50px 20px}
        .nt-section h2{font-size:24px;margin-bottom:4px}
        .nt-section .sub{color:#9ca3af;font-size:13px;margin-bottom:24px}
        .nt-cats{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:18px}
        .nt-cat{text-align:center}
        .nt-cat .thumb,.nt-cat .nt-placeholder{height:110px;border-radius:50%;overflow:hidden;margin:0 auto 10px}
        .nt-cat img{width:100%;height:100%;object-fit:cover;border-radius:50%}
        .nt-cat .name{font-size:13px;font-weight:700}
        .nt-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:22px}
        .nt-card{background:#fff;border:1px solid #ececec;border-radius:14px;overflow:hidden;transition:.15s;position:relative}
        .nt-card:hover{transform:translateY(-3px);box-shadow:0 10px 24px rgba(0,0,0,.08)}
        .nt-card .thumb,.nt-card .nt-placeholder{height:170px;width:100%;background:linear-gradient(135deg,#fce7e2,#fef3f0);display:flex;align-items:center;justify-content:center;font-size:32px;overflow:hidden}
        .nt-card img.thumb{object-fit:cover}
        .nt-card .info{padding:14px}
        .nt-card .name{font-weight:700;font-size:14px;margin-bottom:4px}
        .nt-card .cat{font-size:12px;color:#9ca3af;margin-bottom:6px}
        .nt-card .price{color:#ff5a3c;font-weight:800}
        .nt-card .stock{font-size:11px;color:#16a34a;margin-top:4px}
        .nt-card-link{cursor:pointer}
        .nt-add-form{padding:0 14px 14px}
        .nt-add-form button{width:100%;background:#111827;color:#fff;border:none;border-radius:8px;padding:8px;font-size:12px;font-weight:700;cursor:pointer}
        .nt-add-form button:hover{background:#ff5a3c}
        .nt-detail{display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:14px}
        .nt-gallery-main{border-radius:16px;overflow:hidden;background:linear-gradient(135deg,#fce7e2,#fef3f0);min-height:360px;display:flex;align-items:center;justify-content:center}
        .nt-gallery-main-img{width:100%;height:360px;object-fit:cover;display:block}
        .nt-gallery-main .nt-placeholder{height:360px;width:100%;font-size:60px}
        .nt-gallery-thumbs{display:flex;gap:10px;margin-top:12px}
        .nt-gallery-thumb{width:64px;height:64px;object-fit:cover;border-radius:10px;cursor:pointer;border:2px solid transparent;opacity:.7}
        .nt-gallery-thumb.active,.nt-gallery-thumb:hover{border-color:#ff5a3c;opacity:1}
        @media(max-width:800px){.nt-detail{grid-template-columns:1fr}}
        .nt-banner{background:linear-gradient(120deg,#ff5a3c,#ff8b6e);color:#fff;border-radius:18px;padding:40px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;margin-top:10px}
        .nt-banner h3{margin:0 0 6px;font-size:24px}
        .nt-banner p{margin:0;opacity:.9}
        .nt-badge{position:fixed;bottom:18px;right:18px;background:#111827;color:#fff;padding:10px 16px;border-radius:999px;font-size:12px;box-shadow:0 6px 18px rgba(0,0,0,.25);z-index:20;text-decoration:none}
        .nt-badge strong{color:#ff5a3c}
        .nt-about-grid{display:grid;grid-template-columns:1fr 1fr;gap:30px;align-items:center}
        .nt-about-grid p{line-height:1.7;color:#374151}
        .nt-about-grid .nt-hero-img{min-height:260px}
        .nt-footer{background:#111827;color:#9ca3af;text-align:center;padding:26px;font-size:12px;margin-top:40px}
        .nt-cart-table{width:100%;border-collapse:collapse}
        .nt-cart-table td{padding:14px 10px;border-bottom:1px solid #f0f0f0;vertical-align:middle}
        .nt-cart-table img,.nt-cart-table .nt-placeholder{width:60px;height:60px;object-fit:cover;border-radius:10px}
        .nt-qty-input{width:56px;padding:6px;border:1px solid #d1d5db;border-radius:6px;text-align:center}
        .nt-summary{background:#f8f8f8;border-radius:14px;padding:24px;max-width:360px;margin-left:auto}
        .nt-summary .row{display:flex;justify-content:space-between;margin-bottom:10px;font-size:14px}
        .nt-summary .total{font-weight:800;font-size:18px;border-top:1px solid #e5e7eb;padding-top:10px;margin-top:10px}
        .nt-form-group{margin-bottom:14px}
        .nt-form-group label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
        .nt-form-group input,.nt-form-group select{width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;font-size:14px}
        .nt-pay-methods{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px}
        .nt-pay-methods label{border:1px solid #d1d5db;border-radius:8px;padding:10px 16px;cursor:pointer;font-size:13px;font-weight:600}
        .nt-pay-methods input{margin-right:6px}
        .nt-exam-stat{background:#f8f8f8;border-radius:14px;padding:20px;text-align:center}
        .nt-exam-stat .num{font-size:30px;font-weight:800;color:#ff5a3c}
        .nt-exam-stat .label{font-size:12px;color:#6b7280;margin-top:4px}
        @media(max-width:800px){.nt-hero,.nt-about-grid{grid-template-columns:1fr}.nt-hero-img{min-height:220px}}
        </style>
        CSS;
    }
}
