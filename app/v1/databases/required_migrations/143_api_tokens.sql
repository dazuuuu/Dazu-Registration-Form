-- Token-based auth for the new JSON API (app/v1/api/, public/api/v1/), so a mobile app, React site or
-- Flutter app can sign in without PHP session cookies. ADD ONLY: the existing session-cookie login for the
-- website itself is completely untouched. Only a SHA-256 hash of each token is stored, never the raw token,
-- the same precaution already used for passwords.
CREATE TABLE IF NOT EXISTS api_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    device_name VARCHAR(100) NULL,
    created_at DATETIME NOT NULL,
    last_used_at DATETIME NULL,
    expires_at DATETIME NULL,
    revoked_at DATETIME NULL,
    UNIQUE KEY uq_token_hash (token_hash),
    KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
