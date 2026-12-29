<?php
// app/v1/helpers/sms_settings.php
// SMS gateway settings saved from the admin portal (Settings -> SMS). app/v1/config/sms.php is the ONE place the rest of
// the system reads SMS configuration from, and it calls sms_settings_merge() below, so everything uses whatever is saved here.
//
//  - Values live in the site_settings table (keys sms_api_key, sms_sender_name, sms_enabled).
//  - The API key is encrypted (AES-256-GCM), reusing the same storage key as mail_settings.php.
//  - Anything left empty here falls back to the default value, so existing installs keep working.

require_once __DIR__ . '/mail_settings.php';

const SMS_SETTING_FIELDS = ['api_key', 'sender_name', 'enabled'];

/** Saved SMS settings (api_key decrypted). */
function sms_settings_read(): array
{
    $out = [];
    $pdo = mail_settings_pdo();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key LIKE 'sms\\_%'");
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
                $field = substr((string) $k, 4);
                if (in_array($field, SMS_SETTING_FIELDS, true) && $v !== null && $v !== '') {
                    $out[$field] = $field === 'api_key' ? mail_settings_decrypt((string) $v) : (string) $v;
                    if ($out[$field] === null) {
                        unset($out[$field]);
                        $out['api_key_unreadable'] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            $out = [];
        }
    }
    return $out;
}

/** Called by config/sms.php: saved values win over the defaults. */
function sms_settings_merge(array $cfg): array
{
    $saved = sms_settings_read();
    foreach (['api_key', 'sender_name'] as $f) {
        if (isset($saved[$f]) && $saved[$f] !== '') {
            $cfg[$f] = $saved[$f];
        }
    }
    if (isset($saved['enabled'])) {
        $cfg['enabled'] = $saved['enabled'] === '1';
    }
    return $cfg;
}

/**
 * Save settings. A blank API key keeps the saved one. @return array{ok:bool, error?:string}
 */
function sms_settings_save(PDO $pdo, array $in): array
{
    $sender = trim((string) ($in['sender_name'] ?? ''));
    $key = (string) ($in['api_key'] ?? '');

    if ($sender === '' || mb_strlen($sender) > 20) {
        return ['ok' => false, 'error' => 'Enter the registered sender ID (up to 20 characters).'];
    }

    $values = [
        'sms_sender_name' => $sender,
        'sms_enabled'     => !empty($in['enabled']) ? '1' : '0',
    ];
    if ($key !== '') {
        $enc = mail_settings_encrypt($key);
        if ($enc === null) {
            return ['ok' => false, 'error' => 'Could not encrypt the API key: the storage folder is not writable. Make the storage folder writable.'];
        }
        $values['sms_api_key'] = $enc;
    }

    try {
        foreach ($values as $k => $v) {
            $chk = $pdo->prepare('SELECT 1 FROM site_settings WHERE setting_key = ?');
            $chk->execute([$k]);
            if ($chk->fetchColumn()) {
                $pdo->prepare('UPDATE site_settings SET setting_value = ? WHERE setting_key = ?')->execute([$v, $k]);
            } else {
                $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)')->execute([$k, $v]);
            }
        }
    } catch (Throwable $e) {
        error_log('sms_settings_save failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not save the settings.'];
    }
    return ['ok' => true];
}
