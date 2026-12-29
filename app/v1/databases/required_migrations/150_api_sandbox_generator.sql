-- Self-service API Sandbox Generator: a student picks a domain template (Ecommerce, Real Estate,
-- Hotel/Restaurant, LMS, Hospital Management) and gets their own isolated, auto-seeded, auto-expiring
-- (7 days) REST API to build a UI against. Separate from, and unrelated to, the existing api_playground_*/
-- apx_* tables (the older tutor-granted, single shared sandbox) — nothing here touches those or any real
-- student/course/payment data.
CREATE TABLE IF NOT EXISTS api_sandbox_instances (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    template_key VARCHAR(20) NOT NULL,
    token CHAR(64) NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    regenerated_at DATETIME NULL,
    UNIQUE KEY uq_sbx_token (token),
    KEY idx_sbx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_sandbox_records (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    instance_id INT UNSIGNED NOT NULL,
    resource VARCHAR(30) NOT NULL,
    local_id INT UNSIGNED NOT NULL,
    data MEDIUMTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_sbx_record (instance_id, resource, local_id),
    KEY idx_sbx_record_lookup (instance_id, resource)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_sandbox_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    instance_id INT UNSIGNED NOT NULL,
    local_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'customer',
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_sbx_user_email (instance_id, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_sandbox_sessions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    instance_id INT UNSIGNED NOT NULL,
    sandbox_user_id INT UNSIGNED NOT NULL,
    token CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    last_used_at DATETIME NULL,
    UNIQUE KEY uq_sbx_session_token (token),
    KEY idx_sbx_session_user (instance_id, sandbox_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
