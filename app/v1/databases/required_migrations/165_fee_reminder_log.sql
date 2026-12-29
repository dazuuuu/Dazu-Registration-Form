-- Dedupe log for the monthly "pending school fees" SMS reminder (app/v1/tools/monthly_fee_reminders.php,
-- run by cron on the 20th of every month): one row per registration per month it was reminded, so a second
-- run the same day (or a cron that fires twice) never sends the same student two reminders.
CREATE TABLE fee_reminder_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    reminder_month CHAR(7) NOT NULL,
    sent_at DATETIME NOT NULL,
    UNIQUE KEY uq_fee_reminder (registration_id, reminder_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
