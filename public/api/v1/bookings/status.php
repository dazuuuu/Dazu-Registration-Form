<?php
// GET /api/v1/bookings/status.php?checkout_request_id=ws_CO_... — poll after bookings/create.php until the
// STK push resolves. Reuses bkp_status(), the same function the website's own Book Now page polls.
require __DIR__ . '/../../../../app/v1/api/ApiBoot.php';
require_once __DIR__ . '/../../../../app/v1/services/BookingPaymentService.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') api_error('Method not allowed. Use GET.', 405, 'method_not_allowed');
if (!bkp_installed($pdo)) api_error('Booking is not available right now.', 503, 'not_installed');

$cr = trim((string) ($_GET['checkout_request_id'] ?? ''));
if ($cr === '') api_error('Pass ?checkout_request_id=<id>.', 422, 'validation_error', ['checkout_request_id' => 'Required.']);

api_ok(bkp_status($pdo, $cr));
