<?php
// Superadmin: My profile — change or delete their photo, their name, and their password (OTP-verified).
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/helpers/profile_photo.php';
require_once __DIR__ . '/../../../app/v1/helpers/profile_security.php';

Middleware::requireSuperPortal();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$self = url('superadmin/profile/index.php');
pp_handle($db, $uid, $self);
psec_handle_post($db, $uid, $self, true);

$page_title = 'My profile';
ob_start();
require __DIR__ . '/../../components/profile/photo_card.php';
psec_card($db, $uid, true);
$content = ob_get_clean();
require __DIR__ . '/../../templates/superadmin/layout.php';
