-- Logs every call a student's API Sandbox instance receives, so the student can see their own request
-- history and basic insights (how many calls, which endpoints, success vs error) on their Sandbox page.
CREATE TABLE IF NOT EXISTS api_sandbox_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    instance_id INT UNSIGNED NOT NULL,
    method VARCHAR(10) NOT NULL,
    path VARCHAR(255) NOT NULL,
    status_code SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_instance_created (instance_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
