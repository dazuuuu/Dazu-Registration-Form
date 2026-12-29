<?php
// app/v1/services/AssessmentService.php — proctored course assessments: tutor-built exams (30+ questions,
// mcq/multi_select/short_answer), timed with server-side auto-submit, capped attempts with tutor reset,
// webcam snapshots + violation (fullscreen/tab/right-click) logging. Procedural, asm_* prefix, mirrors
// SelfStudyQuiz.php's style (ends_at countdown, shuffle-by-index, function_exists guards).

const ASM_DEFAULT_RULES = "Make sure your background is clear and quiet.\nStay visible in the camera frame for the whole assessment.\nNo other person may be in the room.\nNo phones, books, or other devices.\nDo not switch tabs, minimize, or exit fullscreen — you get 3 warnings before the system submits automatically.";

if (!function_exists('asm_installed')) {
    function asm_installed(PDO $db): bool
    {
        try {
            $db->query("SELECT 1 FROM course_assessments LIMIT 1");
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('asm_now')) {
    function asm_now(): int
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Africa/Nairobi')))->getTimestamp();
    }
}

if (!function_exists('asm_parse_dt')) {
    function asm_parse_dt(?string $v): ?int
    {
        if (!$v) return null;
        $t = strtotime($v . ' Africa/Nairobi');
        return $t === false ? null : $t;
    }
}

if (!function_exists('asm_seconds_left')) {
    /** ends_at is stored in UTC (gmdate(), from asm_start_attempt) — never run it through asm_parse_dt(),
     * which assumes Africa/Nairobi local time for tutor-entered fields like open_at/close_at. Doing that here
     * shifted it 3 hours into the past, so the countdown was already expired the instant the page loaded and
     * the exam auto-submitted within the first second. */
    function asm_seconds_left(array $attempt, int $now): int
    {
        $v = $attempt['ends_at'] ?? null;
        if (!$v) return 0;
        $e = strtotime($v . ' UTC');
        return $e === false ? 0 : max(0, $e - $now);
    }
}

if (!function_exists('asm_question_count')) {
    function asm_question_count(PDO $db, int $assessmentId): int
    {
        $st = $db->prepare("SELECT COUNT(*) FROM assessment_questions WHERE assessment_id = ?");
        $st->execute([$assessmentId]);
        return (int) $st->fetchColumn();
    }
}

if (!function_exists('asm_audience')) {
    /** Validates the audience value, falling back to 'all' for anything missing or unrecognized — never null. */
    function asm_audience(?string $value): string
    {
        return in_array($value, ['all', 'course', 'students'], true) ? $value : 'all';
    }
}

if (!function_exists('asm_create')) {
    function asm_create(PDO $db, int $tutorId, array $data): int
    {
        $st = $db->prepare(
            "INSERT INTO course_assessments (tutor_id, course_id, title, instructions, rules, time_limit_minutes, max_attempts, open_at, close_at, status, shuffle_questions, audience, pass_percent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, ?, ?)"
        );
        $st->execute([
            $tutorId,
            $data['course_id'] ?? null ?: null,
            trim((string) ($data['title'] ?? '')),
            trim((string) ($data['instructions'] ?? '')) ?: null,
            trim((string) ($data['rules'] ?? '')) ?: ASM_DEFAULT_RULES,
            max(1, (int) ($data['time_limit_minutes'] ?? 60)),
            max(1, (int) ($data['max_attempts'] ?? 3)),
            $data['open_at'] ?? null ?: null,
            $data['close_at'] ?? null ?: null,
            !empty($data['shuffle_questions']) ? 1 : 0,
            asm_audience($data['audience'] ?? null),
            (float) ($data['pass_percent'] ?? 70),
        ]);
        $id = (int) $db->lastInsertId();
        asm_set_targets($db, $id, $data['target_user_ids'] ?? []);
        return $id;
    }
}

if (!function_exists('asm_update')) {
    function asm_update(PDO $db, int $assessmentId, int $tutorId, array $data): bool
    {
        $st = $db->prepare(
            "UPDATE course_assessments SET course_id=?, title=?, instructions=?, rules=?, time_limit_minutes=?, max_attempts=?, open_at=?, close_at=?, shuffle_questions=?, audience=?, pass_percent=?
             WHERE id=? AND tutor_id=?"
        );
        $st->execute([
            $data['course_id'] ?? null ?: null,
            trim((string) ($data['title'] ?? '')),
            trim((string) ($data['instructions'] ?? '')) ?: null,
            trim((string) ($data['rules'] ?? '')) ?: ASM_DEFAULT_RULES,
            max(1, (int) ($data['time_limit_minutes'] ?? 60)),
            max(1, (int) ($data['max_attempts'] ?? 3)),
            $data['open_at'] ?? null ?: null,
            $data['close_at'] ?? null ?: null,
            !empty($data['shuffle_questions']) ? 1 : 0,
            asm_audience($data['audience'] ?? null),
            (float) ($data['pass_percent'] ?? 70),
            $assessmentId, $tutorId,
        ]);
        asm_set_targets($db, $assessmentId, $data['target_user_ids'] ?? []);
        return $st->rowCount() >= 0;
    }
}

if (!function_exists('asm_set_targets')) {
    function asm_set_targets(PDO $db, int $assessmentId, array $userIds): void
    {
        $db->prepare("DELETE FROM assessment_targets WHERE assessment_id = ?")->execute([$assessmentId]);
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($v) => $v > 0)));
        if (!$userIds) return;
        $ins = $db->prepare("INSERT INTO assessment_targets (assessment_id, user_id) VALUES (?, ?)");
        foreach ($userIds as $uid) $ins->execute([$assessmentId, $uid]);
    }
}

