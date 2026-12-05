<?php
/**
 * Admin panel (users.role = 'admin').
 */
declare(strict_types=1);

class AdminController
{
    private function gate(): object
    {
        $u = Auth::requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();
        return $u;
    }

    public function dashboard(): void
    {
        $admin = $this->gate();
        $upstream = CryptoPayr::balance();
        $owed = Wallet::totals();
        $upAvail = $upstream['ok'] ? (float) ($upstream['data']['available'] ?? 0) : null;
        $upPending = $upstream['ok'] ? (float) ($upstream['data']['pending'] ?? 0) : null;
        $fees = Db::one("SELECT COALESCE(SUM(fee_platform),0) AS f, COALESCE(SUM(fee_upstream),0) AS fu FROM payments WHERE status='COMPLETED'");
        $pfees = (float) Db::val("SELECT COALESCE(SUM(fee_platform),0) FROM payouts WHERE status IN ('PROCESSING','COMPLETED')");
        View::render('admin/dashboard', [
            'title'     => 'Admin',
            'user'      => $admin,
            'upstream'  => $upstream,
            'upAvail'   => $upAvail,
            'upPending' => $upPending,
            'owed'      => $owed,
            'float'     => $upAvail !== null ? round($upAvail - $owed['available'], 2) : null,
            'earned'    => ['payments' => (float) $fees->f, 'payouts' => $pfees, 'upstream' => (float) $fees->fu],
            'vol'       => Payment::volumeStats(),
            'series'    => Payment::dailySeries(30),
            'merchants' => User::count("role <> 'admin'"),
            'newToday'  => User::count('created_at >= :d', ['d' => gmdate('Y-m-d 00:00:00')]),
            'openPayouts' => Payout::countAll('PROCESSING'),
            'recent'    => Payment::listAll([], 8),
            'cronOk'    => Cron::healthy(),
            'cronLast'  => (int) Settings::get('cron_last_run'),
            'errors'    => Db::all("SELECT * FROM logs WHERE level = 'error' ORDER BY id DESC LIMIT 5"),
        ], 'admin');
    }

    public function merchants(): void
    {
        $this->gate();
        $q = trim((string) ($_GET['q'] ?? ''));
        $pg = View::pager(User::count($q !== '' ? '(email LIKE :q OR name LIKE :q2 OR business_name LIKE :q3)' : '1=1', $q !== '' ? ['q' => "%$q%", 'q2' => "%$q%", 'q3' => "%$q%"] : []), 30);
        View::render('admin/merchants', ['title' => 'Merchants', 'q' => $q, 'pg' => $pg, 'rows' => User::list($q, $pg['per'], $pg['offset'])], 'admin');
    }

