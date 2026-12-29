<?php
// app/v1/services/SmsService.php
// Thin REST client for the Taifa Mobile Ltd SMS gateway (https://api.taifamobile.co.ke/v2/sms/).
// Every SMS trigger in the system goes through here, so logging, phone normalisation and the enabled/disabled
// switch only need to live in one place. Failures never throw — every caller gets back ['ok' => bool, 'message' => string].

if (!class_exists('SmsService')) {
class SmsService
{
    private array $cfg;

    public function __construct(?array $cfg = null)
    {
        $this->cfg = $cfg ?? require __DIR__ . '/../config/sms.php';
    }

    /** '0712345678' / '0112345678' / '+254712345678' / '254712345678' -> '254712345678', or null if not a Kenyan mobile number. */
    public static function normalizePhone(string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === null) {
            return null;
        }
        if (strlen($digits) === 10 && $digits[0] === '0') {
            $digits = '254' . substr($digits, 1);
        } elseif (strlen($digits) === 9 && $digits[0] === '7') {
            $digits = '254' . $digits;
        } elseif (strlen($digits) === 12 && strncmp($digits, '254', 3) === 0) {
            // already correct
        } else {
            return null;
        }
        return preg_match('/^254(7|1)\d{8}$/', $digits) ? $digits : null;
    }

    public function isEnabled(): bool
    {
        return !empty($this->cfg['enabled']) && (string) ($this->cfg['api_key'] ?? '') !== '' && (string) ($this->cfg['sender_name'] ?? '') !== '';
    }

    /**
     * Send one SMS. Silently no-ops (returns ok:false, message explaining why) when the gateway isn't configured
     * or enabled — callers treat this as "best effort" and never let an SMS failure block the email/receipt/portal flow.
     * @return array{ok:bool, message:string, status_code?:string}
     */
    public function send(string $mobile, string $message, bool $otp = false): array
    {
        if (!$this->isEnabled()) {
            return ['ok' => false, 'message' => 'SMS gateway is not configured or disabled.'];
        }
        $to = self::normalizePhone($mobile);
        if ($to === null) {
            return ['ok' => false, 'message' => 'Invalid mobile number.'];
        }
        $message = mb_substr(trim($message), 0, 1600);
        if ($message === '') {
            return ['ok' => false, 'message' => 'Empty message.'];
        }

        $body = [
            'sender_name' => $this->cfg['sender_name'],
            'mobile'      => $to,
            'message'     => $message,
        ];
        if ($otp) {
            $body['otp'] = true;
        }

        $result = $this->post('sendsms', $body);
        if (!$result['ok']) {
            return $result;
        }
        $row = $result['data'][0] ?? null;
        if (!is_array($row)) {
            return ['ok' => false, 'message' => 'Unexpected response from the SMS gateway.'];
        }
        $ok = (string) ($row['status_code'] ?? '') === '1000';
        return [
            'ok' => $ok,
            'message' => (string) ($row['status_desc'] ?? ($ok ? 'Sent' : 'Send failed')),
            'status_code' => (string) ($row['status_code'] ?? ''),
            'message_id' => (string) ($row['message_id'] ?? ''),
        ];
    }

    /** @return array{ok:bool, message:string, balance?:string} */
    public function checkBalance(): array
    {
        if (!$this->isEnabled()) {
            return ['ok' => false, 'message' => 'SMS gateway is not configured or disabled.'];
        }
        $result = $this->get('units');
        if (!$result['ok']) {
            return $result;
        }
        $data = $result['data'];
        if (!is_array($data) || !isset($data['credit_balance'])) {
            return ['ok' => false, 'message' => 'Unexpected response from the SMS gateway.'];
        }
        return ['ok' => true, 'message' => 'OK', 'balance' => (string) $data['credit_balance']];
    }

    /** @return array{ok:bool, message:string, data?:mixed} */
    private function post(string $path, array $body): array
    {
        return $this->request('POST', $path, $body);
    }

    /** @return array{ok:bool, message:string, data?:mixed} */
    private function get(string $path): array
    {
        return $this->request('GET', $path, null);
    }

    private function request(string $method, string $path, ?array $body): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'message' => 'The cURL PHP extension is not available.'];
        }
        $url = rtrim((string) $this->cfg['base_url'], '/') . '/' . $path;
        $ch = curl_init($url);
        $headers = ['h_api_key: ' . $this->cfg['api_key']];
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'message' => 'Network error: ' . $err];
        }
        $data = json_decode((string) $raw, true);
        if ($data === null && $raw !== 'null') {
            return ['ok' => false, 'message' => 'The SMS gateway returned an unreadable response.'];
        }
        return ['ok' => true, 'message' => 'OK', 'data' => $data];
    }
}
}
