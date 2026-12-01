<?php
// POST /api/v1/bookings/create.php — starts an M-Pesa STK push for a "Book now" booking fee, or joins the
// waiting list straight away if the intake is already full. Reuses bkp_initiate(), the exact same validated
// flow the website's own Book Now form uses (public/components/public/book_now_panel.php) — same rules, same
// seat-locking, same STK push — just without a browser session/CSRF token, since a mobile/React/Flutter
// client has neither. Body: course_id, opening_id, full_name, email, phone, phone2?, study_mode, class_time,
// campus?, consent, pay_phone?.
require __DIR__ . '/../../../../app/v1/api/ApiBoot.php';
require_once __DIR__ . '/../../../../app/v1/models/CourseModel.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/services/BookingPaymentService.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_error('Method not allowed. Use POST.', 405, 'method_not_allowed');
if (!bkp_installed($pdo)) api_error('Booking is not available right now.', 503, 'not_installed');

$in = api_body();
$courseId = (int) ($in['course_id'] ?? 0);
$course = $courseId ? (new \Models\CourseModel($pdo))->getById($courseId) : null;
if (!$course || !course_is_shareable($course)) api_error('That course is not available.', 404, 'not_found');

$r = bkp_initiate($pdo, $course, $in, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
$r['ok'] ? api_ok($r) : api_error($r['error'] ?? 'Could not start the booking.', 422, 'booking_failed');
