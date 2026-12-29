-- API Playground: real per-user login sessions. Until now, POST /auth/login just handed back the SAME
-- token the tutor had already given the trainee — which looked broken, because logging in as a DIFFERENT
-- sample user returned an identical token. Now logging in creates (or reuses) a genuine session token for
-- THAT sample user, so "create a user, log in as them, then create products/orders as them" behaves like a
-- real API. The original api_playground_tokens token still works everywhere too (it is the trainee's own
-- "API key" into the sandbox) — a session token is tied back to it only so the same waived-access window
-- still applies. ADD ONLY: nothing about the existing token/waiver flow changes.
CREATE TABLE IF NOT EXISTS apx_sessions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    playground_token_id INT UNSIGNED NOT NULL,
    apx_user_id INT UNSIGNED NOT NULL,
    token CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    last_used_at DATETIME NULL,
    UNIQUE KEY uq_apx_session_token (token),
    KEY idx_apx_session_owner (playground_token_id, apx_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
