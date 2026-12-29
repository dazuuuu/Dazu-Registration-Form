<?php
// Force-submits any proctored assessment attempt whose time has run out but whose browser tab never
// called submit (closed tab, lost connection). Run it from cron every few minutes, e.g.:
//   */5 * * * * php /path/to/app/v1/tools/assessment_expire.php --host=dazu.ac.ke --https
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$opts = getopt('', ['host:', 'https']);
$_SERVER['HTTP_HOST'] = $opts['host'] ?? ($_SERVER['HTTP_HOST'] ?? 'localhost');
if (isset($opts['https'])) $_SERVER['HTTPS'] = 'on';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../models/Connection.php';
require_once __DIR__ . '/../services/AssessmentService.php';
$db = \Models\Connection::getInstance()->getConnection();
if (!asm_installed($db)) { fwrite(STDERR, "Run the migrations first.\n"); exit(1); }
$r = asm_expire_sweep($db);
echo $r['force_submitted'] . " attempt(s) force-submitted.\n";
