<?php
// GET /api/v1/courses/show.php?id=5 — public, no token needed.
require __DIR__ . '/../../../../app/v1/api/ApiBoot.php';
require_once __DIR__ . '/../../../../app/v1/models/CourseModel.php';
require_once __DIR__ . '/../../../../app/v1/services/EnrolmentService.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') api_error('Method not allowed. Use GET.', 405, 'method_not_allowed');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) api_error('Pass ?id=<course id>.', 422, 'validation_error', ['id' => 'Required.']);

$course = (new \Models\CourseModel($pdo))->getById($id);
if (!$course || empty($course['is_active'])) api_error('That course was not found.', 404, 'not_found');

$data = $course;
if (en_installed($pdo)) {
    $state = en_state($pdo, $id);
    $data['enrolment'] = [
        'open' => (bool) ($state['open'] ?? false),
        'bookable_intakes' => array_values($state['bookable'] ?? []),
    ];
}

api_ok($data);
