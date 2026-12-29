-- Adds per-assessment audience targeting (all my students / one course / hand-picked students) and a
-- configurable pass mark, on top of migration 151 (course_assessments already exists on this database).
-- ADD ONLY: audience defaults to 'all' (today's only behavior) and pass_percent defaults to 70, so every
-- existing assessment keeps working exactly as before.
ALTER TABLE course_assessments ADD COLUMN audience VARCHAR(10) NOT NULL DEFAULT 'all';
ALTER TABLE course_assessments ADD COLUMN pass_percent DECIMAL(5,2) NOT NULL DEFAULT 70.00;

CREATE TABLE IF NOT EXISTS `assessment_targets` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `assessment_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_at_assessment_user` (`assessment_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
