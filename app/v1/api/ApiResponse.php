<?php
// app/v1/api/ApiResponse.php
// One response envelope for every endpoint under public/api/v1/, so any client (mobile app, React,
// Flutter, ...) can parse every response the same way, success or failure:
//   success: {"success": true,  "data": ..., "meta"?: {...}}
//   failure: {"success": false, "error": {"code": "...", "message": "...", "fields"?: {...}}}
if (!function_exists('api_send')) {
    function api_send(array $body, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** @param mixed $data */
    function api_ok($data = null, array $meta = [], int $status = 200): void
    {
        $body = ['success' => true, 'data' => $data];
        if ($meta) $body['meta'] = $meta;
        api_send($body, $status);
    }

    /** $fields: optional per-field validation messages, e.g. ['email' => 'Enter a valid email address.'] */
    function api_error(string $message, int $status = 400, string $code = 'error', array $fields = []): void
    {
        $err = ['code' => $code, 'message' => $message];
        if ($fields) $err['fields'] = $fields;
        api_send(['success' => false, 'error' => $err], $status);
    }

    /** The decoded JSON body of this request, or [] if it wasn't JSON (e.g. an empty GET). */
    function api_body(): array
    {
        static $parsed = null;
        if ($parsed !== null) return $parsed;
        $raw = file_get_contents('php://input');
        $j = $raw !== '' ? json_decode($raw, true) : null;
        $parsed = is_array($j) ? $j : [];
        return $parsed;
    }

    /** $body or $_GET (GET requests), whichever the endpoint expects to read from. */
    function api_input(): array
    {
        $b = api_body();
        return $b ?: $_GET;
    }
}
