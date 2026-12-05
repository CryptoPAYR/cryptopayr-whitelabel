<?php
declare(strict_types=1);

class AuthController
{
    public function login(): void
    {
        if (Auth::check()) redirect(Auth::isAdmin() ? '/admin' : '/portal');
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            $u = Auth::attempt((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
            if ($u && TwoFactor::enabled($u)) {
                // Password was right; the session is not signed in until the second factor is.
                if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
                $_SESSION['2fa_pending'] = ['uid' => (int) $u->id, 'at' => time()];
                redirect('/login/2fa');
            }
            if ($u) $this->finishLogin($u);
            $error = 'Invalid email or password.';
        }
        View::render('auth/login', ['title' => 'Sign in', 'error' => $error], 'auth');
    }

    /** Second step for accounts with two-factor on: an authenticator code or a backup code. */
    public function twoFactor(): void
    {
        $pending = $_SESSION['2fa_pending'] ?? null;
        $u = is_array($pending) && time() - (int) $pending['at'] < 600 ? User::find((int) $pending['uid']) : null;
        if (!$u || $u->status !== 'active' || !TwoFactor::enabled($u)) {
            unset($_SESSION['2fa_pending']);
            flash('warning', 'Please sign in again.');
            redirect('/login');
        }
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            if (TwoFactor::verifyLogin($u, (string) ($_POST['code'] ?? ''))) {
                unset($_SESSION['2fa_pending']);
                $this->finishLogin(User::find((int) $u->id));
            }
            Log::warn('2FA_FAILED', $u->email, (int) $u->id);
            $error = 'That code did not work. Check the time on your phone, or use a backup code.';
        }
        View::render('auth/2fa', ['title' => 'Two-factor authentication', 'error' => $error], 'auth');
    }

    private function finishLogin(object $u): never
    {
        Auth::login($u);
        Log::info('LOGIN', $u->email, (int) $u->id);
        $after = (string) ($_SESSION['after_login'] ?? '');
        unset($_SESSION['after_login']);
        $base = wl_base_path();
        if ($after !== '' && str_starts_with($after, ($base ?: '') . '/') && !str_contains($after, '//')) {
            header('Location: ' . $after); wl_stop();
        }
        redirect($u->role === 'admin' ? '/admin' : '/portal');
    }

    public function register(): void
    {
        if (Auth::check()) redirect('/portal');
        if (!Settings::bool('registration_open')) {
            View::render('auth/closed', ['title' => 'Registration closed'], 'auth');
            return;
        }
        $error = ''; $old = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            RateLimit::guard('register-ip:' . client_ip(), 10, 3600);
            $old = ['name' => trim((string) ($_POST['name'] ?? '')), 'business_name' => trim((string) ($_POST['business_name'] ?? '')), 'email' => trim((string) ($_POST['email'] ?? '')), 'website' => trim((string) ($_POST['website'] ?? ''))];
            $pw = (string) ($_POST['password'] ?? '');
            if (!empty($_POST['website_url'])) { $error = 'Spam check failed.'; } // honeypot
            elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid email address.';
            elseif (strlen($pw) < 8) $error = 'Password must be at least 8 characters.';
            elseif ($pw !== (string) ($_POST['password2'] ?? '')) $error = 'Passwords do not match.';
            elseif ($old['website'] !== '' && !http_url($old['website'])) $error = 'Website must be a full URL (https://…).';
            elseif (empty($_POST['agree']) && (setting('terms_url') !== '')) $error = 'Please accept the terms.';
            elseif (User::findByEmail($old['email'])) $error = 'An account with that email already exists.';
            else {
                $verify = Settings::bool('require_email_verify') && setting('smtp_host') !== '';
                $id = User::create($old + ['password' => $pw, 'email_verified' => $verify ? 0 : 1]);
                $u = User::find($id);
                Log::info('REGISTER', $u->email, $id);
                if ($verify) Mailer::verifyEmail($u);
                Auth::login($u);
                redirect($verify ? '/verify-notice' : '/portal');
            }
        }
        View::render('auth/register', ['title' => 'Create account', 'error' => $error, 'old' => $old], 'auth');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }

    public function verify(string $token): void
    {
        $token = preg_replace('/[^a-f0-9]/', '', $token);
        $u = $token !== '' ? Db::one('SELECT * FROM users WHERE verify_token = :t', ['t' => $token]) : null;
        if (!$u) { View::render('auth/message', ['title' => 'Invalid link', 'heading' => 'Invalid or expired link', 'text' => 'This confirmation link is no longer valid.'], 'auth'); return; }
        Db::update('users', ['email_verified' => 1, 'verify_token' => null, 'updated_at' => now()], 'id = :id', ['id' => (int) $u->id]);
        Log::info('EMAIL_VERIFIED', $u->email, (int) $u->id);
        // Confirms the address only. It does not sign anyone in: a link that logs in would skip
        // 2FA, and could sign a victim into an attacker's account (login CSRF).
        flash('success', 'Email confirmed. Welcome aboard!');
        redirect(Auth::check() ? '/portal' : '/login');
    }

    public function verifyNotice(): void
    {
        $u = Auth::user();
        if (!$u) redirect('/login');
        if ((int) $u->email_verified || !Settings::bool('require_email_verify')) redirect('/portal');
        $sent = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            if (RateLimit::check('verify-resend:' . $u->id, 3, 900)) {
                if (!$u->verify_token) { Db::update('users', ['verify_token' => bin2hex(random_bytes(24))], 'id = :id', ['id' => (int) $u->id]); $u = User::find((int) $u->id); }
                Mailer::verifyEmail($u); $sent = true;
            }
        }
        View::render('auth/verify-notice', ['title' => 'Confirm your email', 'user' => $u, 'sent' => $sent], 'auth');
    }

    public function forgot(): void
    {
        $done = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            RateLimit::guard('forgot-ip:' . client_ip(), 10, 3600);
            $u = User::findByEmail((string) ($_POST['email'] ?? ''));
            if ($u && $u->status === 'active') {
                $token = bin2hex(random_bytes(24));
                Db::update('users', ['reset_token' => hash('sha256', $token), 'reset_expires' => gmdate('Y-m-d H:i:s', time() + 3600)], 'id = :id', ['id' => (int) $u->id]);
                Mailer::resetPassword($u, $token);
            }
            $done = true; // same answer whether or not the account exists
        }
        View::render('auth/forgot', ['title' => 'Reset password', 'done' => $done], 'auth');
    }

    public function reset(string $token): void
    {
        $token = preg_replace('/[^a-f0-9]/', '', $token);
        $u = $token !== '' ? Db::one('SELECT * FROM users WHERE reset_token = :t AND reset_expires > :n', ['t' => hash('sha256', $token), 'n' => now()]) : null;
        if (!$u) { View::render('auth/message', ['title' => 'Invalid link', 'heading' => 'Invalid or expired link', 'text' => 'Request a new password reset link.'], 'auth'); return; }
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            $pw = (string) ($_POST['password'] ?? '');
            if (strlen($pw) < 8) $error = 'Password must be at least 8 characters.';
            elseif ($pw !== (string) ($_POST['password2'] ?? '')) $error = 'Passwords do not match.';
            else {
                User::setPassword((int) $u->id, $pw);
                Log::info('PASSWORD_RESET', $u->email, (int) $u->id);
                Auth::logout();
                flash('success', 'Password updated. Sign in with your new password.');
                redirect('/login');
            }
        }
        View::render('auth/reset', ['title' => 'Choose a new password', 'error' => $error, 'token' => $token], 'auth');
    }
}
