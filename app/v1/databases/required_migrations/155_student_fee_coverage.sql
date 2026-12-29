-- Amount-based fee coverage for monthly-plan students: instead of locking purely on due dates, a
-- monthly-plan student's portal is now kept unlocked as long as total approved payments cover enough
-- months at their rate (20,000/month by default, 30,000/month for "special" students). Full/3-month
-- plan students are unaffected and keep their existing date-based behavior.
ALTER TABLE registrations ADD COLUMN is_special_student TINYINT(1) NOT NULL DEFAULT 0 AFTER payment_plan;
ALTER TABLE registrations ADD COLUMN fee_coverage_locked_reason VARCHAR(20) NULL AFTER portal_locked_at;
