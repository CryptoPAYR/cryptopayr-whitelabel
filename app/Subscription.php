<?php
/**
 * Recurring billing. Crypto can't be pulled from a wallet, so every period the
 * cron raises an invoice from the plan and emails it; the customer pays it
 * like any invoice. The billing date is claimed with a conditional UPDATE
 * before the invoice is made, so two cron runs can never bill a period twice,
 * and it advances from the previous due date (no drift). A cron that was down
 * for a while bills once and skips ahead rather than sending a pile of invoices.
 */
declare(strict_types=1);

class Subscription
{
    public const UNITS = ['day' => 'day', 'week' => 'week', 'month' => 'month', 'year' => 'year'];

    public static function plans(int $userId, bool $activeOnly = false): array
    {
        return Db::all('SELECT * FROM subscription_plans WHERE user_id = :u' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY id DESC', ['u' => $userId]);
    }

    public static function plan(int $userId, string $pid): ?object
    {
        return Db::one('SELECT * FROM subscription_plans WHERE public_id = :p AND user_id = :u', ['p' => $pid, 'u' => $userId]);
    }

    public static function listFor(int $userId, int $limit = 100): array
    {
        return Db::all('SELECT s.*, p.name AS plan_name, p.amount, p.currency, p.interval_unit, p.interval_count FROM subscriptions s JOIN subscription_plans p ON p.id = s.plan_id WHERE s.user_id = :u ORDER BY s.id DESC LIMIT ' . (int) $limit, ['u' => $userId]);
    }

    public static function find(int $userId, string $pid): ?object
    {
        return Db::one('SELECT * FROM subscriptions WHERE public_id = :p AND user_id = :u', ['p' => $pid, 'u' => $userId]);
    }

    public static function describe(object $plan): string
    {
        $n = (int) $plan->interval_count;
        $unit = (string) $plan->interval_unit;
        return number_format((float) $plan->amount, 2) . ' ' . $plan->currency . ' every ' . ($n === 1 ? $unit : $n . ' ' . $unit . 's');
    }

    public static function createPlan(object $merchant, array $in): array
    {
        $name = substr(trim((string) ($in['name'] ?? '')), 0, 120);
        $amount = round((float) str_replace(',', '.', (string) ($in['amount'] ?? 0)), 2);
        $currency = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($in['currency'] ?? 'USD')));
        $unit = (string) ($in['interval_unit'] ?? 'month');
        $count = max(1, min(24, (int) ($in['interval_count'] ?? 1)));
        if ($name === '') return ['ok' => false, 'error' => 'Name the plan.'];
        if ($amount <= 0) return ['ok' => false, 'error' => 'Enter the price per period.'];
        if (strlen($currency) !== 3 || !isset(self::UNITS[$unit])) return ['ok' => false, 'error' => 'Pick a currency and a billing period.'];
        $id = Db::insert('subscription_plans', [
            'public_id' => public_id('plan'), 'user_id' => (int) $merchant->id, 'name' => $name,
            'amount' => number_format($amount, 2, '.', ''), 'currency' => $currency,
            'interval_unit' => $unit, 'interval_count' => $count, 'active' => 1, 'created_at' => now(),
        ]);
        return ['ok' => true, 'id' => $id];
    }

    public static function subscribe(object $merchant, object $plan, array $in): array
    {
        $email = trim((string) ($in['customer_email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Enter the customer\'s email — invoices are sent there.'];
        $start = trim((string) ($in['start_date'] ?? ''));
        $startTs = $start !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) ? strtotime($start . ' 00:00:00 UTC') : time();
        if ($startTs === false || $startTs < strtotime('today UTC')) $startTs = time();
        $id = Db::insert('subscriptions', [
            'public_id' => public_id('sub'), 'user_id' => (int) $merchant->id, 'plan_id' => (int) $plan->id,
            'customer_name' => substr(trim((string) ($in['customer_name'] ?? '')), 0, 120), 'customer_email' => substr($email, 0, 190),
            'status' => 'active', 'next_billing_at' => gmdate('Y-m-d H:i:s', $startTs), 'anchor_day' => (int) gmdate('j', $startTs), 'created_at' => now(),
        ]);
        return ['ok' => true, 'id' => $id];
    }

    public static function cancel(object $sub): void
    {
        Db::update('subscriptions', ['status' => 'cancelled', 'cancelled_at' => now()], 'id = :id', ['id' => (int) $sub->id]);
    }

    /**
     * Next billing timestamp after $fromTs for this plan's interval. Months and years keep the
     * subscription's billing day ($anchorDay), clamped to short months: a plan started on the
     * 31st bills Feb 28/29, then Mar 31 again — never drifting to the 3rd like strtotime('+1 month').
     */
    public static function advance(int $fromTs, object $plan, ?int $anchorDay = null): int
    {
        $n = max(1, (int) $plan->interval_count);
        $unit = (string) $plan->interval_unit;
        if ($unit !== 'month' && $unit !== 'year') return (int) strtotime('+' . $n . ' ' . $unit . ($n > 1 ? 's' : ''), $fromTs);
        $months = $unit === 'year' ? 12 * $n : $n;
        $y = (int) gmdate('Y', $fromTs); $m = (int) gmdate('n', $fromTs) + $months;
        $y += intdiv($m - 1, 12); $m = ($m - 1) % 12 + 1;
        $day = min(max(1, $anchorDay ?? (int) gmdate('j', $fromTs)), (int) gmdate('t', gmmktime(0, 0, 0, $m, 1, $y)));
        return gmmktime((int) gmdate('G', $fromTs), (int) gmdate('i', $fromTs), (int) gmdate('s', $fromTs), $m, $day, $y);
    }

    /** Cron: raise and email invoices for every subscription that is due. */
    public static function runDue(int $max = 50): int
    {
        $n = 0;
        $due = Db::all("SELECT * FROM subscriptions WHERE status = 'active' AND next_billing_at <= :n ORDER BY next_billing_at LIMIT " . (int) $max, ['n' => now()]);
        foreach ($due as $sub) {
            $plan = Db::one('SELECT * FROM subscription_plans WHERE id = :id', ['id' => (int) $sub->plan_id]);
            $m = User::find((int) $sub->user_id);
            if (!$plan || !$m || $m->status !== 'active') continue;
            $period = strtotime($sub->next_billing_at . ' UTC');
            $anchor = $sub->anchor_day !== null ? (int) $sub->anchor_day : null;
            $next = self::advance($period, $plan, $anchor);
            while ($next <= time()) $next = self::advance($next, $plan, $anchor);   // cron was down: bill once, skip ahead
            // Claim this period first: a second cron run sees a different next_billing_at and bills nothing.
            $claimed = Db::exec('UPDATE subscriptions SET next_billing_at = :new WHERE id = :id AND next_billing_at = :old AND status = :st',
                ['new' => gmdate('Y-m-d H:i:s', $next), 'id' => (int) $sub->id, 'old' => $sub->next_billing_at, 'st' => 'active']);
            if ($claimed !== 1) continue;
            try {
                $label = $plan->name . ' — ' . gmdate('M j, Y', $period) . ' to ' . gmdate('M j, Y', $next - 86400);
                $invId = Invoice::create($m, [
                    'customer_name'  => $sub->customer_name,
                    'customer_email' => $sub->customer_email,
                    'currency'       => $plan->currency,
                    'total'          => $plan->amount,
                    'notes'          => 'Subscription ' . $sub->public_id,
                    'due_date'       => gmdate('Y-m-d', $period + 7 * 86400),
                ], [['description' => substr($label, 0, 255), 'quantity' => '1.00', 'unit_price' => $plan->amount, 'amount' => $plan->amount]], (int) $sub->id);
                Invoice::send(Invoice::find($invId));
                Db::update('subscriptions', ['last_invoice_id' => $invId], 'id = :id', ['id' => (int) $sub->id]);
                $n++;
            } catch (Throwable $e) {
                Log::error('SUBSCRIPTION_BILL', $sub->public_id . ': ' . $e->getMessage(), (int) $sub->user_id);
            }
        }
        return $n;
    }

    public static function planToApi(object $pl): array
    {
        return [
            'id'             => $pl->public_id,
            'name'           => $pl->name,
            'amount'         => (float) $pl->amount,
            'currency'       => $pl->currency,
            'interval_unit'  => $pl->interval_unit,
            'interval_count' => (int) $pl->interval_count,
            'summary'        => self::describe($pl),
            'active'         => (bool) $pl->active,
            'subscribers'    => (int) Db::val("SELECT COUNT(*) FROM subscriptions WHERE plan_id = :p AND status = 'active'", ['p' => (int) $pl->id]),
            'created_at'     => iso_time($pl->created_at),
        ];
    }

    public static function toApi(object $sub): array
    {
        $pl = Db::one('SELECT * FROM subscription_plans WHERE id = :id', ['id' => (int) $sub->plan_id]);
        $inv = $sub->last_invoice_id ? Db::val('SELECT public_id FROM invoices WHERE id = :id', ['id' => (int) $sub->last_invoice_id]) : null;
        return [
            'id'              => $sub->public_id,
            'status'          => $sub->status,
            'plan'            => $pl ? ['id' => $pl->public_id, 'name' => $pl->name, 'amount' => (float) $pl->amount, 'currency' => $pl->currency, 'summary' => self::describe($pl)] : null,
            'customer_name'   => $sub->customer_name,
            'customer_email'  => $sub->customer_email,
            'next_billing_at' => $sub->status === 'active' ? iso_time($sub->next_billing_at) : null,
            'last_invoice_id' => $inv ?: null,
            'created_at'      => iso_time($sub->created_at),
            'cancelled_at'    => iso_time($sub->cancelled_at),
        ];
    }
}
