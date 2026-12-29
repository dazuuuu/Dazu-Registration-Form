-- Lets a branch admin record expenses that already happened (no approval needed to submit, can be several at
-- once); they sit as 'pending' and are excluded from the accounting totals until the superadmin approves them.
-- The superadmin's own entries (via the existing Record expenses / expense tracker pages) stay 'approved'
-- immediately, same as before.
ALTER TABLE expenses
    ADD COLUMN status ENUM('approved','pending','declined') NOT NULL DEFAULT 'approved' AFTER branch,
    ADD COLUMN decided_by INT NULL AFTER created_by,
    ADD COLUMN decided_at DATETIME NULL AFTER decided_by,
    ADD COLUMN decision_note VARCHAR(255) NULL AFTER decided_at,
    ADD KEY idx_exp_status (status);
