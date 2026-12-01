<?php
// GET /api/v1/ — a tiny discovery endpoint listing what's available, for whoever's integrating against this API.
require __DIR__ . '/../../../app/v1/api/ApiBoot.php';

api_ok([
    'name' => 'Dazu Training Institute API',
    'version' => 'v1',
    'auth' => 'Bearer token (POST /api/v1/auth/login, then send "Authorization: Bearer <token>" on protected endpoints)',
    'endpoints' => [
        ['POST', '/api/v1/auth/login.php', 'Sign in -> {token, user}'],
        ['POST', '/api/v1/auth/logout.php', 'Revoke the current token (auth required)'],
        ['GET',  '/api/v1/auth/me.php', 'The signed-in user (auth required)'],
        ['GET',  '/api/v1/courses/index.php', 'List published courses (?search=&category_id=&free=1)'],
        ['GET',  '/api/v1/courses/show.php', 'One course (?id=)'],
        ['POST', '/api/v1/bookings/create.php', '"Book now": starts an M-Pesa STK push, or joins the waiting list if full'],
        ['GET',  '/api/v1/bookings/status.php', 'Poll a booking payment (?checkout_request_id=)'],
    ],
]);
