<?php
/**
 * Public payment-link (/l/{slug}) and donation (/donate/{slug}) pages.
 * Submitting creates a normal payment and hands the buyer to the checkout.
 */
declare(strict_types=1);

class LinkController
{
    public function link(string $slug): void { $this->handle($slug, 'link'); }
    public function donate(string $slug): void { $this->handle($slug, 'donation'); }

    private function handle(string $slug, string $kind): void
    {
        $l = PaymentLink::findBySlug(strtolower($slug));
        $enabled = $l && feature($l->kind === 'donation' ? 'donations' : 'links');
        if (!$l || !$enabled) { http_response_code(404); View::render('errors/404', ['title' => 'Not found'], 'checkout'); return; }
        if ($l->kind !== $kind) redirect(($l->kind === 'donation' ? '/donate/' : '/l/') . $l->slug, 301);
        $merchant = User::find((int) $l->user_id);
        $error = ''; $old = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            RateLimit::guard('link-ip:' . client_ip(), 30, 600);
            $old = array_map(fn($v) => is_string($v) ? trim($v) : '', $_POST);
            if (($old['amount'] ?? '') === 'custom') $old['amount'] = $old['custom_amount'] ?? '';
            $r = PaymentLink::pay($l, $old);
            if ($r['ok']) redirect('/checkout/' . $r['payment']->public_id);
            $error = $r['error'];
        }
        View::render($kind === 'donation' ? 'public/donate' : 'public/link', [
            'title' => $l->title, 'l' => $l, 'merchant' => $merchant, 'error' => $error, 'old' => $old,
            'active' => (bool) $l->active && $merchant && $merchant->status === 'active',
        ], 'checkout');
    }
}
