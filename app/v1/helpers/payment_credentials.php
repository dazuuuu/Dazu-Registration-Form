<?php
// app/v1/helpers/payment_credentials.php — M-Pesa Lipa na M-PESA (NCBA) payment details

if (!function_exists('payment_credentials')) {
    function payment_credentials(): array
    {
        return [
            'bank'           => 'NCBA',
            'service'        => 'Lipa na M-PESA',
            'paybill'        => '4329721',
            // Generic fallback for a context with no student account yet (e.g. a fee quote shown before
            // registration). Once a student is registered, they pay with THEIR OWN registration number as
            // the account instead (see public/students/dashboard/index.php) — that payment is matched and
            // credited automatically (app/v1/services/C2BPaymentService.php), not left on this shared one.
            'account_number' => '681158',
            'account_name'   => 'DAZU HUB',
        ];
    }
}
