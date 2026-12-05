<?php
/**
 * Reusable payment links (/l/{slug}) and donation pages (/donate/{slug}).
 * Each visit that submits mints an ordinary Payment (source 'link' or
 * 'donation', metadata = the link's public id) and sends the buyer to the
 * normal checkout — no second money path.
 */
declare(strict_types=1);

class PaymentLink
{
    public const KINDS = ['link', 'donation'];

    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM payment_links WHERE id = :id', ['id' => $id]);
    }

    public static function findBySlug(string $slug): ?object
    {
        if (!preg_match('/^[a-z0-9-]{3,64}$/', $slug)) return null;
        return Db::one('SELECT * FROM payment_links WHERE slug = :s', ['s' => $slug]);
    }

    public static function listFor(int $userId): array
    {
        return Db::all('SELECT * FROM payment_links WHERE user_id = :u ORDER BY id DESC', ['u' => $userId]);
    }

    /** Collected so far: completed payments raised from this link. */
    public static function stats(object $l): array
    {
        $r = Db::one("SELECT COUNT(*) AS n, COALESCE(SUM(amount_usd), 0) AS vol FROM payments WHERE user_id = :u AND metadata = :m AND status = 'COMPLETED'",
            ['u' => (int) $l->user_id, 'm' => $l->public_id]);
        return ['paid' => (int) ($r->n ?? 0), 'volume' => (float) ($r->vol ?? 0)];
    }

    public static function url(object $l): string
    {
        return abs_url(($l->kind === 'donation' ? '/donate/' : '/l/') . $l->slug);
    }

    /** Validate + normalise the portal form. Returns [data, error]. */
    public static function clean(array $in): array
    {
        $kind = in_array($in['kind'] ?? '', self::KINDS, true) ? (string) $in['kind'] : 'link';
        $title = substr(trim((string) ($in['title'] ?? '')), 0, 120);
        if ($title === '') return [null, 'Give the link a title.'];
        $currency = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($in['currency'] ?? 'USD')));
        if (strlen($currency) !== 3) return [null, 'Pick a currency.'];
        $open = $kind === 'donation' || ($in['amount_type'] ?? 'fixed') === 'open';
        $amount = null;
        if (!$open) {
            $amount = round((float) ($in['amount'] ?? 0), 2);
            if ($amount <= 0) return [null, 'Enter the amount, or choose "customer enters the amount".'];
        }
        $success = trim((string) ($in['success_url'] ?? ''));
        if ($success !== '' && !safe_public_url($success)) return [null, 'Redirect URL must be a public http(s) URL.'];
        $suggested = [];
        foreach (preg_split('/[\s,;]+/', (string) ($in['suggested'] ?? '')) as $v) {
            $v = round((float) str_replace(',', '.', $v), 2);
            if ($v > 0) $suggested[] = rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
        }
        return [[
            'kind'          => $kind,
            'title'         => $title,
            'description'   => substr(trim((string) ($in['description'] ?? '')), 0, 1000),
            'amount'        => $amount === null ? null : number_format($amount, 2, '.', ''),
            'currency'      => $currency,
            'min_amount'    => number_format(max(0, (float) ($in['min_amount'] ?? 0)), 2, '.', ''),
            'suggested'     => implode(',', array_slice(array_unique($suggested), 0, 6)),
            'success_url'   => substr($success, 0, 500),
            'collect_email' => !empty($in['collect_email']) ? 1 : 0,
        ], null];
    }

    public static function create(object $merchant, array $data): int
    {
        return Db::insert('payment_links', $data + [
            'public_id'  => public_id('plink'),
            'user_id'    => (int) $merchant->id,
            'slug'       => self::newSlug($data['title']),
            'active'     => 1,
            'uses'       => 0,
            'created_at' => now(),
        ]);
    }

    public static function update(object $l, array $data): void
    {
        Db::update('payment_links', $data + ['updated_at' => now()], 'id = :id', ['id' => (int) $l->id]);
    }

    private static function newSlug(string $title): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: '')), '-');
        $base = substr($base !== '' ? $base : 'pay', 0, 40);
        do {
            $slug = $base . '-' . strtolower(substr(bin2hex(random_bytes(4)), 0, 6));
        } while (self::findBySlug($slug));
        return $slug;
    }

    /** Suggested amounts for a donation page (defaults when the merchant set none). */
    public static function suggestions(object $l): array
    {
        $s = array_values(array_filter(array_map('floatval', explode(',', (string) $l->suggested))));
        return $s ?: [5, 10, 25, 50];
    }

    /**
     * A buyer submitted the link page: mint the payment.
     * Returns ['ok'=>true,'payment'=>row] or ['ok'=>false,'error'=>translated message].
     */
    public static function pay(object $l, array $in): array
    {
        $m = User::find((int) $l->user_id);
        if (!$l->active || !$m || $m->status !== 'active') return ['ok' => false, 'error' => t('lk.inactive')];
        $amount = $l->amount !== null ? (float) $l->amount : round((float) str_replace(',', '.', (string) ($in['amount'] ?? '')), 2);
        if ($amount <= 0) return ['ok' => false, 'error' => t('lk.amount_invalid')];
        // The site's limits are in USD: compared here (translated) for USD links; other
        // currencies are checked by Payment::create on upstream's USD valuation.
        $usd = $l->currency === 'USD';
        $min = max((float) $l->min_amount, $usd ? Settings::float('min_payment_usd') : 0.0);
        if ($l->amount === null && $amount < $min) return ['ok' => false, 'error' => t('lk.amount_min', ['amount' => number_format($min, 2) . ' ' . $l->currency])];
        $max = $usd ? Settings::float('max_payment_usd') : 0.0;
        if ($max > 0 && $amount > $max) return ['ok' => false, 'error' => t('lk.amount_max', ['amount' => number_format($max, 2) . ' ' . $l->currency])];
        $email = trim((string) ($in['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => t('lk.email_invalid')];

        $desc = $l->title;
        if ($l->kind === 'donation') {
            $who = substr(trim(strip_tags((string) ($in['name'] ?? ''))), 0, 60);
            $msg = substr(trim(strip_tags((string) ($in['message'] ?? ''))), 0, 120);
            $desc = substr($l->title . ($who !== '' ? ' — ' . $who : '') . ($msg !== '' ? ': ' . $msg : ''), 0, 255);
        }
        $r = Payment::create($m, [
            'amount'         => $amount,
            'currency'       => $l->currency,
            'description'    => $desc,
            'customer_email' => $email,
            'order_id'       => strtoupper($l->kind === 'donation' ? 'DON' : 'LINK') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
            'metadata'       => $l->public_id,
            'success_url'    => (string) $l->success_url,
        ], $l->kind);
        if (!$r['ok']) return ['ok' => false, 'error' => (int) ($r['code'] ?? 0) === 422 ? $r['error'] : t('lk.error')];
        Db::exec('UPDATE payment_links SET uses = uses + 1 WHERE id = :id', ['id' => (int) $l->id]);
        return $r;
    }

    public static function toApi(object $l): array
    {
        $st = self::stats($l);
        return [
            'id'            => $l->public_id,
            'kind'          => $l->kind,
            'title'         => $l->title,
            'description'   => $l->description,
            'amount'        => $l->amount === null ? null : (float) $l->amount,
            'currency'      => $l->currency,
            'min_amount'    => (float) $l->min_amount,
            'suggested'     => $l->kind === 'donation' ? self::suggestions($l) : [],
            'success_url'   => $l->success_url !== '' ? $l->success_url : null,
            'collect_email' => (bool) $l->collect_email,
            'active'        => (bool) $l->active,
            'url'           => self::url($l),
            'uses'          => (int) $l->uses,
            'paid'          => $st['paid'],
            'volume_usd'    => round($st['volume'], 2),
            'created_at'    => iso_time($l->created_at),
        ];
    }
}
