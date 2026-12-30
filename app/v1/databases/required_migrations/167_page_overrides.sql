-- Simple Page Editor: one row per overridden field on a real public page.
CREATE TABLE IF NOT EXISTS page_overrides (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    page_slug VARCHAR(100) NOT NULL,
    field_key VARCHAR(100) NOT NULL,
    value LONGTEXT NULL,
    updated_by INT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_page_field (page_slug, field_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
