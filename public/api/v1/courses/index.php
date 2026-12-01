<?php
// GET /api/v1/courses — public, no token needed. ?search=&category_id=&free=1
// Reuses CourseModel::listFiltered(), the exact same data the website's own course listing uses.
require __DIR__ . '/../../../../app/v1/api/ApiBoot.php';
require_once __DIR__ . '/../../../../app/v1/models/CourseModel.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') api_error('Method not allowed. Use GET.', 405, 'method_not_allowed');

$search = isset($_GET['search']) ? trim((string) $_GET['search']) : null;
$categoryId = isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int) $_GET['category_id'] : null;
$isFree = isset($_GET['free']) ? (bool) (int) $_GET['free'] : null;

$courses = new \Models\CourseModel($pdo);
$rows = $courses->listFiltered($search, $categoryId, 'active', $isFree);

api_ok(array_values($rows), ['count' => count($rows)]);
