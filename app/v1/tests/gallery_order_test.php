<?php
require_once __DIR__ . '/../helpers/campus_media.php';

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE users (id INTEGER, username TEXT)');
$pdo->exec('CREATE TABLE gallery (id INTEGER PRIMARY KEY, created_by INTEGER, created_at TEXT, status TEXT, sort_order INTEGER, media_type TEXT)');
$insert = $pdo->prepare("INSERT INTO gallery VALUES (?, NULL, ?, ?, ?, 'image')");
for ($id = 1; $id <= 10; $id++) {
    $insert->execute([$id, $id <= 8 ? '2026-01-01' : '2026-01-02', 'active', $id]);
}
$insert->execute([11, '2026-01-03', 'inactive', 0]);
$insert->execute([12, '2025-12-31', 'active', 0]);

$check = static function (array $items, array $expected): void {
    $actual = array_column($items, 'id');
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected gallery order ' . json_encode($actual));
    }
};
$model = new GalleryModel($pdo);
$check(campus_media_for_homepage($pdo), [10, 9, 8, 7, 6, 5, 4]);
$check($model->getAll(null, 3), [11, 10, 9]);
$check($model->getAll('active', 3, 1), [9, 8, 7]);
$check($model->getItems(['status' => 'active', 'curated' => true, 'limit' => 3]), [12, 1, 2]);
$pdo->exec("UPDATE gallery SET media_type = 'video' WHERE id = 10");
$check(campus_media_for_homepage($pdo), [9, 8, 7, 6, 5, 4, 3]);
echo "Gallery ordering passed.\n";
