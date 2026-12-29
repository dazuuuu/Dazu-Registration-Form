-- Adds a third, explicit-only qualification bucket: 'short_course' ("Short skills"), for courses that
-- award neither a certificate nor a diploma. Unlike certificate/diploma, it is never derived automatically
-- from duration — an admin must pick it explicitly on the course (same place the Certificate/Diploma
-- toggle already lives). NULL (automatic certificate/diploma-by-duration) keeps working exactly as before.
ALTER TABLE courses MODIFY COLUMN qualification ENUM('certificate','diploma','short_course') DEFAULT NULL;
