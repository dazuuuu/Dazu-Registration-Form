<?php
// Self-study quizzes/exams counting toward a subject's mark on the transcript (SelfStudySubject.php bridging into SubjectService.php),
// without a second copy of AssignmentAverage::compute(). DAZU_DB_NAME=<scratch db> php app/v1/tests/transcript_selfstudy_test.php
// Needs a scratch database with every migration applied, 145 included. Never run against the live database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!getenv('DAZU_DB_NAME')) { fwrite(STDERR, "Set DAZU_DB_NAME to a scratch database.\n"); exit(2); }
$_SERVER['HTTP_HOST'] = 'localhost';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../models/Connection.php';
require_once __DIR__ . '/../services/SubjectService.php';
require_once __DIR__ . '/../services/SelfStudyTutor.php';
require_once __DIR__ . '/../services/TranscriptService.php';

$db = \Models\Connection::getInstance()->getConnection();
$fails = 0;
function check(string $name, $cond, string $extra = ''): void
{
    global $fails;
    if ($cond) { echo "ok   $name\n"; return; }
    $fails++;
    echo "FAIL $name" . ($extra !== '' ? "  ($extra)" : '') . "\n";
}
function section(string $s): void { echo "\n== $s\n"; }

try { $db->query('SELECT subject_id FROM self_study_courses LIMIT 0'); } catch (Throwable $e) { fwrite(STDERR, "Apply migration 145 first.\n"); exit(2); }