if (!function_exists('asm_targets')) {
    function asm_targets(PDO $db, int $assessmentId): array
    {
        $st = $db->prepare("SELECT user_id FROM assessment_targets WHERE assessment_id = ?");
        $st->execute([$assessmentId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
}

if (!function_exists('asm_tutor_students')) {
    // tutor_students has no course_id of its own — a student's course comes from their latest approved
    // registration (registrations.course_id), same source migration 046 uses to backfill tutor_students.
    function asm_tutor_students(PDO $db, int $tutorId): array
    {
        $st = $db->prepare(
            "SELECT ts.user_id,
                    (SELECT r.course_id FROM registrations r WHERE r.user_id = ts.user_id AND r.status = 'approved' ORDER BY r.created_at DESC LIMIT 1) AS course_id,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', up.first_name, up.last_name)), ''), u.username) AS name
             FROM tutor_students ts JOIN users u ON u.id = ts.user_id LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE ts.tutor_id = ? ORDER BY name"
        );
        $st->execute([$tutorId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('asm_publish')) {
    function asm_publish(PDO $db, int $assessmentId, int $tutorId): array
    {
        if (asm_question_count($db, $assessmentId) < 30) {
            return ['ok' => false, 'error' => 'Needs at least 30 questions before it can be published.'];
        }
        $st = $db->prepare("UPDATE course_assessments SET status='published' WHERE id=? AND tutor_id=?");
        $st->execute([$assessmentId, $tutorId]);
        return ['ok' => true];
    }
}

if (!function_exists('asm_delete')) {
    function asm_delete(PDO $db, int $assessmentId, int $tutorId): bool
    {
        $st = $db->prepare("SELECT id FROM course_assessments WHERE id = ? AND tutor_id = ?");
        $st->execute([$assessmentId, $tutorId]);
        if (!$st->fetchColumn()) return false;

        $attIds = $db->prepare("SELECT id FROM assessment_attempts WHERE assessment_id = ?");
        $attIds->execute([$assessmentId]);
        foreach (array_map('intval', $attIds->fetchAll(PDO::FETCH_COLUMN)) as $attemptId) {
            $dir = asm_upload_dir($attemptId);
            if (is_dir($dir)) {
                foreach (glob($dir . '/*') ?: [] as $f) @unlink($f);
                @rmdir($dir);
            }
        }

        $qIds = $db->prepare("SELECT id FROM assessment_questions WHERE assessment_id = ?");
        $qIds->execute([$assessmentId]);
        $questionIds = array_map('intval', $qIds->fetchAll(PDO::FETCH_COLUMN));
        if ($questionIds) {
            $in = implode(',', array_fill(0, count($questionIds), '?'));
            $db->prepare("DELETE FROM assessment_options WHERE question_id IN ($in)")->execute($questionIds);
        }

        $db->prepare(
            "DELETE aa, aans, av, asnap FROM assessment_attempts aa
             LEFT JOIN assessment_answers aans ON aans.attempt_id = aa.id
             LEFT JOIN assessment_violations av ON av.attempt_id = aa.id
             LEFT JOIN assessment_snapshots asnap ON asnap.attempt_id = aa.id
             WHERE aa.assessment_id = ?"
        )->execute([$assessmentId]);

        $db->prepare("DELETE FROM assessment_questions WHERE assessment_id = ?")->execute([$assessmentId]);
        $db->prepare("DELETE FROM assessment_resets WHERE assessment_id = ?")->execute([$assessmentId]);
        $db->prepare("DELETE FROM assessment_targets WHERE assessment_id = ?")->execute([$assessmentId]);
        $db->prepare("DELETE FROM course_assessments WHERE id = ? AND tutor_id = ?")->execute([$assessmentId, $tutorId]);
        return true;
    }
}

if (!function_exists('asm_get')) {
    function asm_get(PDO $db, int $assessmentId): ?array
    {
        $st = $db->prepare("SELECT * FROM course_assessments WHERE id = ?");
        $st->execute([$assessmentId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }
}

if (!function_exists('asm_list_for_tutor')) {
    function asm_list_for_tutor(PDO $db, int $tutorId): array
    {
        $st = $db->prepare("SELECT ca.*, (SELECT COUNT(*) FROM assessment_questions q WHERE q.assessment_id = ca.id) AS question_count
                             FROM course_assessments ca WHERE ca.tutor_id = ? ORDER BY ca.created_at DESC");
        $st->execute([$tutorId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('asm_list_for_student')) {
    // Audience rules: 'all' = every student this tutor has; 'course' = only students in that course;
    // 'students' = only the hand-picked user_ids in assessment_targets.
    function asm_list_for_student(PDO $db, int $userId): array
    {
        $st = $db->prepare(
            "SELECT DISTINCT ca.* FROM course_assessments ca
             JOIN tutor_students ts ON ts.tutor_id = ca.tutor_id AND ts.user_id = ?
             WHERE ca.status = 'published'
               AND (
                     (ca.audience = 'all')
                  OR (ca.audience = 'course' AND ca.course_id = (
                        SELECT r.course_id FROM registrations r WHERE r.user_id = ts.user_id AND r.status = 'approved' ORDER BY r.created_at DESC LIMIT 1
                      ))
                  OR (ca.audience = 'students' AND EXISTS (SELECT 1 FROM assessment_targets t WHERE t.assessment_id = ca.id AND t.user_id = ts.user_id))
               )
             ORDER BY ca.open_at IS NULL, ca.open_at DESC"
        );
        $st->execute([$userId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

// -------------------------------------------------------------- questions / options

if (!function_exists('asm_add_question')) {
    function asm_add_question(PDO $db, int $assessmentId, string $type, string $text, float $points, array $options, string $source = 'manual'): int
    {
        $st = $db->prepare("SELECT COALESCE(MAX(order_no), 0) + 1 FROM assessment_questions WHERE assessment_id = ?");
        $st->execute([$assessmentId]);
        $order = (int) $st->fetchColumn();

        $ins = $db->prepare("INSERT INTO assessment_questions (assessment_id, type, question_text, points, order_no, source) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->execute([$assessmentId, $type, trim($text), $points, $order, $source]);
        $qid = (int) $db->lastInsertId();

        if (in_array($type, ['mcq', 'multi_select'], true)) {
            $optIns = $db->prepare("INSERT INTO assessment_options (question_id, option_text, is_correct, order_no) VALUES (?, ?, ?, ?)");
            foreach (array_values($options) as $i => $opt) {
                $optIns->execute([$qid, trim((string) $opt['text']), !empty($opt['correct']) ? 1 : 0, $i]);
            }
        }
        return $qid;
    }
}

if (!function_exists('asm_update_question')) {
    function asm_update_question(PDO $db, int $questionId, string $type, string $text, float $points, array $options): void
    {
        $db->prepare("UPDATE assessment_questions SET type=?, question_text=?, points=? WHERE id=?")
            ->execute([$type, trim($text), $points, $questionId]);
        $db->prepare("DELETE FROM assessment_options WHERE question_id = ?")->execute([$questionId]);
        if (in_array($type, ['mcq', 'multi_select'], true)) {
            $optIns = $db->prepare("INSERT INTO assessment_options (question_id, option_text, is_correct, order_no) VALUES (?, ?, ?, ?)");
            foreach (array_values($options) as $i => $opt) {
                $optIns->execute([$questionId, trim((string) $opt['text']), !empty($opt['correct']) ? 1 : 0, $i]);
            }
        }
    }
}

if (!function_exists('asm_delete_question')) {
    function asm_delete_question(PDO $db, int $questionId): void
    {
        $db->prepare("DELETE FROM assessment_options WHERE question_id = ?")->execute([$questionId]);
        $db->prepare("DELETE FROM assessment_questions WHERE id = ?")->execute([$questionId]);
    }
}

if (!function_exists('asm_questions')) {
    function asm_questions(PDO $db, int $assessmentId): array
    {
        $st = $db->prepare("SELECT * FROM assessment_questions WHERE assessment_id = ? ORDER BY order_no, id");
        $st->execute([$assessmentId]);
        $qs = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$qs) return [];
        $ids = array_map(fn($q) => (int) $q['id'], $qs);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $ost = $db->prepare("SELECT * FROM assessment_options WHERE question_id IN ($in) ORDER BY order_no, id");
        $ost->execute($ids);
        $byQ = [];
        foreach ($ost->fetchAll(PDO::FETCH_ASSOC) as $o) $byQ[(int) $o['question_id']][] = $o;
        foreach ($qs as &$q) $q['options'] = $byQ[(int) $q['id']] ?? [];
        unset($q);
        return $qs;
    }
}

// -------------------------------------------------------------- attempts

if (!function_exists('asm_attempts_used')) {
    function asm_attempts_used(PDO $db, int $assessmentId, int $userId): int
    {
        $st = $db->prepare("SELECT COUNT(*) FROM assessment_attempts WHERE assessment_id = ? AND user_id = ?");
        $st->execute([$assessmentId, $userId]);
        return (int) $st->fetchColumn();
    }
}

if (!function_exists('asm_resets_granted')) {
    function asm_resets_granted(PDO $db, int $assessmentId, int $userId): int
    {
        $st = $db->prepare("SELECT COUNT(*) FROM assessment_resets WHERE assessment_id = ? AND user_id = ?");
        $st->execute([$assessmentId, $userId]);
        return (int) $st->fetchColumn();
    }
}

if (!function_exists('asm_can_attempt')) {
    function asm_can_attempt(PDO $db, array $assessment, int $userId): array
    {
        if ($assessment['status'] !== 'published') {
            return ['ok' => false, 'reason' => 'not_open', 'attempts_used' => 0, 'attempts_left' => 0];
        }
        $now = asm_now();
        $open = asm_parse_dt($assessment['open_at']);
        $close = asm_parse_dt($assessment['close_at']);
        if ($open !== null && $now < $open) {
            return ['ok' => false, 'reason' => 'not_open_yet', 'attempts_used' => 0, 'attempts_left' => 0];
        }
        if ($close !== null && $now > $close) {
            return ['ok' => false, 'reason' => 'closed', 'attempts_used' => 0, 'attempts_left' => 0];
        }
        $used = asm_attempts_used($db, (int) $assessment['id'], $userId);
        $allowed = (int) $assessment['max_attempts'] + asm_resets_granted($db, (int) $assessment['id'], $userId);
        $left = max(0, $allowed - $used);
        $inProgress = asm_current_attempt($db, (int) $assessment['id'], $userId);
        if ($inProgress) {
            return ['ok' => true, 'reason' => 'resume', 'attempts_used' => $used, 'attempts_left' => $left, 'attempt' => $inProgress];
        }
        if ($left <= 0) {
            return ['ok' => false, 'reason' => 'no_attempts_left', 'attempts_used' => $used, 'attempts_left' => 0];
        }
        return ['ok' => true, 'reason' => 'can_start', 'attempts_used' => $used, 'attempts_left' => $left];
    }
}

if (!function_exists('asm_current_attempt')) {
    function asm_current_attempt(PDO $db, int $assessmentId, int $userId): ?array
    {
        $st = $db->prepare("SELECT * FROM assessment_attempts WHERE assessment_id = ? AND user_id = ? AND status = 'in_progress' ORDER BY id DESC LIMIT 1");
        $st->execute([$assessmentId, $userId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }
}

if (!function_exists('asm_start_attempt')) {
    function asm_start_attempt(PDO $db, array $assessment, int $userId): array
    {
        $existing = asm_current_attempt($db, (int) $assessment['id'], $userId);
        if ($existing) return $existing;

        $questions = asm_questions($db, (int) $assessment['id']);
        $order = array_map(fn($q) => (int) $q['id'], $questions);
        if (!empty($assessment['shuffle_questions'])) shuffle($order);

        $now = asm_now();
        $ends = $now + ((int) $assessment['time_limit_minutes'] * 60);
        $used = asm_attempts_used($db, (int) $assessment['id'], $userId);

        $st = $db->prepare(
            "INSERT INTO assessment_attempts (assessment_id, user_id, attempt_no, status, question_order, started_at, ends_at)
             VALUES (?, ?, ?, 'in_progress', ?, ?, ?)"
        );
        $st->execute([
            (int) $assessment['id'], $userId, $used + 1, json_encode($order),
            gmdate('Y-m-d H:i:s', $now), gmdate('Y-m-d H:i:s', $ends),
        ]);
        return asm_attempt_by_id($db, (int) $db->lastInsertId());
    }
}

if (!function_exists('asm_attempt_by_id')) {
    function asm_attempt_by_id(PDO $db, int $attemptId): ?array
    {
        $st = $db->prepare("SELECT * FROM assessment_attempts WHERE id = ?");
        $st->execute([$attemptId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }
}

if (!function_exists('asm_save_answer')) {
    function asm_save_answer(PDO $db, int $attemptId, int $questionId, array $payload): void
    {
        $selected = isset($payload['selected']) ? json_encode(array_map('intval', (array) $payload['selected'])) : null;
        $text = $payload['text'] ?? null;
        $st = $db->prepare(
            "INSERT INTO assessment_answers (attempt_id, question_id, selected_option_ids, answer_text)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE selected_option_ids = VALUES(selected_option_ids), answer_text = VALUES(answer_text)"
        );
        $st->execute([$attemptId, $questionId, $selected, $text !== null ? trim((string) $text) : null]);
    }
}

if (!function_exists('asm_record_violation')) {
    function asm_record_violation(PDO $db, int $attemptId, string $eventType): array
    {
        $db->prepare("INSERT INTO assessment_violations (attempt_id, event_type) VALUES (?, ?)")->execute([$attemptId, $eventType]);
        $db->prepare("UPDATE assessment_attempts SET violation_count = violation_count + 1 WHERE id = ?")->execute([$attemptId]);
        $attempt = asm_attempt_by_id($db, $attemptId);
        $count = (int) ($attempt['violation_count'] ?? 0);
        $autoSubmitted = false;
        if ($count >= 3 && $attempt['status'] === 'in_progress') {
            asm_submit_attempt($db, $attemptId, true);
            $autoSubmitted = true;
        }
        return ['count' => $count, 'auto_submitted' => $autoSubmitted];
    }
}

if (!function_exists('asm_submit_attempt')) {
    function asm_submit_attempt(PDO $db, int $attemptId, bool $auto = false): array
    {
        $attempt = asm_attempt_by_id($db, $attemptId);
        if (!$attempt || $attempt['status'] !== 'in_progress') return ['ok' => false];

        $questions = asm_questions($db, (int) $attempt['assessment_id']);
        $byId = [];
        foreach ($questions as $q) $byId[(int) $q['id']] = $q;

        $ast = $db->prepare("SELECT * FROM assessment_answers WHERE attempt_id = ?");
        $ast->execute([$attemptId]);
        $answersByQ = [];
        foreach ($ast->fetchAll(PDO::FETCH_ASSOC) as $a) $answersByQ[(int) $a['question_id']] = $a;

        $score = 0.0;
        $maxScore = 0.0;
        $hasPending = false;
        foreach ($byId as $qid => $q) {
            $maxScore += (float) $q['points'];
            $ans = $answersByQ[$qid] ?? null;
            if ($q['type'] === 'short_answer') {
                $hasPending = true;
                continue; // graded manually later
            }
            $correctIds = array_map(fn($o) => (int) $o['id'], array_filter($q['options'], fn($o) => (bool) $o['is_correct']));
            $selected = $ans ? array_map('intval', (array) (json_decode((string) $ans['selected_option_ids'], true) ?: [])) : [];
            sort($correctIds);
            sort($selected);
            $isCorrect = $correctIds === $selected && $correctIds !== [];
            $points = $isCorrect ? (float) $q['points'] : 0.0;
            $score += $points;
            $upd = $db->prepare(
                "INSERT INTO assessment_answers (attempt_id, question_id, selected_option_ids, is_correct, points_awarded)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE is_correct = VALUES(is_correct), points_awarded = VALUES(points_awarded)"
            );
            $upd->execute([$attemptId, $qid, json_encode($selected), $isCorrect ? 1 : 0, $points]);
        }

        $status = $auto ? 'auto_submitted' : ($hasPending ? 'submitted' : 'graded');
        $db->prepare("UPDATE assessment_attempts SET status=?, submitted_at=?, score=?, max_score=? WHERE id=?")
            ->execute([$status, gmdate('Y-m-d H:i:s', asm_now()), $score, $maxScore, $attemptId]);

        return ['ok' => true, 'score' => $score, 'max_score' => $maxScore, 'pending' => $hasPending];
    }
}

if (!function_exists('asm_grade_short_answer')) {
    function asm_grade_short_answer(PDO $db, int $answerId, float $points, int $graderUserId): void
    {
        $db->prepare("UPDATE assessment_answers SET points_awarded=?, is_correct=?, graded_by=?, graded_at=? WHERE id=?")
            ->execute([$points, $points > 0 ? 1 : 0, $graderUserId, gmdate('Y-m-d H:i:s', asm_now()), $answerId]);

        $st = $db->prepare("SELECT attempt_id FROM assessment_answers WHERE id = ?");
        $st->execute([$answerId]);
        $attemptId = (int) $st->fetchColumn();
        if (!$attemptId) return;

        $pending = $db->prepare(
            "SELECT COUNT(*) FROM assessment_answers aa JOIN assessment_questions aq ON aq.id = aa.question_id
             WHERE aa.attempt_id = ? AND aq.type = 'short_answer' AND aa.points_awarded IS NULL"
        );
        $pending->execute([$attemptId]);
        if ((int) $pending->fetchColumn() > 0) return;

        $sum = $db->prepare("SELECT COALESCE(SUM(points_awarded), 0) FROM assessment_answers WHERE attempt_id = ?");
        $sum->execute([$attemptId]);
        $db->prepare("UPDATE assessment_attempts SET score=?, status='graded' WHERE id=?")
            ->execute([(float) $sum->fetchColumn(), $attemptId]);
    }
}

if (!function_exists('asm_reset')) {
    function asm_reset(PDO $db, int $assessmentId, int $userId, int $tutorUserId, ?string $reason): void
    {
        $db->prepare("INSERT INTO assessment_resets (assessment_id, user_id, reset_by, reason) VALUES (?, ?, ?, ?)")
            ->execute([$assessmentId, $userId, $tutorUserId, $reason ?: null]);
    }
}

if (!function_exists('asm_upload_dir')) {
    function asm_upload_dir(int $attemptId): string
    {
        return __DIR__ . '/../../../public/uploads/assessments/' . $attemptId;
    }
}

if (!function_exists('asm_save_snapshot')) {
    function asm_save_snapshot(PDO $db, int $attemptId, string $dataUri): array
    {
        if (!preg_match('/^data:image\/(jpeg|jpg|png);base64,(.+)$/', $dataUri, $m)) {
            return ['ok' => false, 'error' => 'Invalid image data.'];
        }
        $bytes = base64_decode($m[2], true);
        if ($bytes === false || strlen($bytes) < 100 || strlen($bytes) > 2 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Invalid or oversized image.'];
        }
        $dir = asm_upload_dir($attemptId);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $name = 'snap_' . asm_now() . '_' . bin2hex(random_bytes(3)) . '.jpg';
        file_put_contents($dir . '/' . $name, $bytes);
        $webPath = 'uploads/assessments/' . $attemptId . '/' . $name;
        $db->prepare("INSERT INTO assessment_snapshots (attempt_id, image_path) VALUES (?, ?)")->execute([$attemptId, $webPath]);
        return ['ok' => true, 'path' => $webPath];
    }
}

if (!function_exists('asm_attempt_results')) {
    function asm_attempt_results(PDO $db, int $assessmentId): array
    {
        $st = $db->prepare(
            "SELECT aa.*, u.username, COALESCE(NULLIF(TRIM(CONCAT_WS(' ', up.first_name, up.last_name)), ''), u.username) AS student_name
             FROM assessment_attempts aa JOIN users u ON u.id = aa.user_id LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE aa.assessment_id = ? ORDER BY aa.user_id, aa.attempt_no"
        );
        $st->execute([$assessmentId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('asm_pending_short_answers')) {
    function asm_pending_short_answers(PDO $db, int $assessmentId): array
    {
        $st = $db->prepare(
            "SELECT aans.*, aq.question_text, aq.points, aa.user_id, aa.attempt_no,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', up.first_name, up.last_name)), ''), u.username) AS student_name
             FROM assessment_answers aans
             JOIN assessment_questions aq ON aq.id = aans.question_id
             JOIN assessment_attempts aa ON aa.id = aans.attempt_id
             JOIN users u ON u.id = aa.user_id LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE aa.assessment_id = ? AND aq.type = 'short_answer' AND aans.points_awarded IS NULL AND aa.status <> 'in_progress'
             ORDER BY aa.id"
        );
        $st->execute([$assessmentId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('asm_snapshots')) {
    function asm_snapshots(PDO $db, int $attemptId): array
    {
        $st = $db->prepare("SELECT * FROM assessment_snapshots WHERE attempt_id = ? ORDER BY id");
        $st->execute([$attemptId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('asm_violations')) {
    function asm_violations(PDO $db, int $attemptId): array
    {
        $st = $db->prepare("SELECT * FROM assessment_violations WHERE attempt_id = ? ORDER BY id");
        $st->execute([$attemptId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('asm_expire_sweep')) {
    function asm_expire_sweep(PDO $db): array
    {
        $st = $db->prepare("SELECT id FROM assessment_attempts WHERE status = 'in_progress' AND ends_at <= ?");
        $st->execute([gmdate('Y-m-d H:i:s', asm_now())]);
        $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        foreach ($ids as $id) asm_submit_attempt($db, $id, true);
        return ['force_submitted' => count($ids)];
    }
}
