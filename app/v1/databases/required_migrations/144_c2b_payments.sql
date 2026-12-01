-- Automatic school-fee reconciliation via M-Pesa C2B (Paybill 4329721, account number = the student's
-- registration number). ADD ONLY: the existing `payments` table and its approve/reject flow are untouched —
-- a matched C2B payment is just inserted there the same way an admin's manual "record a payment" already is
-- (PaymentModel::recordManual), so every existing balance/receipt/statement calculation keeps working as-is.
-- This table is only the raw webhook log + the match outcome, for audit and for admin to resolve by hand
-- whenever a payment's account number doesn't match any student (the manual-code form stays as a fallback).
CREATE TABLE IF NOT EXISTS c2b_transactions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    trans_id VARCHAR(30) NOT NULL,
    trans_time VARCHAR(20) NULL,
    trans_amount DECIMAL(12,2) NOT NULL,
    business_short_code VARCHAR(20) NULL,
    bill_ref_number VARCHAR(100) NULL,
    msisdn VARCHAR(20) NULL,
    payer_name VARCHAR(150) NULL,
    registration_id INT NULL,
    payment_id INT NULL,
    status ENUM('matched','unmatched') NOT NULL DEFAULT 'unmatched',
    raw_payload TEXT NULL,
    created_at DATETIME NOT NULL,
    resolved_at DATETIME NULL,
    resolved_by INT NULL,
    UNIQUE KEY uq_trans_id (trans_id),
    KEY idx_status (status),
    KEY idx_reg (registration_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
