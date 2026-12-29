<?php
// app/v1/helpers/fee_payment_instructions.php — the M-Pesa Paybill account number a student pays school
// fees with, and the one-line instructions text shared by every SMS that asks for a payment (admission,
// admin "send payment reminder", and the monthly pending-fees reminder).
require_once __DIR__ . '/registration_number.php';

if (!function_exists('fee_payment_shortcode')) {
    /** The school-fees Paybill shortcode (Daraja C2B, migration/config app/v1/config/mpesa_c2b.php). */
    function fee_payment_shortcode(): string
    {
        $cfg = @include __DIR__ . '/../config/mpesa_c2b.php';
        return (string) (is_array($cfg) ? ($cfg['shortcode'] ?? '') : '') ?: '4329721';
    }
}

if (!function_exists('fee_payment_account_number')) {
    /** The Paybill account number for a registration: a diploma student's bare lifetime account number, else their full registration number. */
    function fee_payment_account_number(array $reg): string
    {
        $regNo = (string) ($reg['registration_no'] ?? '');
        return registration_number_diploma_account($regNo) ?? $regNo;
    }
}

if (!function_exists('fee_payment_instructions_line')) {
    /** One line of payment instructions: Paybill + account number, with an optional amount to pay. */
    function fee_payment_instructions_line(array $reg, ?float $amount = null): string
    {
        $line = 'Pay via M-Pesa Paybill ' . fee_payment_shortcode() . ', Account Number ' . fee_payment_account_number($reg) . '.';
        if ($amount !== null && $amount > 0) {
            $line = 'Pay KES ' . number_format($amount) . ' via M-Pesa Paybill ' . fee_payment_shortcode() . ', Account Number ' . fee_payment_account_number($reg) . '.';
        }
        return $line;
    }
}
