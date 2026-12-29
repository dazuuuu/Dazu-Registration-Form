-- API Exams: turns an API Playground access grant into a graded, limited-attempt exam. A tutor waives access
-- as usual (System Update 148/149) but also switches "exam mode" on with a connection limit; every request
-- the student makes through their token (apx_require_token) then counts against that limit and earns points
-- scaled by how much data it sent + received, until the limit is hit and the token locks and reports the score.
ALTER TABLE api_playground_tokens
    ADD COLUMN exam_mode TINYINT(1) NOT NULL DEFAULT 0 AFTER waived_until,
    ADD COLUMN max_attempts INT UNSIGNED NULL AFTER exam_mode,
    ADD COLUMN attempts_used INT UNSIGNED NOT NULL DEFAULT 0 AFTER max_attempts,
    ADD COLUMN exam_score INT UNSIGNED NOT NULL DEFAULT 0 AFTER attempts_used,
    ADD COLUMN exam_closed_at DATETIME NULL AFTER exam_score;

CREATE TABLE IF NOT EXISTS api_playground_exam_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_id INT UNSIGNED NOT NULL,
    method VARCHAR(10) NOT NULL,
    path VARCHAR(255) NOT NULL,
    status_code SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    points_awarded INT UNSIGNED NOT NULL DEFAULT 0,
    bytes_sent INT UNSIGNED NOT NULL DEFAULT 0,
    bytes_received INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    KEY idx_token_created (token_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