    public function merchant(string $id): void
    {
        $admin = $this->gate();
        $m = User::find((int) $id);
        if (!$m) { http_response_code(404); View::render('errors/404', ['title' => 'Not found'], 'admin'); return; }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $a = (string) ($_POST['action'] ?? '');
            if ($a === 'fees') {
                $n = fn($k) => ($_POST[$k] ?? '') === '' ? null : number_format(max(0, min(100, (float) $_POST[$k])), 3, '.', '');
                Db::update('users', ['fee_percent' => $n('fee_percent'), 'fee_fixed' => ($_POST['fee_fixed'] ?? '') === '' ? null : number_format(max(0, (float) $_POST['fee_fixed']), 2, '.', ''), 'payout_fee_percent' => $n('payout_fee_percent'), 'notes' => substr((string) ($_POST['notes'] ?? ''), 0, 5000), 'updated_at' => now()], 'id = :id', ['id' => (int) $m->id]);
                flash('success', 'Fees saved.');
            } elseif ($a === 'status') {
                $st = ($_POST['status'] ?? '') === 'banned' ? 'banned' : 'active';
                if ((int) $m->id === (int) $admin->id) flash('danger', 'You cannot ban yourself.');
                else { Db::update('users', ['status' => $st, 'updated_at' => now()], 'id = :id', ['id' => (int) $m->id]); Log::info('ADMIN_STATUS', $m->email . ' → ' . $st, (int) $m->id); flash('success', 'Status updated.'); }
            } elseif ($a === 'role') {
                $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'merchant';
                if ((int) $m->id === (int) $admin->id) flash('danger', 'You cannot change your own role.');
                else { Db::update('users', ['role' => $role, 'updated_at' => now()], 'id = :id', ['id' => (int) $m->id]); Log::info('ADMIN_ROLE', $m->email . ' → ' . $role, (int) $m->id); flash('success', 'Role updated.'); }
            } elseif ($a === 'verify') {
                Db::update('users', ['email_verified' => 1, 'verify_token' => null], 'id = :id', ['id' => (int) $m->id]); flash('success', 'Email marked verified.');
            } elseif ($a === 'adjust') {
                $delta = (float) ($_POST['delta'] ?? 0); $note = trim((string) ($_POST['note'] ?? ''));
                if ($note === '') flash('danger', 'A note is required for a balance adjustment.');
                elseif (Wallet::adjust((int) $m->id, $delta, $note, (int) $admin->id)) { Log::info('ADMIN_ADJUST', $m->email . ' ' . ($delta > 0 ? '+' : '') . number_format($delta, 2) . ': ' . $note, (int) $m->id); flash('success', 'Balance adjusted.'); }
                else flash('danger', 'Adjustment refused (would go negative or zero amount).');
            } elseif ($a === 'reset_2fa') {
                TwoFactor::disable((int) $m->id, 'admin ' . $admin->email);
                flash('success', 'Two-factor authentication reset. The user can sign in with their password and set it up again.');
            } elseif ($a === 'password') {
                $pw = (string) ($_POST['password'] ?? '');
                if (strlen($pw) < 8) flash('danger', 'Password must be at least 8 characters.');
                else { User::setPassword((int) $m->id, $pw); Log::info('ADMIN_PASSWORD', 'Password set by admin for ' . $m->email, (int) $m->id); flash('success', 'Password set.'); }
            }
            redirect('/admin/merchants/' . $m->id);
        }
        View::render('admin/merchant', [
            'title' => $m->email, 'm' => $m,
            'bal' => Wallet::balance((int) $m->id), 'stats' => User::stats((int) $m->id),
            'payments' => Payment::listFor((int) $m->id, [], 10), 'payouts' => Payout::listFor((int) $m->id, 10),
            'ledger' => Wallet::history((int) $m->id, 15),
        ], 'admin');
    }

    public function payments(): void
    {
        $this->gate();
        $f = ['status' => (string) ($_GET['status'] ?? ''), 'q' => trim((string) ($_GET['q'] ?? '')), 'merchant' => (int) ($_GET['merchant'] ?? 0)];
        $pg = View::pager(Payment::countAll($f), 30);
        View::render('admin/payments', ['title' => 'Payments', 'f' => $f, 'pg' => $pg, 'rows' => Payment::listAll($f, $pg['per'], $pg['offset'])], 'admin');
    }

    public function payment(string $id): void
    {
        $this->gate();
        $p = Payment::findByPublicId($id);
        if (!$p) { http_response_code(404); View::render('errors/404', ['title' => 'Not found'], 'admin'); return; }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $a = (string) ($_POST['action'] ?? '');
            if ($a === 'sync') { Payment::sync($p, true); flash('success', 'Synced with CryptoPayr.'); }
            elseif ($a === 'recheck') { $r = Payment::recheck($p); flash('info', $r['message'] ?: ('Status: ' . $r['status'])); }
            elseif ($a === 'cancel') { $r = Payment::cancel($p); flash($r['ok'] ? 'success' : 'danger', $r['ok'] ? 'Cancelled.' : $r['error']); }
            elseif ($a === 'resend_webhook') { $h = WebhookOut::forPayment((int) $p->id); if ($h) { WebhookOut::resend((int) $h[0]->id); flash('success', 'Webhook re-sent.'); } }
            redirect('/admin/payments/' . $p->public_id);
        }
        $m = User::find((int) $p->user_id);
        View::render('admin/payment', ['title' => $p->public_id, 'p' => $p, 'm' => $m, 'hooks' => WebhookOut::forPayment((int) $p->id), 'inbound' => Db::all('SELECT * FROM webhook_in WHERE upstream_tid = :t ORDER BY id DESC', ['t' => $p->upstream_tid])], 'admin');
    }

    public function payouts(): void
    {
        $admin = $this->gate();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $po = Payout::find((int) ($_POST['id'] ?? 0));
            $a = (string) ($_POST['action'] ?? '');
            if (!$po) flash('danger', 'Payout not found.');
            elseif ($a === 'sync') { $f = Payout::sync($po); flash('info', 'Status: ' . $f->status); }
            elseif ($a === 'complete' || $a === 'reject') {
                $ok = Payout::adminResolve((int) $po->id, $a === 'complete' ? 'COMPLETED' : 'REJECTED', (int) $admin->id, (string) ($_POST['note'] ?? ''));
                flash($ok ? 'success' : 'danger', $ok ? 'Payout resolved.' : 'Only a PROCESSING payout can be resolved.');
            }
            redirect('/admin/payouts' . (!empty($_POST['status']) ? '?status=' . urlencode((string) $_POST['status']) : ''));
        }
        $st = strtoupper((string) ($_GET['status'] ?? ''));
        $pg = View::pager(Payout::countAll($st), 30);
        View::render('admin/payouts', ['title' => 'Payouts', 'status' => $st, 'pg' => $pg, 'rows' => Payout::listAll($st, $pg['per'], $pg['offset'])], 'admin');
    }

    public function settings(): void
    {
        $admin = $this->gate();
        $tab = (string) ($_GET['tab'] ?? 'branding');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $a = (string) ($_POST['action'] ?? '');
            $tab = $a;
            if ($a === 'branding') {
                $siteUrl = trim((string) ($_POST['site_url'] ?? ''));
                if ($siteUrl !== '' && !preg_match('#^https?://[^/\s]+#i', $siteUrl)) { flash('danger', 'Site URL must start with http:// or https://'); redirect('/admin/settings?tab=branding'); }
                Settings::setMany([
                    'site_title'    => substr(trim((string) ($_POST['site_title'] ?? '')), 0, 80) ?: 'Crypto Payments',
                    'site_tagline'  => substr(trim((string) ($_POST['site_tagline'] ?? '')), 0, 160),
                    'site_url'      => rtrim($siteUrl, '/'),
                    'support_email' => filter_var((string) ($_POST['support_email'] ?? ''), FILTER_VALIDATE_EMAIL) ? (string) $_POST['support_email'] : '',
                    'footer_text'   => substr(trim((string) ($_POST['footer_text'] ?? '')), 0, 300),
                    'terms_url'     => http_url((string) ($_POST['terms_url'] ?? '')) ? (string) $_POST['terms_url'] : '',
                    'privacy_url'   => http_url((string) ($_POST['privacy_url'] ?? '')) ? (string) $_POST['privacy_url'] : '',
                    'welcome_html'  => substr((string) ($_POST['welcome_html'] ?? ''), 0, 5000),
                ]);
                foreach (['logo' => 'logo_path', 'favicon' => 'favicon_path'] as $field => $key) {
                    if (!empty($_FILES[$field]['tmp_name'])) {
                        $r = $this->storeImage($_FILES[$field], $field);
                        if ($r['ok']) Settings::set($key, $r['path']); else flash('danger', ucfirst($field) . ': ' . $r['error']);
                    }
                    if (!empty($_POST['remove_' . $field])) Settings::set($key, '');
                }
                flash('success', 'Branding saved.');
            } elseif ($a === 'appearance') {
                Settings::setMany(Theme::sanitize($_POST));
                flash('success', 'Appearance saved.');
            } elseif ($a === 'update_now') {
                $l = Updater::check(true);
                $tab = 'features';
                if (!Settings::bool('update_check')) flash('warning', 'Update checks are switched off.');
                elseif (!$l) flash('warning', 'Could not reach the update server right now.');
                else flash(Updater::available() ? 'info' : 'success', Updater::available() ? 'Version ' . $l['version'] . ' is available.' : 'You are on the latest version (' . WL_VERSION . ').');
            } elseif ($a === 'custom_code') {
                $clip = fn($k) => substr(str_replace("\r\n", "\n", (string) ($_POST[$k] ?? '')), 0, 20000);
                Settings::setMany([
                    'custom_css'         => preg_replace('#</\s*style#i', '', $clip('custom_css')),
                    'custom_head_html'   => $clip('custom_head_html'),
                    'custom_footer_html' => $clip('custom_footer_html'),
                ]);
                Log::info('CUSTOM_CODE', 'custom CSS/HTML updated by ' . $admin->email);
                flash('success', 'Custom code saved.');
                $tab = 'appearance';
            } elseif ($a === 'features') {
                $pairs = [];
                foreach (['links', 'donations', 'invoices', 'subscriptions', 'pos', 'test_mode', 'plugins'] as $f) $pairs['feature_' . $f] = !empty($_POST['feature_' . $f]) ? '1' : '0';
                $pairs['require_admin_2fa'] = !empty($_POST['require_admin_2fa']) ? '1' : '0';
                $pairs['update_check'] = !empty($_POST['update_check']) ? '1' : '0';
                $lang = (string) ($_POST['default_lang'] ?? 'auto');
                $pairs['default_lang'] = $lang === 'auto' || isset(Lang::LANGS[$lang]) ? $lang : 'auto';
                if ($pairs['require_admin_2fa'] === '1' && !TwoFactor::enabled($admin)) {
                    $pairs['require_admin_2fa'] = '0';
                    flash('warning', 'Turn on two-factor for your own account first (My merchant portal → Settings), otherwise you would lock yourself out.');
                }
                Settings::setMany($pairs);
                flash('success', 'Features saved.');
            } elseif ($a === 'fees') {
                $pct = fn($k, $max = 50) => number_format(max(0, min($max, (float) ($_POST[$k] ?? 0))), 3, '.', '');
                Settings::setMany([
                    'fee_percent'        => $pct('fee_percent'),
                    'fee_fixed'          => number_format(max(0, (float) ($_POST['fee_fixed'] ?? 0)), 2, '.', ''),
                    'payout_fee_percent' => $pct('payout_fee_percent'),
                    'min_payout_usd'     => number_format(max(1, (float) ($_POST['min_payout_usd'] ?? 10)), 2, '.', ''),
                    'min_payment_usd'    => number_format(max(0.01, (float) ($_POST['min_payment_usd'] ?? 1)), 2, '.', ''),
                    'max_payment_usd'    => number_format(max(0, (float) ($_POST['max_payment_usd'] ?? 0)), 2, '.', ''),
                    'default_currency'   => preg_match('/^[A-Z]{3}$/', strtoupper((string) ($_POST['default_currency'] ?? 'USD'))) ? strtoupper((string) $_POST['default_currency']) : 'USD',
                    'registration_open'  => !empty($_POST['registration_open']) ? '1' : '0',
                    'require_email_verify' => !empty($_POST['require_email_verify']) ? '1' : '0',
                ]);
                flash('success', 'Fees & limits saved.');
            } elseif ($a === 'smtp') {
                Settings::setMany([
                    'smtp_host'       => substr(trim((string) ($_POST['smtp_host'] ?? '')), 0, 190),
                    'smtp_port'       => (string) max(1, min(65535, (int) ($_POST['smtp_port'] ?? 587))),
                    'smtp_encryption' => in_array($_POST['smtp_encryption'] ?? '', ['tls', 'ssl', 'none'], true) ? (string) $_POST['smtp_encryption'] : 'tls',
                    'smtp_user'       => substr(trim((string) ($_POST['smtp_user'] ?? '')), 0, 190),
                    'smtp_pass'       => ($_POST['smtp_pass'] ?? '') === '' ? (string) Settings::get('smtp_pass') : (string) $_POST['smtp_pass'],
                    'smtp_from'       => filter_var((string) ($_POST['smtp_from'] ?? ''), FILTER_VALIDATE_EMAIL) ? (string) $_POST['smtp_from'] : '',
                    'smtp_from_name'  => substr(trim((string) ($_POST['smtp_from_name'] ?? '')), 0, 80),
                ]);
                flash('success', 'SMTP saved.');
                if (!empty($_POST['test_to']) && filter_var($_POST['test_to'], FILTER_VALIDATE_EMAIL)) {
                    Settings::flush();
                    $r = Mailer::send((string) $_POST['test_to'], 'SMTP test — ' . setting('site_title'), '<p>Email delivery works.</p>');
                    flash($r['ok'] ? 'success' : 'danger', $r['ok'] ? 'Test email sent.' : ('Test failed: ' . $r['error']));
                }
            } elseif ($a === 'sync_upstream') {
                $r = CryptoPayr::syncAccount();
                flash($r['ok'] ? 'success' : 'danger', $r['ok'] ? 'CryptoPayr account synced.' : ('Sync failed: ' . $r['error']));
                CryptoPayr::methods(true);
                $tab = 'cryptopayr';
            }
            redirect('/admin/settings?tab=' . $tab);
        }
        View::render('admin/settings', [
            'title' => 'Settings', 'tab' => $tab, 's' => Settings::all(),
            'account' => CryptoPayr::account(), 'balance' => CryptoPayr::balance(),
            'cronKey' => (string) wl_config('CRON_KEY', ''), 'cronOk' => Cron::healthy(),
            'nCoins' => count(CryptoPayr::methods()),
        ], 'admin');
    }

    private function storeImage(array $file, string $kind): array
    {
        if (($file['error'] ?? 1) !== UPLOAD_ERR_OK) return ['ok' => false, 'error' => 'Upload failed'];
        if ($file['size'] > 2 * 1024 * 1024) return ['ok' => false, 'error' => 'Max 2 MB'];
        $mime = (string) (mime_content_type($file['tmp_name']) ?: '');
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/svg+xml' => 'svg', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico'][$mime] ?? '';
        if ($ext === '') return ['ok' => false, 'error' => 'Use PNG, JPG, GIF, WEBP, SVG or ICO'];
        if ($ext === 'svg') {
            $svg = (string) file_get_contents($file['tmp_name']);
            if (preg_match('/<script|on[a-z]+\s*=|javascript:|<foreignObject/i', $svg)) return ['ok' => false, 'error' => 'SVG contains scripting'];
        } elseif ($ext !== 'ico' && !@getimagesize($file['tmp_name'])) {
            return ['ok' => false, 'error' => 'Not a valid image'];
        }
        $dir = WL_ROOT . '/uploads';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return ['ok' => false, 'error' => 'uploads/ is not writable'];
        $name = $kind . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) return ['ok' => false, 'error' => 'Could not save file'];
        return ['ok' => true, 'path' => '/brand/' . $name];
    }

    public function logs(): void
    {
        $this->gate();
        $level = (string) ($_GET['level'] ?? ''); $q = trim((string) ($_GET['q'] ?? ''));
        $w = []; $p = [];
        if (in_array($level, ['info', 'warn', 'error'], true)) { $w[] = 'level = :l'; $p['l'] = $level; }
        if ($q !== '') { $w[] = '(event LIKE :q OR message LIKE :q2)'; $p['q'] = "%$q%"; $p['q2'] = "%$q%"; }
        $where = $w ? implode(' AND ', $w) : '1=1';
        $pg = View::pager((int) Db::val('SELECT COUNT(*) FROM logs WHERE ' . $where, $p), 50);
        View::render('admin/logs', ['title' => 'Logs', 'level' => $level, 'q' => $q, 'pg' => $pg, 'rows' => Db::all('SELECT * FROM logs WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], $p)], 'admin');
    }

    public function webhooks(): void
    {
        $this->gate();
        $pgIn = View::pager((int) Db::val('SELECT COUNT(*) FROM webhook_in'), 25);
        View::render('admin/webhooks', [
            'title' => 'Webhooks',
            'inbound' => Db::all('SELECT * FROM webhook_in ORDER BY id DESC LIMIT ' . $pgIn['per'] . ' OFFSET ' . $pgIn['offset']),
            'pg' => $pgIn,
            'outbound' => Db::all('SELECT w.*, u.email FROM webhook_out w JOIN users u ON u.id = w.user_id ORDER BY w.id DESC LIMIT 25'),
            'url' => CryptoPayr::webhookUrl(),
        ], 'admin');
    }
}
