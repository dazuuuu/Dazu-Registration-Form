-- Admin Finance PIN: was a single hardcoded 6-digit constant shared by every admin (ADMIN_FINANCE_PIN,
-- never changeable). Replaces it with a per-admin PIN, same shape as the existing tutor wallet PIN
-- (migration 122): each admin sets their own on first visit, 5 wrong tries locks it for 15 minutes, and a
-- superadmin can reset it (deletes the row, so that admin is asked to set a fresh PIN next time).
CREATE TABLE IF NOT EXISTS admin_finance_pins (
    user_id INT NOT NULL PRIMARY KEY,
    pin_hash VARCHAR(255) NOT NULL,
    failed_tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);
