<?php
/**
 * Transactional email. SMTP (STARTTLS / SSL, AUTH LOGIN or PLAIN) over raw
 * sockets — no dependencies — falling back to PHP mail() when no SMTP host is
 * configured. Failures never bubble up into a page or a money flow.
 */
declare(strict_types=1);

class Mailer
{
    /** Test hook: when an array, messages are captured here instead of being sent. */
    public static ?array $captured = null;

    /** @return array{ok:bool,error:string} */
    public static function send(string $to, string $subject, string $html, ?array $smtp = null): array
    {
        if (self::$captured !== null) { self::$captured[] = ['to' => $to, 'subject' => $subject, 'html' => $html]; return ['ok' => true, 'error' => '']; }
        $s = $smtp ?? [
            'host' => setting('smtp_host'), 'port' => (int) setting('smtp_port', 587), 'enc' => setting('smtp_encryption', 'tls'),
            'user' => setting('smtp_user'), 'pass' => setting('smtp_pass'),
            'from' => setting('smtp_from') ?: setting('support_email'), 'from_name' => setting('smtp_from_name') ?: setting('site_title'),
        ];
        $from = (string) ($s['from'] ?: ('noreply@' . (parse_url(wl_site_url(), PHP_URL_HOST) ?: 'localhost')));
        $fromName = (string) ($s['from_name'] ?: setting('site_title', 'Payments'));
        $text = trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>|<\/p>|<\/h\d>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));

        try {
            if ((string) $s['host'] !== '') {
                return self::smtp($s, $from, $fromName, $to, $subject, $html, $text);
            }
            $boundary = 'b' . bin2hex(random_bytes(8));
            $headers = "From: " . self::encHeader($fromName) . " <$from>\r\nReply-To: $from\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$boundary\"\r\n";
            $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$text\r\n--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$html\r\n--$boundary--";
            $ok = @mail($to, self::encHeader($subject), $body, $headers);
            return ['ok' => (bool) $ok, 'error' => $ok ? '' : 'mail() returned false'];
        } catch (Throwable $e) {
            Log::error('MAIL', $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private static function encHeader(string $s): string
    {
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private static function smtp(array $s, string $from, string $fromName, string $to, string $subject, string $html, string $text): array
    {
        $host = (string) $s['host']; $port = (int) $s['port'] ?: 587; $enc = strtolower((string) $s['enc']);
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) return ['ok' => false, 'error' => "SMTP connect failed: $errstr ($errno)"];
        stream_set_timeout($fp, 15);

        $read = function () use ($fp): array {
            $lines = [];
            while (($line = fgets($fp, 1024)) !== false) {
                $lines[] = rtrim($line);
                if (strlen($line) < 4 || $line[3] !== '-') break;
            }
            $code = (int) substr($lines[0] ?? '000', 0, 3);
            return [$code, implode("\n", $lines)];
        };
        $cmd = function (string $c, array $expect) use ($fp, $read): string {
            fwrite($fp, $c . "\r\n");
            [$code, $msg] = $read();
            if (!in_array($code, $expect, true)) throw new RuntimeException('SMTP "' . preg_replace('/^AUTH .*/', 'AUTH …', substr($c, 0, 40)) . '" failed: ' . $msg);
            return $msg;
        };

        try {
            [$code, $msg] = $read();
            if ($code !== 220) throw new RuntimeException('SMTP greeting: ' . $msg);
            $me = parse_url(wl_site_url(), PHP_URL_HOST) ?: 'localhost';
            $ehlo = $cmd('EHLO ' . $me, [250]);
            if ($enc === 'tls') {
                $cmd('STARTTLS', [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('STARTTLS negotiation failed');
                $ehlo = $cmd('EHLO ' . $me, [250]);
            }
            if ((string) $s['user'] !== '') {
                if (stripos($ehlo, 'AUTH') !== false && stripos($ehlo, 'PLAIN') !== false) {
                    $cmd('AUTH PLAIN ' . base64_encode("\0" . $s['user'] . "\0" . $s['pass']), [235]);
                } else {
                    $cmd('AUTH LOGIN', [334]);
                    $cmd(base64_encode((string) $s['user']), [334]);
                    $cmd(base64_encode((string) $s['pass']), [235]);
                }
            }
            $cmd('MAIL FROM:<' . $from . '>', [250]);
            $cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $cmd('DATA', [354]);

            $boundary = 'b' . bin2hex(random_bytes(8));
            $headers = [
                'Date: ' . date('r'),
                'From: ' . self::encHeader($fromName) . ' <' . $from . '>',
                'To: <' . $to . '>',
                'Subject: ' . self::encHeader($subject),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $me . '>',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];
            $b64 = fn(string $x) => chunk_split(base64_encode($x), 76, "\r\n");
            $body = implode("\r\n", $headers) . "\r\n\r\n"
                . "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($text)
                . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($html)
                . "--$boundary--\r\n";
            // Dot-stuffing.
            $body = preg_replace('/\r\n\./', "\r\n..", $body);
            fwrite($fp, $body . "\r\n.\r\n");
            [$code, $msg] = $read();
            if ($code !== 250) throw new RuntimeException('SMTP DATA rejected: ' . $msg);
            fwrite($fp, "QUIT\r\n");
            fclose($fp);
            return ['ok' => true, 'error' => ''];
        } catch (Throwable $e) {
            @fclose($fp);
            Log::error('SMTP', $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    // ── Templates ────────────────────────────────────────────────────────────

    private static function layout(string $title, string $bodyHtml, string $ctaText = '', string $ctaUrl = '', string $questions = 'Questions?'): string
    {
        $site = e(setting('site_title')); $color = e(Theme::brandHex()); $onColor = Theme::onColor(Theme::brandHex(), false);
        $logo = setting('logo_path') !== ''
            ? '<img src="' . e(brand_url((string) setting('logo_path'), true)) . '" alt="' . $site . '" style="max-height:40px">'
            : '<span style="display:inline-block;width:30px;height:30px;line-height:30px;text-align:center;border-radius:9px;background:' . $color . ';color:' . $onColor . ';font-weight:800;font-size:15px;vertical-align:middle">' . e(mb_strtoupper(mb_substr((string) setting('site_title'), 0, 1))) . '</span> <strong style="font-size:18px;color:#0f172a;vertical-align:middle;letter-spacing:-.2px">' . $site . '</strong>';
        $cta = $ctaText !== '' ? '<p style="margin:28px 0 8px"><a href="' . e($ctaUrl) . '" style="background:' . $color . ';color:' . $onColor . ';text-decoration:none;padding:13px 24px;border-radius:11px;display:inline-block;font-weight:700;font-size:15px">' . e($ctaText) . '</a></p>' : '';
        $support = setting('support_email') !== '' ? '<p style="color:#64748b;font-size:12px;margin:24px 0 0;padding-top:18px;border-top:1px solid #e6ebf2">' . e($questions) . ' <a href="mailto:' . e(setting('support_email')) . '" style="color:' . $color . ';text-decoration:none">' . e(setting('support_email')) . '</a></p>' : '';
        return '<!doctype html><html><body style="margin:0;background:#f4f7fb;font-family:Inter,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#334155">'
            . '<div style="height:4px;background:' . $color . '"></div>'
            . '<div style="max-width:560px;margin:36px auto;padding:0 16px">'
            . '<div style="margin:0 4px 20px">' . $logo . '</div>'
            . '<div style="background:#fff;border-radius:16px;padding:32px;border:1px solid #e6ebf2;box-shadow:0 10px 26px -20px rgba(15,23,42,.28)">'
            . '<h2 style="margin:0 0 14px;font-size:21px;color:#0f172a;letter-spacing:-.3px">' . e($title) . '</h2>'
            . '<div style="font-size:15px;line-height:1.65">' . $bodyHtml . '</div>' . $cta . $support
            . '</div><p style="text-align:center;color:#94a3b8;font-size:12px;margin-top:18px">&copy; ' . date('Y') . ' ' . $site . '</p></div></body></html>';
    }

    public static function verifyEmail(object $u): void
    {
        if (!$u->verify_token) return;
        $url = abs_url('/verify/' . $u->verify_token);
        self::send($u->email, 'Confirm your email — ' . setting('site_title'),
            self::layout('Confirm your email address', '<p>Welcome to ' . e(setting('site_title')) . '. Click the button below to activate your account.</p>', 'Confirm email', $url));
    }

    public static function resetPassword(object $u, string $token): void
    {
        $url = abs_url('/reset/' . $token);
        self::send($u->email, 'Reset your password — ' . setting('site_title'),
            self::layout('Reset your password', '<p>We received a request to reset the password for this account. The link is valid for one hour. If you did not ask for this, ignore this email.</p>', 'Choose a new password', $url));
    }

    public static function paymentReceived(object $u, object $p): void
    {
        $body = '<p>A payment on your account has been confirmed.</p><table style="font-size:14px;border-collapse:collapse">'
            . '<tr><td style="padding:4px 12px 4px 0;color:#6b7280">Payment</td><td>' . e($p->public_id) . '</td></tr>'
            . ($p->order_id !== '' ? '<tr><td style="padding:4px 12px 4px 0;color:#6b7280">Order</td><td>' . e($p->order_id) . '</td></tr>' : '')
            . '<tr><td style="padding:4px 12px 4px 0;color:#6b7280">Amount</td><td>' . e(number_format((float) $p->amount, 2) . ' ' . $p->currency) . '</td></tr>'
            . '<tr><td style="padding:4px 12px 4px 0;color:#6b7280">Credited</td><td><strong>' . e(money((float) $p->net_amount)) . '</strong></td></tr>'
            . ($p->coin !== '' ? '<tr><td style="padding:4px 12px 4px 0;color:#6b7280">Paid in</td><td>' . e(crypto_fmt($p->received_crypto ?: $p->crypto_amount) . ' ' . $p->coin) . '</td></tr>' : '')
            . '</table>';
        self::send($u->email, 'Payment received: ' . number_format((float) $p->amount, 2) . ' ' . $p->currency,
            self::layout('Payment received', $body, 'View payment', abs_url('/portal/payments/' . $p->public_id)));
    }

    public static function payoutUpdate(object $u, object $po): void
    {
        $titles = ['PROCESSING' => 'Payout on its way', 'COMPLETED' => 'Payout completed', 'REJECTED' => 'Payout returned to your balance'];
        $title = $titles[$po->status] ?? 'Payout update';
        $body = '<p>Payout <strong>' . e($po->public_id) . '</strong> of <strong>' . e(money((float) $po->amount)) . '</strong> to '
            . e($po->currency . ' / ' . $po->network) . ' address <code>' . e($po->address) . '</code> is now <strong>' . e($po->status) . '</strong>.</p>'
            . ($po->status === 'REJECTED' && $po->note !== '' ? '<p style="color:#b91c1c">' . e($po->note) . '</p>' : '')
            . ($po->status === 'COMPLETED' && $po->tx_hash !== '' ? '<p>Reference: <code>' . e($po->tx_hash) . '</code></p>' : '');
        self::send($u->email, $title . ' — ' . money((float) $po->amount), self::layout($title, $body, 'View payouts', abs_url('/portal/payouts')));
    }

    /** Payment request to the customer, in the site's checkout language. */
    public static function customerInvoice(object $p, string $merchantName): array
    {
        if ($p->customer_email === '') return ['ok' => false, 'error' => 'No customer email'];
        return Lang::forCustomerEmail(function () use ($p, $merchantName) {
            $vars = ['merchant' => $merchantName, 'amount' => number_format((float) $p->amount, 2) . ' ' . $p->currency, 'desc' => $p->description];
            $body = '<p>' . e(t($p->description !== '' ? 'em.req_body_for' : 'em.req_body', $vars)) . '</p><p>' . e(t('em.inv_crypto')) . '</p>';
            return self::send($p->customer_email, t('em.req_subject', $vars),
                self::layout(t('em.req_title'), $body, t('em.req_cta'), Payment::checkoutUrl($p), t('em.questions')));
        });
    }

    /** Hosted-invoice email to the customer, in the site's checkout language. */
    public static function invoice(object $inv, string $merchantName): array
    {
        if ($inv->customer_email === '') return ['ok' => false, 'error' => 'No customer email'];
        return Lang::forCustomerEmail(function () use ($inv, $merchantName) {
            $total = number_format((float) $inv->total, 2) . ' ' . $inv->currency;
            $body = '<p>' . e(t('em.inv_body', ['merchant' => $merchantName, 'number' => $inv->number, 'amount' => $total])) . '</p>'
                . ($inv->due_date ? '<p style="color:#64748b">' . e(t('inv.due', ['date' => $inv->due_date])) . '</p>' : '')
                . '<p>' . e(t('em.inv_crypto')) . '</p>';
            return self::send($inv->customer_email, t('em.inv_subject', ['number' => $inv->number, 'merchant' => $merchantName]),
                self::layout(t('inv.invoice') . ' ' . $inv->number, $body, t('em.inv_cta'), Invoice::url($inv), t('em.questions')));
        });
    }

    public static function test(array $smtp, string $to): array
    {
        return self::send($to, 'SMTP test — ' . setting('site_title', 'White-label'), self::layout('SMTP works', '<p>This is a test message from your installation. Email delivery is configured correctly.</p>'), $smtp);
    }
}
