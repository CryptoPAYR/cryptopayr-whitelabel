<?php
/**
 * Scheduled maintenance, hit every 1–5 minutes:
 *   GET /cron?key=<CRON_KEY>   (or: php cron.php from the shell)
 *
 * Everything here is idempotent and safe to re-run.
 */
declare(strict_types=1);

class Cron
{
    public static function run(): array
    {
        $t0 = microtime(true);
        $out = [];
        $out['payments_updated'] = self::guarded(fn() => Payment::reconcileOpen(60));
        $out['payouts_updated']  = self::guarded(fn() => Payout::reconcileProcessing(60));
        $out['webhooks_sent']    = self::guarded(fn() => WebhookOut::drain(60));
        if (feature('invoices') || feature('subscriptions')) $out['invoices_paid'] = self::guarded(fn() => Invoice::reconcile(100));
        if (feature('subscriptions')) $out['subscriptions_billed'] = self::guarded(fn() => Subscription::runDue(50));
        $out['methods_refreshed']= self::guarded(fn() => count(CryptoPayr::methods(time() - (int) Settings::get('methods_cached_at') > 600)));
        // Hourly: upstream fee schedule + housekeeping.
        if (time() - (int) Settings::get('cron_last_sync') > 3600) {
            self::guarded(fn() => CryptoPayr::syncAccount());
            self::guarded(fn() => RateLimit::purge());
            self::guarded(fn() => Updater::check());
            self::guarded(fn() => Db::exec('DELETE FROM idempotency_keys WHERE created_at < :t', ['t' => gmdate('Y-m-d H:i:s', time() - 86400)]));
            self::guarded(fn() => Db::exec('DELETE FROM logs WHERE created_at < :t', ['t' => gmdate('Y-m-d H:i:s', time() - 90 * 86400)]));
            self::guarded(fn() => Db::exec('DELETE FROM webhook_in WHERE created_at < :t', ['t' => gmdate('Y-m-d H:i:s', time() - 90 * 86400)]));
            Settings::set('cron_last_sync', (string) time());
        }
        Settings::set('cron_last_run', (string) time());
        $out['ms'] = (int) round((microtime(true) - $t0) * 1000);
        return $out;
    }

    private static function guarded(callable $fn)
    {
        try { return $fn(); } catch (Throwable $e) { Log::error('CRON', $e->getMessage()); return null; }
    }

    public static function healthy(): bool
    {
        return (time() - (int) Settings::get('cron_last_run')) < 900;
    }
}
