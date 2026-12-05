<?php
/**
 * Browser sessions for merchants and admins.
 */
declare(strict_types=1);

class Auth
{
    private static ?object $user = null;
    private static bool $loaded = false;

    /** Forget the per-request cache (tests switch identities within one process). */
    public static function reset(): void
    {
        self::$user = null; self::$loaded = false;
    }

    public static function user(): ?object
    {
        if (self::$loaded) return self::$user;
        self::$loaded = true;
        $id = (int) ($_SESSION['uid'] ?? 0);
        if ($id <= 0) return null;
        $u = User::find($id);
        if (!$u || $u->status !== 'active') { self::logout(); return null; }
        self::$user = $u;
        return $u;
    }

    public static function id(): int
    {
        return (int) (self::user()->id ?? 0);
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()->role ?? '') === 'admin';
    }

    public static function login(object $u): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
        $_SESSION['uid'] = (int) $u->id;
        unset($_SESSION['csrf']);
        self::$user = $u; self::$loaded = true;
        Db::update('users', ['last_login_at' => now(), 'last_ip' => client_ip()], 'id = :id', ['id' => (int) $u->id]);
    }

    public static function logout(): void
    {
        self::$user = null; self::$loaded = true;
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /** Verify email + password; null on failure. Rate-limited per IP + per account. */
    public static function attempt(string $email, string $password): ?object
    {
        $email = strtolower(trim($email));
        if (!RateLimit::check('login-ip:' . client_ip(), 20, 600)) return null;
        if (!RateLimit::check('login-acct:' . $email, 8, 600)) return null;
        $u = User::findByEmail($email);
        // Unknown email: still pay for one hash, so response time doesn't reveal which emails have accounts.
        if (!$u) password_verify($password, self::dummyHash());
        if (!$u || !password_verify($password, $u->password_hash)) {
            Log::warn('LOGIN_FAILED', 'Bad credentials for ' . $email);
            return null;
        }
        if ($u->status !== 'active') return null;
        if (password_needs_rehash($u->password_hash, PASSWORD_DEFAULT)) {
            User::setPassword((int) $u->id, $password);
        }
        return $u;
    }

    /** A throwaway hash at the same cost as real ones (made once, then kept in settings). */
    private static function dummyHash(): string
    {
        $h = (string) Settings::get('dummy_hash');
        if ($h === '' || password_needs_rehash($h, PASSWORD_DEFAULT)) {
            $h = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            Settings::set('dummy_hash', $h);
        }
        return $h;
    }

    /** Gate for portal pages. */
    public static function requireUser(): object
    {
        $u = self::user();
        if (!$u) {
            $_SESSION['after_login'] = (string) ($_SERVER['REQUEST_URI'] ?? '');
            redirect('/login');
        }
        if (!(int) $u->email_verified && Settings::bool('require_email_verify')) {
            redirect('/verify-notice');
        }
        return $u;
    }

    public static function requireAdmin(): object
    {
        $u = self::requireUser();
        if ($u->role !== 'admin') {
            http_response_code(403);
            View::render('errors/403', ['title' => 'Forbidden'], 'portal');
            wl_stop();
        }
        if (Settings::bool('require_admin_2fa') && !TwoFactor::enabled($u)) {
            flash('warning', 'Two-factor authentication is required for admin accounts. Set it up below to open the admin panel.');
            redirect('/portal/settings#security');
        }
        return $u;
    }

    /**
     * Bearer auth for the endpoints that also take a test key (payment create /
     * lookup / cancel / list / test-complete). Returns [user, isTest].
     */
    public static function apiUserOrTest(): array
    {
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (preg_match('/Bearer\s+(wl_test_\S+)/i', (string) $auth, $m)) {
            RateLimit::guard('api-ip:' . client_ip(), 600, 60);   // above the per-key 300, so one server can use its full allowance
            if (!feature('test_mode')) api_error('Test mode is not available on this account', 403);
            $u = User::findByTestKey($m[1]);
            if (!$u) api_error('Invalid test key', 401);
            RateLimit::guard('api-user:' . $u->id, 300, 60);
            return [$u, true];
        }
        return [self::apiUser(), false];
    }

    /** Bearer-key auth for the merchant API. */
    public static function apiUser(bool $withdrawal = false): object
    {
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (!preg_match('/Bearer\s+(\S+)/i', (string) $auth, $m)) {
            api_error($withdrawal ? 'Missing withdrawal key' : 'Missing API key', 401);
        }
        $key = $m[1];
        RateLimit::guard('api-ip:' . client_ip(), 600, 60);   // above the per-key 300, so one server can use its full allowance
        if ($withdrawal) {
            if (!str_starts_with($key, 'wl_wk_')) api_error('Use your wl_wk_ withdrawal key for this endpoint, not the API key', 401);
            $u = User::findByWithdrawalKey($key);
            if (!$u) api_error('Invalid withdrawal key', 401);
        } else {
            if (str_starts_with($key, 'wl_test_')) api_error('This endpoint needs your live wl_live_ key; test keys only work for payments', 401);
            $u = User::findByApiKey($key);
            if (!$u) api_error('Invalid API key', 401);
        }
        RateLimit::guard('api-user:' . $u->id, 300, 60);
        return $u;
    }
}
