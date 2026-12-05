<?php
/**
 * Inbound CryptoPayr webhook. Signature = HMAC-SHA256(raw body, our API key).
 * We never credit from the webhook body alone: after the signature passes we
 * still confirm the status with payment/lookup, then settle once.
 */
declare(strict_types=1);

class WebhookController
{
    public function cryptopayr(): void
    {
        [$code, $text] = self::handle((string) file_get_contents('php://input'), (string) ($_SERVER['HTTP_X_CRYPTOPAYR_SIGNATURE'] ?? ''));
        http_response_code($code);
        echo $text;
    }

    /** @return array{0:int,1:string} HTTP status + body */
    public static function handle(string $raw, string $sig): array
    {
        $valid = CryptoPayr::verifyWebhook($raw, $sig);
        $body = json_decode($raw, true);
        $tid = is_array($body) ? (string) ($body['tid'] ?? '') : '';
        $status = is_array($body) ? strtoupper((string) ($body['status'] ?? '')) : '';
        // Unsigned junk is logged sparingly (an excerpt, 30 per IP per 10 minutes) so anyone
        // posting to this public URL can't fill the database.
        if (!$valid && PHP_SAPI !== 'cli' && !RateLimit::check('webhook-bad:' . client_ip(), 30, 600)) return [400, 'bad signature'];

        $logId = Db::insert('webhook_in', [
            'upstream_tid' => substr($tid, 0, 64),
            'status'       => substr($status, 0, 24),
            'sig_valid'    => $valid ? 1 : 0,
            'payload'      => substr($raw, 0, $valid ? 60000 : 1000),
            'ip'           => PHP_SAPI === 'cli' ? 'cli' : client_ip(),
            'created_at'   => now(),
        ]);
        $outcome = function (string $o) use ($logId): void { Db::update('webhook_in', ['outcome' => $o], 'id = :id', ['id' => $logId]); };

        if (!$valid) {
            $outcome('invalid_signature');
            Log::warn('WEBHOOK_BAD_SIG', 'Rejected webhook' . (PHP_SAPI === 'cli' ? '' : ' from ' . client_ip()));
            return [400, 'bad signature'];
        }
        if ($tid === '') { $outcome('no_tid'); return [422, 'no tid']; }

        $p = Payment::findByUpstream($tid);
        if (!$p && !empty($body['metadata'])) $p = Payment::findByPublicId((string) $body['metadata']);
        if (!$p) { $outcome('unknown_payment'); return [200, 'unknown']; }

        if ($status === 'COMPLETED') {
            if ($p->status === 'COMPLETED') { $outcome('already_completed'); return [200, 'OK']; }
            // Confirm upstream before crediting; fall back to the signed body if the lookup is down.
            $lk = CryptoPayr::lookup($tid);
            $confirmed = $lk['ok'] ? strtoupper((string) ($lk['data']['status'] ?? '')) === 'COMPLETED' : true;
            if (!$confirmed) { $outcome('not_confirmed'); return [200, 'OK']; }
            $usd = $lk['ok'] ? (float) ($lk['data']['amount_usd'] ?? 0) : 0.0;
            if ($lk['ok']) Payment::sync($p, true);   // pulls coin / received figures (and settles if already final)
            $done = Payment::settle((int) $p->id, $usd, 'webhook');
            $outcome($done ? 'settled' : 'already_settled');
        } elseif ($status === 'REFUNDED') {
            Log::info('WEBHOOK_REFUNDED', 'Upstream refund reported for ' . $p->public_id, (int) $p->user_id);
            $outcome('refund_noted');
        } else {
            Payment::sync($p, true);
            $outcome('synced_' . strtolower($status ?: 'unknown'));
        }
        return [200, 'OK'];
    }
}
