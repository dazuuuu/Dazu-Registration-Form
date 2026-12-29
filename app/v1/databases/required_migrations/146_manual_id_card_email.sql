-- Manual ID cards (migration 071) gain an optional email, so the admin can type one in when creating a card by
-- hand — e.g. from the new "Manual entry" button on Tutor IDs — without it needing to come from a real account.
-- ADD ONLY: nullable, no existing row changed, not shown on the printed card (same design as before).
ALTER TABLE manual_id_cards ADD COLUMN email VARCHAR(150) NULL AFTER full_name;