$run = substr(md5((string) microtime(true)), 0, 6);
$pw = password_hash('x', PASSWORD_DEFAULT);
$roles = $db->query('SELECT role_name, id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
$mkuser = function (string $key, string $role) use ($db, $pw, $roles, $run): int {
    $db->prepare("INSERT INTO users (username, email, password_hash, role_id, is_active, email_verified, account_status) VALUES (?, ?, ?, ?, 1, 1, 'active')")->execute(["trss_{$key}_$run", "trss_{$key}_$run@s.test", $pw, $roles[$role]]);
    $i = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO user_profiles (user_id, first_name, last_name) VALUES (?, ?, ?)')->execute([$i, ucfirst($key), 'Tester']);
    return $i;
};
$tUid = $mkuser('tutor', 'tutor');
$db->prepare('INSERT INTO tutors (user_id, is_active) VALUES (?, 1)')->execute([$tUid]);
$tId = (int) $db->lastInsertId();
$owner = ['uid' => $tUid, 'role' => 'tutor', 'tutor_id' => $tId, 'name' => 'Tutor Tester'];

$db->prepare("INSERT INTO courses (title, abbreviation, duration_months, course_fee, is_active, qualification) VALUES (?, ?, 12, 100000, 1, 'diploma')")->execute(['Data Science ' . $run, 'DS' . strtoupper(substr($run, 0, 4))]);
$courseId = (int) $db->lastInsertId();

$mkstudent = function (string $key) use ($db, $mkuser, $run, $courseId, $tId): int {
    $uid = $mkuser($key, 'student');
    $db->prepare("INSERT INTO registrations (registration_no, full_name, email, phone, course_id, study_mode, registration_fee, course_fee, payment_plan, status, user_id, study_location, id_document_path, installment_count, installment_amount, payment_reference)
                  VALUES (?, ?, ?, '0700', ?, 'online', 1000, 100000, 'full', 'approved', ?, 'thika', 'x.pdf', 1, 100000, 'T')")->execute(['S' . $key . $run, 'Stu ' . ucfirst($key), "$key$run@s.test", $courseId, $uid]);
    $db->prepare('INSERT INTO tutor_students (tutor_id, user_id) VALUES (?, ?)')->execute([$tId, $uid]);
    return $uid;
};
$given = $mkstudent('given');       // given the Self-study course
$notGiven = $mkstudent('notgiven'); // never given it

// Two subjects of the same institute course: SJ1 will be linked to the Self-study course, SJ2 stays assignment-only.
$r = subj_create($db, $tId, $tUid, $courseId, ['name' => 'Programming ' . $run, 'monthly_expected' => 1]);
$sj1 = (int) $r['id'];
$r = subj_create($db, $tId, $tUid, $courseId, ['name' => 'Databases ' . $run, 'monthly_expected' => 1]);
$sj2 = (int) $r['id'];

// A published, marked assignment under SJ2, so "assignment-only subjects are unchanged" has something real to compare against.
$db->prepare("INSERT INTO tutor_assignments (tutor_id, course_id, subject_id, title, kind, weight, status, max_score, grading_mode, sort_order, due_at, is_template, audience)
              VALUES (?, ?, ?, 'Assignment 1', 'daily', 1, 'published', 100, 'marks', 1, ?, 0, 'selected')")->execute([$tId, $courseId, $sj2, gmdate('Y-m-d H:i:s', time() - 86400)]);
$asg2 = (int) $db->lastInsertId();
$db->prepare("INSERT INTO tutor_assignment_recipients (assignment_id, student_user_id) VALUES (?, ?)")->execute([$asg2, $given]);
$db->prepare("INSERT INTO tutor_assignment_submissions (assignment_id, student_user_id, status, score, submitted_at, published_at)
              VALUES (?, ?, 'graded', 80, ?, ?)")->execute([$asg2, $given, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);

// The Self-study course: 1 module (1 quiz), + Checkpoint Exam + Final Exam (no subject yet).
$r = sst_save_details($db, $owner, null, ['title' => 'Python Basics ' . $run, 'short_description' => 'd', 'level' => 'beginner', 'checkpoint_minutes' => 45, 'final_minutes' => 60]);
$ssid = (int) $r['id'];
$db->prepare("INSERT INTO self_study_modules (course_id, title, position, created_at) VALUES (?, 'Module 1', 1, NOW())")->execute([$ssid]);
$modId = (int) $db->lastInsertId();
$db->prepare("INSERT INTO self_study_access (course_id, student_id, added_at) VALUES (?, ?, NOW())")->execute([$ssid, $given]);

$mark1 = fn() => subjectMarks($db, $given, $courseId);
$byId = fn(array $rows, int $id) => array_values(array_filter($rows, fn($m) => $m['subject_id'] === $id))[0] ?? null;

section('No subject chosen counts nothing');
$m = $byId($mark1(), $sj1);
check('SJ1 (no Self-study course linked yet) has no quizzes or exams counted', $m && $m['quizzes_total'] === 0 && $m['exams_total'] === 0);

// Link the Self-study course to SJ1.
$db->prepare('UPDATE self_study_courses SET subject_id = ? WHERE id = ?')->execute([$sj1, $ssid]);

section('A not-taken quiz counts as 0, and the subject has 1 quiz + 2 exams total (Checkpoint + Final)');
$m = $byId($mark1(), $sj1);
check('1 module quiz + 2 exams are now counted for SJ1', $m['quizzes_total'] === 1 && $m['exams_total'] === 2, json_encode($m));
check('nothing attempted yet -> mark is 0 (all three count as 0%)', $m['mark'] === 0.0, (string) $m['mark']);
$items = $m['self_study_items'];
check('each one shows "Not taken: 0%"', count(array_filter($items, fn($i) => $i['display'] === 'Not taken: 0%')) === 3);

section('A student without the course gets no zeros from it');
$mOther = $byId(subjectMarks($db, $notGiven, $courseId), $sj1);
check('a student never given the course has nothing counted for SJ1 at all', $mOther === null || ($mOther['quizzes_total'] === 0 && $mOther['exams_total'] === 0), json_encode($mOther));

section('The Knowledge Check is never counted');
$db->prepare("INSERT INTO self_study_attempts (student_id, course_id, kind, module_id, submitted_at, score_percent, status) VALUES (?, ?, 'knowledge_check', NULL, NOW(), 100, 'submitted')")->execute([$given, $ssid]);
$m = $byId($mark1(), $sj1);
check('a Knowledge Check attempt (even a perfect one) changes nothing', $m['quizzes_total'] === 1 && $m['exams_total'] === 2 && $m['mark'] === 0.0, json_encode($m));

section('The best attempt counts (a better retake replaces a worse one)');
$db->prepare("INSERT INTO self_study_attempts (student_id, course_id, kind, module_id, submitted_at, score_percent, status) VALUES (?, ?, 'module_quiz', ?, NOW(), 40, 'submitted')")->execute([$given, $ssid, $modId]);
$db->prepare("INSERT INTO self_study_attempts (student_id, course_id, kind, module_id, submitted_at, score_percent, status) VALUES (?, ?, 'module_quiz', ?, NOW(), 75, 'submitted')")->execute([$given, $ssid, $modId]);
$db->prepare("INSERT INTO self_study_attempts (student_id, course_id, kind, module_id, submitted_at, score_percent, status) VALUES (?, ?, 'module_quiz', ?, NOW(), 55, 'timed_out')")->execute([$given, $ssid, $modId]);
check('sstx_best_percent picks the highest completed attempt (75), not the latest or an in-progress one', sstx_best_percent($db, $given, $ssid, 'module_quiz', $modId) === 75.0);
$db->prepare("INSERT INTO self_study_attempts (student_id, course_id, kind, module_id, submitted_at, score_percent, status) VALUES (?, ?, 'checkpoint_exam', NULL, NOW(), 90, 'submitted')")->execute([$given, $ssid]);
$db->prepare("INSERT INTO self_study_attempts (student_id, course_id, kind, module_id, submitted_at, score_percent, status) VALUES (?, ?, 'final_exam', NULL, NOW(), 60, 'submitted')")->execute([$given, $ssid]);
$m = $byId($mark1(), $sj1);
check('with quiz 75, Checkpoint 90, Final 60 and nothing else on SJ1, the mark is their average: 75', abs($m['mark'] - 75.0) < 0.01, (string) $m['mark']);
check('all three now show as taken, with their percentage', $m['quizzes_marked'] === 1 && $m['exams_marked'] === 2);

section('A subject with only self-study works (SJ1 has no assignments at all)');
check('SJ1 has 0 assignments and 0 monthly projects, only the self-study scores', $m['assignments_total'] === 0 && $m['monthly_total'] === 0 && $m['mark'] !== null);

section('Assignment-only subjects are unchanged (SJ2)');
$m2 = $byId($mark1(), $sj2);
check('SJ2 still has exactly the one assignment, no self-study counted, and the same mark as before this feature (80)', $m2['assignments_marked'] === 1 && $m2['quizzes_total'] === 0 && $m2['exams_total'] === 0 && abs($m2['mark'] - 80.0) < 0.01, json_encode($m2));

section('The transcript detail text lists the self-study counts');
echo subj_counts_text($m) . "\n";
check('subj_counts_text() includes the quiz and exam counts for SJ1', str_contains(subj_counts_text($m), '1 quiz') && str_contains(subj_counts_text($m), '2 exams'));
check('subj_counts_text() says nothing about quizzes/exams for the assignment-only SJ2', !str_contains(subj_counts_text($m2), 'quiz') && !str_contains(subj_counts_text($m2), 'exam'));

section('A released transcript stays locked and keeps the marks it was released with');
$d1 = tr_build($db, $given, $courseId);
check('tr_build() returned a transcript', $d1 !== null);
$sj1Row = array_values(array_filter($d1['rows'], fn($r) => str_contains($r['subject'], 'Programming')))[0] ?? null;
check('the live build shows the Programming subject at 75', $sj1Row && abs($sj1Row['mark'] - 75.0) < 0.01, json_encode($sj1Row));
// Freeze it exactly the way tr_sync() does (INSERT, no UPDATE path), without needing every release-readiness business rule to be true.
$ins = $db->prepare('INSERT INTO transcripts (student_user_id, course_id, registration_id, transcript_no, release_year, release_seq, verify_token, surname, other_names,
                     student_no, course_title, campus, admitted_on, rows_json, average, average_word, recommendation, stamp_path, signature_path, released_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
$ins->execute([$given, $courseId, $d1['registration_id'], 'TR-' . $run, (int) date('Y'), 1, bin2hex(random_bytes(20)), $d1['surname'], $d1['other_names'],
               $d1['student_no'], $d1['course_title'], $d1['campus'], $d1['admitted_on'], json_encode($d1['rows']), $d1['average'], $d1['average_word'], $d1['recommendation'], '', '']);
// Now a new attempt would raise the live mark if it were recalculated...
$db->prepare("INSERT INTO self_study_attempts (student_id, course_id, kind, module_id, submitted_at, score_percent, status) VALUES (?, ?, 'final_exam', NULL, NOW(), 100, 'submitted')")->execute([$given, $ssid]);
$frozen = $db->query("SELECT rows_json, average FROM transcripts WHERE student_user_id = $given AND course_id = $courseId ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$frozenRows = json_decode($frozen['rows_json'], true);
$frozenSj1 = array_values(array_filter($frozenRows, fn($r) => str_contains($r['subject'], 'Programming')))[0] ?? null;
$d2 = tr_build($db, $given, $courseId);
$liveSj1 = array_values(array_filter($d2['rows'], fn($r) => str_contains($r['subject'], 'Programming')))[0] ?? null;
check('the live (unreleased, recalculated) mark moved up after the new attempt', $liveSj1 && $liveSj1['mark'] > $sj1Row['mark'], json_encode($liveSj1));
check('the already-released transcript row is untouched: still 75, not the new higher mark', $frozenSj1 && abs($frozenSj1['mark'] - 75.0) < 0.01, json_encode($frozenSj1));

echo "\n" . ($fails === 0 ? "ALL OK\n" : "$fails FAILURE(S)\n");
exit($fails === 0 ? 0 : 1);
