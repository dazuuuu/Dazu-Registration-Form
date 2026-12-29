-- Booking fee / registration fee is a separate, one-time charge and must never be counted as, or
-- deducted from, a student's course fee balance — for any study mode. Previously, online-mode
-- bookings recorded the booking fee as a plain course-fee payment, which silently reduced the
-- course fee balance. This adds a category so course-fee totals can exclude registration-fee rows,
-- then re-tags the existing booking-fee payments created that way so already-booked students are
-- corrected too.
ALTER TABLE payments ADD COLUMN category VARCHAR(20) NOT NULL DEFAULT 'course_fee' AFTER amount;

UPDATE payments p
JOIN enrolment_bookings b
     ON b.fee_applied_registration_id = p.registration_id
    AND b.fee_kind = 'course_fee_credit'
    AND b.payment_amount = p.amount
SET p.category = 'registration_fee'
WHERE p.notes LIKE 'Payment towards course fees from booking %'
   OR p.notes = 'Initial registration payment';
