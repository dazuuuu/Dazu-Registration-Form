-- Link a Self-study course to a subject (course_subjects, from the existing assignment subjects feature),
-- so its module quizzes, Checkpoint Exam and Final Exam can count toward that subject's mark on the
-- transcript, the same way assignments and monthly projects already do. ADD ONLY: nullable column, no
-- existing row changed, no other table touched. A course with subject_id NULL (every course today) keeps
-- counting toward nothing, exactly as before this migration.
ALTER TABLE self_study_courses ADD COLUMN subject_id INT UNSIGNED NULL AFTER owner_tutor_id;
ALTER TABLE self_study_courses ADD KEY idx_ssc_subject (subject_id);
