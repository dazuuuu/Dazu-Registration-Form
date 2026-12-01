<?php
// app/v1/config/mpesa_c2b.php
// Daraja C2B (Paybill) credentials for AUTOMATIC school-fee reconciliation — separate from config/mpesa.php
// (that one is STK push, a different Safaricom app/shortcode, used for course booking fees and the store).
// Fill these in from the Daraja app registered for Paybill 4329721, then from
// Admin -> Finance -> Settings, click "Register C2B URLs with Safaricom" (one-time, or again if the URLs
// below ever change). Keep this file OUT of version control / deploys once real credentials are in it —
// deploy.sh already excludes it the same way it excludes config/mpesa.php.
return [
    // 'sandbox' while testing, 'production' once Safaricom has Go-Live approved C2B for this shortcode.
    'env' => 'production',
    'consumer_key' => '',
    'consumer_secret' => '',
    'shortcode' => '4329721',
    'validation_url' => 'https://dazu.ac.ke/api/payments/c2b_validation.php',
    'confirmation_url' => 'https://dazu.ac.ke/api/payments/c2b_confirmation.php',
    // 'Completed': every payment is accepted automatically (the paybill's Account Number field takes any
    // text, i.e. "accounts open" — there is nothing to validate). Only change to 'Cancelled' if the paybill
    // is later set to call Validation before accepting a payment.
    'response_type' => 'Completed',
];
