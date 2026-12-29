<?php
// app/v1/services/C2BPaymentService.php
// Automatic school-fee reconciliation: a student pays Paybill 4329721 using their registration number as
// the M-Pesa account number; Safaricom confirms it here; we credit their balance the same way an admin's
// manual "record a payment" already does (PaymentModel::recordManual) — no new balance logic, reuses the
// existing one. Table: migration 144. Config: app/v1/config/mpesa_c2b.php.
require_once __DIR__ . '/MpesaService.php';
require_once __DIR__ . '/../models/PaymentModel.php';
require_once __DIR__ . '/../helpers/record_payment.php';
require_once __DIR__ . '/../helpers/registration_number.php';

if (!function_exists('c2b_cfg')) {

    function c2b_cfg(): array
    {
        $path = __DIR__ . '/../config/mpesa_c2b.php';
        return is_file($path) ? (require $path) : [];
    }

    function c2b_installed(PDO $db): bool
    {
        static $ok = null;
        if ($ok === null) {
            try { $db->query('SELECT 1 FROM c2b_transactions LIMIT 0'); $ok = true; } catch (Throwable $e) { $ok = false; }
        }
        return $ok;
    }

    /** One-time (or again if the URLs in config/mpesa_c2b.php ever change): registers them with Safaricom. */
    function c2b_register_urls(): array
    {
        $cfg = c2b_cfg();
        if (empty($cfg['consumer_key']) || empty($cfg['consumer_secret']) || empty($cfg['shortcode'])) {
            return ['ok' => false, 'error' => 'Fill in app/v1/config/mpesa_c2b.php first (consumer key, consumer secret, shortcode).'];
        }
        try {
            $resp = (new MpesaService($cfg))->registerC2BUrls($cfg['shortcode'], $cfg['confirmation_url'] ?? '', $cfg['validation_url'] ?? '', $cfg['response_type'] ?? 'Completed');
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        $ok = ($resp['ResponseCode'] ?? null) === '0' || isset($resp['OriginatorConversationID']) || isset($resp['OriginatorCoversationID']);
        return ['ok' => $ok, 'error' => $ok ? null : ($resp['errorMessage'] ?? 'Safaricom did not confirm the registration.'), 'response' => $resp];
    }

    /** Safaricom calls this before accepting a payment. The paybill's account number is free-text ("accounts
     *  open"), so there is nothing to reject here — always accept, and let the Confirmation step do the matching. */
    function c2b_handle_validation(array $body): array
    {
        return ['ResultCode' => 0, 'ResultDesc' => 'Accepted'];
    }

    /**
     * Safaricom calls this once money has actually landed on the paybill. Matches BillRefNumber (the account
     * number the payer typed) to a student's registration number and credits their balance; if nothing
     * matches, logs it as unmatched so admin can link it to the right student by hand (Admin -> Finance).
     * Idempotent: Safaricom may retry the same TransID, which is only ever processed once.
     * @return array{ok:bool, matched?:bool, already?:bool, error?:string}
     */
    function c2b_handle_confirmation(PDO $db, array $body): array
    {
        $transId = trim((string) ($body['TransID'] ?? ''));
        if ($transId === '') return ['ok' => false, 'error' => 'No TransID in the callback.'];

        $dup = $db->prepare('SELECT id FROM c2b_transactions WHERE trans_id = ?');
        $dup->execute([$transId]);
        if ($dup->fetchColumn()) return ['ok' => true, 'already' => true];

        $amount = (float) ($body['TransAmount'] ?? 0);
        $billRef = strtoupper(trim((string) ($body['BillRefNumber'] ?? '')));
        $msisdn = trim((string) ($body['MSISDN'] ?? ''));
        $payerName = trim(implode(' ', array_filter([(string) ($body['FirstName'] ?? ''), (string) ($body['MiddleName'] ?? ''), (string) ($body['LastName'] ?? '')])));

        $reg = null;
        if ($billRef !== '' && ctype_digit($billRef)) {
            // Diploma students pay with their bare lifetime account number, e.g. "208" — the middle segment
            // of their DD{ABBR}/208/26 registration number.
            $st = $db->prepare("SELECT id FROM registrations WHERE status = 'approved' AND registration_no REGEXP ? LIMIT 1");
            $st->execute(['^DD[A-Z]+/0*' . (int) $billRef . '/[0-9]{2}$']);
            $regId = $st->fetchColumn();
            if ($regId) $reg = ['id' => (int) $regId];
        }
        if (!$reg && $billRef !== '') {
            // Fall back to the whole registration number, for anyone who typed that instead.
            $st = $db->prepare("SELECT id FROM registrations WHERE UPPER(registration_no) = ? AND status = 'approved' LIMIT 1");
            $st->execute([$billRef]);
            $regId = $st->fetchColumn();
            if ($regId) $reg = ['id' => (int) $regId];
        }

        $paymentId = null;
        if ($reg) {
            $paymentId = (new \Models\PaymentModel($db))->recordManual(
                $reg['id'],
                $amount,
                trim($payerName . ' · ' . $msisdn, ' ·') ?: 'M-Pesa Paybill',
                0,
                'M-Pesa Paybill ' . (string) ($body['BusinessShortCode'] ?? '') . ' · Transaction ' . $transId
            );
            record_payment_finish($db, $reg['id'], $paymentId);
        }

        $db->prepare('INSERT INTO c2b_transactions
                (trans_id, trans_time, trans_amount, business_short_code, bill_ref_number, msisdn, payer_name, registration_id, payment_id, status, raw_payload, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
            ->execute([
                $transId, (string) ($body['TransTime'] ?? ''), $amount, (string) ($body['BusinessShortCode'] ?? ''),
                $billRef, $msisdn, $payerName !== '' ? $payerName : null, $reg['id'] ?? null, $paymentId,
                $reg ? 'matched' : 'unmatched', json_encode($body, JSON_UNESCAPED_UNICODE),
            ]);

        return ['ok' => true, 'matched' => $reg !== null];
    }

    /** Admin manually links an unmatched transaction to the right student (fallback for a mistyped account number). */
    function c2b_resolve(PDO $db, int $transactionId, int $registrationId, int $adminId): array
    {
        $st = $db->prepare("SELECT * FROM c2b_transactions WHERE id = ? AND status = 'unmatched'");
        $st->execute([$transactionId]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t) return ['ok' => false, 'error' => 'That transaction was not found, or was already resolved.'];

        $regCheck = $db->prepare("SELECT id FROM registrations WHERE id = ? AND status = 'approved'");
        $regCheck->execute([$registrationId]);
        if (!$regCheck->fetchColumn()) return ['ok' => false, 'error' => 'That student registration was not found.'];

        $paymentId = (new \Models\PaymentModel($db))->recordManual(
            $registrationId,
            (float) $t['trans_amount'],
            trim((string) $t['payer_name'] . ' · ' . (string) $t['msisdn'], ' ·') ?: 'M-Pesa Paybill',
            $adminId,
            'M-Pesa Paybill · Transaction ' . $t['trans_id'] . ' (matched by admin, account typed as "' . $t['bill_ref_number'] . '")'
        );
        $db->prepare("UPDATE c2b_transactions SET status = 'matched', registration_id = ?, payment_id = ?, resolved_at = UTC_TIMESTAMP(), resolved_by = ? WHERE id = ?")
            ->execute([$registrationId, $paymentId, $adminId, $transactionId]);

        return ['ok' => true];
    }

    /** Unmatched transactions waiting for admin to resolve, newest first. */
    function c2b_unmatched(PDO $db, int $limit = 100): array
    {
        return $db->query("SELECT * FROM c2b_transactions WHERE status = 'unmatched' ORDER BY id DESC LIMIT " . max(1, $limit))->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Recent transactions for the Finance overview, newest first.
     * @param array{diploma_only?:bool, from?:string, to?:string} $filters from/to are Y-m-d dates (inclusive), in the site's local day.
     */
    function c2b_recent(PDO $db, int $limit = 50, array $filters = []): array
    {
        $where = [];
        $params = [];
        if (!empty($filters['diploma_only'])) {
            $where[] = "r.registration_no REGEXP '^DD[A-Z]+/[0-9]+/[0-9]{2}$'";
        }
        if (!empty($filters['from'])) {
            $where[] = 't.created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $where[] = 't.created_at <= ?';
            $params[] = $filters['to'] . ' 23:59:59';
        }
        $sql = "SELECT t.*, r.full_name, r.registration_no, c.qualification, c.duration_months
                FROM c2b_transactions t LEFT JOIN registrations r ON r.id = t.registration_id LEFT JOIN courses c ON c.id = r.course_id"
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY t.id DESC LIMIT ' . max(1, $limit);
        $st = $db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
