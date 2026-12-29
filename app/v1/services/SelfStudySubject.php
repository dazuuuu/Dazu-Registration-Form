<?php
// app/v1/services/SelfStudySubject.php
// Bridges Self-study quiz/exam scores into the existing subject mark (SubjectService.php), without a second
// copy of the averaging maths: this file only BUILDS ROWS shaped exactly like AssignmentAverage::compute()
// expects (the same row shape CapstoneService.php already uses for the capstone), which SubjectService.php
// merges in before it calls the one real average function. Nothing here changes how assignment or monthly
// project marks are calculated, and nothing here touches AssignmentAverage::rowsForStudent() / the overall
// course average: these rows are only ever added to a SUBJECT's own rows, never to the course-wide average.
//
// THE RULES, in one place (asked for exactly this way):
//  1 A Self-study course with no subject_id counts toward nothing — every existing course behaves as before.
//  2 Only a student who was GIVEN the course (self_study_access, not removed) gets rows from it — nobody
//    else gets zeros from a course they were never given.
//  3 Each module quiz, the Checkpoint Exam and the Final Exam is one score; the Knowledge Check never counts.
//  4 The score is the student's BEST completed attempt (status submitted/timed_out) at that quiz/exam — a
//    better retake simply has a higher score_percent, so MAX() already "replaces" a worse earlier attempt.
//  5 Not attempted yet = 0%, counted straight away (not "missing", not excluded) — so the subject mark rises
//    as the student works through the course, exactly as asked.
//  6 Self-study's own pass rules (50% quizzes, 70% exams, tries per week/day, tutor resets) are untouched;
//    the transcript only ever reads the percentage score.
//  7 The same module can be given to students in different courses, so which SUBJECT it counts toward is
//    chosen per student (self_study_access.subject_id), not once for the whole module: a tutor picks the
//    subject when granting the module to each student. self_study_courses.subject_id is only the default
//    offered when granting access — self_study_access.subject_id is what the transcript actually reads,
//    falling back to that module default for any student whose access row has no override of its own.

require_once __DIR__ . '/SelfStudyQuiz.php';

if (!function_exists('sstx_courses_for_subject')) {

    /**
     * Every Self-study course that counts toward this subject for AT LEAST ONE student (the module's own default,
     * or any student's per-access override) — used only for display/counting (see subj_card in SubjectService.php),
     * never for scoring a specific student (that's sstx_subject_rows, which checks the effective subject per student).
     */
    function sstx_courses_for_subject(PDO $db, int $subjectId): array
    {
        try {
            $st = $db->prepare(
                'SELECT DISTINCT c.id FROM self_study_courses c
                 LEFT JOIN self_study_access a ON a.course_id = c.id AND a.removed_at IS NULL
                 WHERE c.archived_at IS NULL AND COALESCE(a.subject_id, c.subject_id) = ?'
            );
            $st->execute([$subjectId]);
            return array_map('intval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'id'));
        } catch (Throwable $e) {
            return []; // migration 145/153 (or 106/104) not run yet: behave as "no self-study rows", nothing else breaks
        }
    }

    /** The student's best completed attempt at one quiz/exam (0 to 100), or null when they have never finished one. */
    function sstx_best_percent(PDO $db, int $studentUserId, int $courseId, string $kind, ?int $moduleId): ?float
    {
        $sql = "SELECT MAX(score_percent) FROM self_study_attempts WHERE student_id = ? AND course_id = ? AND kind = ? AND status IN ('submitted', 'timed_out') AND score_percent IS NOT NULL"
             . ($moduleId !== null ? ' AND module_id = ?' : ' AND module_id IS NULL');
        $st = $db->prepare($sql);
        $st->execute($moduleId !== null ? [$studentUserId, $courseId, $kind, $moduleId] : [$studentUserId, $courseId, $kind]);
        $v = $st->fetchColumn();
        return $v === null || $v === false ? null : (float) $v;
    }

    /**
     * One row per module quiz / Checkpoint Exam / Final Exam of this Self-study course, for one student, shaped
     * for AssignmentAverage::compute(): always "released" (percentage scores only, never a hidden/held mark),
     * score = best attempt or 0 when not yet attempted. The Knowledge Check is never included.
     * @return array<int,array>
     */
    function sstx_course_rows(PDO $db, int $studentUserId, int $courseId, ?int $now = null): array
    {
        $now ??= time();
        $ts = date('Y-m-d H:i:s', $now);
        $title = (string) (ss2_rows($db, 'SELECT title FROM self_study_courses WHERE id = ?', [$courseId])[0]['title'] ?? 'Self-study');
        $rows = [];
        $mk = function (string $kind, ?int $moduleId, string $label) use ($db, $studentUserId, $courseId, $ts, &$rows): void {
            $pct = sstx_best_percent($db, $studentUserId, $courseId, $kind, $moduleId);
            $rows[] = [
                // ids 3,000,000+ so they never collide with a real tutor_assignments.id or the capstone's 1,000,000+ offset
                'id' => 3000000 + $courseId * 1000 + (int) ($moduleId ?? 900 + count($rows)), 'title' => $label,
                'kind' => $kind === 'module_quiz' ? 'ss_quiz' : 'ss_exam', 'weight' => 1.0, 'grading_mode' => 'marks', 'max_score' => 100.0,
                'release_grades_at' => null, 'due' => null, 'sub_status' => 'graded', 'submitted_at' => $ts,
                'score' => $pct ?? 0.0, 'pass_result' => null, 'result_published_at' => $ts, 'is_late' => 0,
                'taken' => $pct !== null,
            ];
        };
        $modules = ss2_rows($db, 'SELECT id, title, position FROM self_study_modules WHERE course_id = ? AND archived_at IS NULL ORDER BY position, id', [$courseId]);
        foreach ($modules as $m) $mk('module_quiz', (int) $m['id'], 'Module quiz: ' . $m['title']);
        $mk('checkpoint_exam', null, $title . ' — Checkpoint Exam');
        $mk('final_exam', null, $title . ' — Final Exam');
        return $rows;
    }

    /**
     * Every Self-study row this student earns for ONE subject. The EFFECTIVE subject for a given student+course is
     * self_study_access.subject_id if the tutor set one for that student, else self_study_courses.subject_id (the
     * module's own default) — so two students on the same module can count it toward two different subjects.
     */
    function sstx_subject_rows(PDO $db, int $studentUserId, int $subjectId, ?int $now = null): array
    {
        try {
            $st = $db->prepare(
                'SELECT a.course_id FROM self_study_access a JOIN self_study_courses c ON c.id = a.course_id
                 WHERE a.student_id = ? AND a.removed_at IS NULL AND c.archived_at IS NULL
                   AND COALESCE(a.subject_id, c.subject_id) = ?'
            );
            $st->execute([$studentUserId, $subjectId]);
            $courseIds = array_map('intval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'course_id'));
        } catch (Throwable $e) {
            return []; // migration 153 not run yet: behave as "no self-study rows", nothing else breaks
        }
        $rows = [];
        foreach ($courseIds as $courseId) $rows = array_merge($rows, sstx_course_rows($db, $studentUserId, $courseId, $now));
        return $rows;
    }
}
