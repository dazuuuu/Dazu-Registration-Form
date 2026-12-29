<?php
// Expires API Sandbox Generator instances past their 7-day window, and hard-deletes (rows + uploaded
// files) ones expired 3+ days ago to free storage. Run it from cron, e.g. hourly:
//   0 * * * * php /path/to/app/v1/tools/apisandbox_expire.php --host=dazu.ac.ke --https
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$opts = getopt('', ['host:', 'https']);
$_SERVER['HTTP_HOST'] = $opts['host'] ?? ($_SERVER['HTTP_HOST'] ?? 'localhost');
if (isset($opts['https'])) $_SERVER['HTTPS'] = 'on';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../models/Connection.php';
require_once __DIR__ . '/../services/ApiSandboxService.php';
$db = \Models\Connection::getInstance()->getConnection();
if (!apisbx_installed($db)) { fwrite(STDERR, "Run the migrations first.\n"); exit(1); }
$r = apisbx_expire_sweep($db);
echo $r['flagged_expired'] . " instance(s) expired, " . $r['hard_deleted'] . " hard-deleted.\n";
