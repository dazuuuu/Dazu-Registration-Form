<?php
require_once __DIR__ . '/paths.php';
require_once __DIR__ . '/../helpers/sms_settings.php';

/**
 * SMS gateway configuration (Taifa Mobile Ltd REST API).
 *
 * This is the ONE SMS configuration file: every trigger in the system reads it.
 * Values saved in the admin portal (Settings -> SMS) win; anything left empty there falls back to the defaults below.
 */
return sms_settings_merge([
    'enabled'     => filter_var(dazu_env('SMS_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN),
    'base_url'    => dazu_env('SMS_BASE_URL', 'https://api.taifamobile.co.ke/v2/sms/'),
    'api_key'     => dazu_env('SMS_API_KEY', ''),
    'sender_name' => dazu_env('SMS_SENDER_NAME', ''),
]);
