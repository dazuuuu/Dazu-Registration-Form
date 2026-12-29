<?php
// API Playground docs & tester (tutor only): pick a student (or yourself) from tutor/apis/index.php, see their
// token and try real GET/POST/PATCH/DELETE calls. The shared panel lives in components/api_playground/docs_panel.php.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/AssignmentModel.php';
require_once __DIR__ . '/../../../app/v1/services/ApiPlaygroundService.php';
require_once __DIR__ . '/../../../app/v1/helpers/course_share.php';

Middleware::requireTutor();
$db = \Models\Connection::getInstance()->getConnection();
$me = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$st = $db->prepare('SELECT id FROM tutors WHERE user_id = ?');
$st->execute([$me]);
$tutorId = (int) $st->fetchColumn();

$u = (int) ($_GET['u'] ?? $me);
$students = (new \Models\AssignmentModel($db))->tutorStudents($tutorId);
$name = $u === $me ? 'Yourself' : ($students[$u]['full_name'] ?? null);
if ($u !== $me && $name === null) { http_response_code(404); exit('Not one of your students.'); }

$token = apx_token_row($db, $u);
if (!$token) { header('Location: ' . url('tutor/apis/index.php')); exit; }
$active = !empty($token['waived_until']) && strtotime($token['waived_until'] . ' UTC') > time();
$base = url('api/sandbox');
$absBase = course_share_absolute_url($base);
$cardClass = 'card-tutor';
$waiveHint = 'Access has expired. <a href="' . $e(url('tutor/apis/index.php')) . '">Waive again from the API Playground page</a>.';

$page_title = 'API Playground' . ($u !== $me ? ' — ' . $name : '');
$breadcrumbs = [['label' => 'API Playground', 'url' => url('tutor/apis/index.php')], ['label' => $name, 'active' => true]];
ob_start();
require __DIR__ . '/../../components/api_playground/docs_panel.php';
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
