<?php

require_once __DIR__ . '/../models/CampusMediaModel.php';
require_once __DIR__ . '/../models/GalleryModel.php';

if (!function_exists('campus_media_for_homepage')) {
    /** The homepage "Campus Photography" preview is fed from the School Gallery (admin/gallery), not the older campus_media table. */
    function campus_media_for_homepage(PDO $pdo, int $limit = 7): array
    {
        return (new GalleryModel($pdo))->getItems(['status' => 'active', 'media_type' => 'image', 'limit' => $limit]);
    }
}

if (!function_exists('campus_media_url')) {
    function campus_media_url(?string $path): string
    {
        if (!$path) {
            return '';
        }
        if (function_exists('settings_asset_url')) {
            return settings_asset_url($path);
        }
        if (preg_match('#^(https?:)?/#', $path)) {
            return $path;
        }
        return function_exists('url') ? url($path) : '/' . ltrim($path, '/');
    }
}
