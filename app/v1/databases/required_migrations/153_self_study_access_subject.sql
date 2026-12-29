-- The same self-study module can be given to students enrolled in different courses, so which subject it
-- counts toward on the transcript must be chosen PER STUDENT, not once for the whole module. This adds a
-- nullable override on each student's access row; self_study_courses.subject_id (migration 145) stays as the
-- module's own default, used whenever a student's access row has no override of its own.
-- ADD ONLY: nullable column, defaults to NULL (= "use the module's default subject"), so every existing
-- self_study_access row keeps behaving exactly as it did before this migration.
ALTER TABLE self_study_access ADD COLUMN subject_id INT UNSIGNED NULL AFTER student_id;
