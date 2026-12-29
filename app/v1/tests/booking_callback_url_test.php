<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../services/BookingPaymentService.php';

$_SERVER['HTTP_HOST'] = 'request.example';
$_SERVER['HTTPS'] = 'on';
$path = '/api/intake/stk_callback';
$cfg = ['callback_url' => 'https://school.example/api/store/checkout/mpesa_callback.php?key=old',
        'callback_secret' => 'test +/&='];
$cfg['callback_url'] = bkp_callback_url($cfg, $path);
$payload = (new MpesaService($cfg))->buildStkPayload('254700000000', 1500, 'BK37', 'Booking fee');
$url = $payload['CallBackURL'];
if (!str_starts_with($url, 'https://school.example' . $path . '?key=')) throw new Exception('Wrong booking endpoint');
parse_str(parse_url($url, PHP_URL_QUERY), $_GET);
if (!MpesaService::callbackKeyOk($cfg)) throw new Exception('Booking callback rejected');
$_GET = [];
if (MpesaService::callbackKeyOk($cfg)) throw new Exception('Missing key accepted');
if (bkp_callback_url([], $path) !== 'https://request.example' . $path) throw new Exception('Legacy URL changed');
echo "Booking callback URL checks passed\n";
