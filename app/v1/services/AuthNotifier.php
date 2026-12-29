<?php
// app/v1/services/AuthNotifier.php

require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/AuthEmailTemplate.php';
require_once __DIR__ . '/SmsService.php';

class AuthNotifier {
    private Mailer $mailer;
    private string $companyName;
    private bool $passwordResetEnabled;

    public function __construct(?Mailer $mailer = null) {
        $cfg = require __DIR__ . '/../config/mail.php';
        $this->companyName = $cfg['from_name'] ?? 'Dazu Training Institute';
        $this->passwordResetEnabled = !empty($cfg['password_reset_enabled']);

        if ($mailer !== null) {
            $this->mailer = $mailer;
            return;
        }

        $sendCfg = $cfg;
        if ($this->passwordResetEnabled) {
            $sendCfg['enabled'] = true;
        }

        $this->mailer = new Mailer($sendCfg);
    }

    /** Best-effort SMS of the same code, via the SMS gateway already configured in Admin → Settings → SMS. */
    private function sms(string $phone, string $otp, int $expiresMinutes): array {
        if ($phone === '') {
            return ['ok' => false, 'message' => 'No phone number on file.'];
        }
        try {
            return (new SmsService())->send(
                $phone,
                $this->companyName . ': your verification code is ' . $otp . '. It expires in ' . $expiresMinutes . ' minutes. Do not share this code.',
                true
            );
        } catch (Throwable $e) {
            error_log('[AuthNotifier] SMS error: ' . $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Sends the code by email and, best-effort, by SMS to $phone (when given) — the two channels are
     * independent, so a broken/unconfigured SMTP account no longer blocks a reset entirely as long as
     * the SMS gateway (already configured, no credentials to re-enter) can deliver the code instead.
     */
    public function sendPasswordResetOtp(
        string $email,
        string $recipientName,
        string $otp,
        string $roleLabel,
        int $expiresMinutes = 15,
        string $phone = ''
    ): array {
        $smsResult = $this->sms($phone, $otp, $expiresMinutes);

        if (!$this->passwordResetEnabled) {
            return $smsResult['ok']
                ? ['ok' => true, 'message' => 'A verification code was sent by SMS to ' . $phone . '.']
                : [
                    'ok' => false,
                    'message' => 'Password reset email is disabled, and the code could not be sent by SMS either ('
                        . ($smsResult['message'] ?? 'SMS gateway error') . '). Turn email on in Admin portal → Settings → Email.',
                ];
        }

        [$subject, $html] = AuthEmailTemplate::render('password_reset_otp', [
            'recipient_name' => $recipientName,
            'otp' => $otp,
            'company_name' => $this->companyName,
            'role_label' => $roleLabel,
            'expires_minutes' => $expiresMinutes,
        ]);

        $result = $this->mailer->send($email, $recipientName, $subject, $html);
        $emailOk = empty($result['skipped']) && !empty($result['ok']);

        if ($emailOk) {
            return $smsResult['ok']
                ? ['ok' => true, 'message' => 'A verification code was sent to ' . $email . ' and by SMS.']
                : $result;
        }

        // Email failed or is disabled — fall back to the SMS result instead of failing outright.
        if ($smsResult['ok']) {
            return ['ok' => true, 'message' => 'Could not send the code by email, but it was sent by SMS to ' . $phone . '.'];
        }

        if (!empty($result['skipped'])) {
            return [
                'ok' => false,
                'message' => 'Email delivery is disabled, and the code could not be sent by SMS either ('
                    . ($smsResult['message'] ?? 'SMS gateway error') . '). Enter the SMTP details in Admin portal → Settings → Email.',
            ];
        }

        return [
            'ok' => false,
            'message' => 'Could not send the code by email (' . ($result['message'] ?? 'SMTP error')
                . ') or by SMS (' . ($smsResult['message'] ?? 'SMS gateway error') . ').',
        ];
    }
}
