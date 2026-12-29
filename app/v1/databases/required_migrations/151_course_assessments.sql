-- Proctored course assessments: tutor-built final exams, 30+ questions, 3 attempts, webcam/fullscreen lockdown.
CREATE TABLE IF NOT EXISTS `course_assessments` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `tutor_id` INT NOT NULL,
  `course_id` INT NULL,
  `title` VARCHAR(255) NOT NULL,
  `instructions` TEXT NULL,
  `rules` TEXT NULL,
  `time_limit_minutes` INT NOT NULL DEFAULT 60,
  `max_attempts` INT NOT NULL DEFAULT 3,
  `open_at` DATETIME NULL,
  `close_at` DATETIME NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'draft',
  `shuffle_questions` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ca_tutor` (`tutor_id`),
  KEY `idx_ca_course` (`course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `assessment_questions` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `assessment_id` INT NOT NULL,
  `type` VARCHAR(20) NOT NULL DEFAULT 'mcq',
  `question_text` TEXT NOT NULL,
  `points` DECIMAL(6,2) NOT NULL DEFAULT 1.00,
  `order_no` INT NOT NULL DEFAULT 0,
  `source` VARCHAR(10) NOT NULL DEFAULT 'manual',
  PRIMARY KEY (`id`),
  KEY `idx_aq_assessment` (`assessment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `assessment_options` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `question_id` INT NOT NULL,
  `option_text` TEXT NOT NULL,
  `is_correct` TINYINT(1) NOT NULL DEFAULT 0,
  `order_no` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_ao_question` (`question_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `assessment_attempts` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `assessment_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `attempt_no` INT NOT NULL DEFAULT 1,
  `status` VARCHAR(20) NOT NULL DEFAULT 'in_progress',
  `question_order` TEXT NULL,
  `started_at` DATETIME NOT NULL,
  `ends_at` DATETIME NOT NULL,
  `submitted_at` DATETIME NULL,
  `score` DECIMAL(8,2) NULL,
  `max_score` DECIMAL(8,2) NULL,
  `violation_count` INT NOT NULL DEFAULT 0,
  `camera_ok` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_aa_assessment_user` (`assessment_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `assessment_answers` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `attempt_id` INT NOT NULL,
  `question_id` INT NOT NULL,
  `selected_option_ids` TEXT NULL,
  `answer_text` TEXT NULL,
  `is_correct` TINYINT(1) NULL,
  `points_awarded` DECIMAL(6,2) NULL,
  `graded_by` INT NULL,
  `graded_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_aa_attempt_question` (`attempt_id`, `question_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `assessment_violations` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `attempt_id` INT NOT NULL,
  `event_type` VARCHAR(30) NOT NULL,
  `occurred_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_av_attempt` (`attempt_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `assessment_snapshots` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `attempt_id` INT NOT NULL,
  `captured_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `image_path` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_as_attempt` (`attempt_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `assessment_resets` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `assessment_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `reset_by` INT NOT NULL,
  `reset_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ar_assessment_user` (`assessment_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
