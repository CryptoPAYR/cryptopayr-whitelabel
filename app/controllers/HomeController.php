<?php
declare(strict_types=1);

class HomeController
{
    public function index(): void
    {
        if (Auth::check()) redirect(Auth::isAdmin() ? '/admin' : '/portal');
        $methods = CryptoPayr::methods();
        $nets = [];
        foreach ($methods as $m) foreach (($m['networks'] ?? []) as $n) $nets[(string) ($n['network'] ?? '')] = true;
        unset($nets['']);
        View::render('public/home', [
            'title'  => setting('site_title'),
            'indexable' => true,
            'coins'  => array_slice($methods, 0, 12),
            'allCoins' => $methods,
            'payable'  => array_column(Payout::coins(), 'ticker'),
            'ncoins' => count($methods),
            'nnets'  => count($nets),
        ], 'public');
    }

    public function docs(): void
    {
        $u = Auth::user();
        View::render('public/docs', [
            'title'   => 'API documentation',
            'apiKey'  => $u ? $u->api_key : 'wl_live_YOUR_KEY',
            'coins'   => CryptoPayr::methods(),
        ], $u ? 'portal' : 'public');
    }

    // Machine-readable API description for this site (see OpenApi). Public, like /docs.

    private function specHeaders(string $type, string $download = ''): void
    {
        header('Content-Type: ' . $type . '; charset=utf-8');
        header('Access-Control-Allow-Origin: *');   // lets online editors / Swagger UI load it
        header('Cache-Control: public, max-age=300');
        if ($download !== '') header('Content-Disposition: attachment; filename="' . $download . '"');
    }

    private function fileSlug(): string
    {
        $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) setting('site_title', 'payments'))), '-');
        return $s !== '' ? substr($s, 0, 40) : 'payments';
    }

    public function openapiJson(): void
    {
        $this->specHeaders('application/json');
        echo OpenApi::json();
        wl_stop();
    }

    public function openapiYaml(): void
    {
        $this->specHeaders('application/yaml');
        echo OpenApi::yaml();
        wl_stop();
    }

    /** Postman collection. A signed-in merchant gets their own keys pre-filled. */
    public function postman(): void
    {
        $u = Auth::user();
        $this->specHeaders('application/json', $this->fileSlug() . '.postman_collection.json');
        if ($u) header('Cache-Control: private, no-store');
        echo json_encode(OpenApi::postman($u && ($u->role ?? '') !== 'admin' ? $u : null), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        wl_stop();
    }

    /** Serve an uploaded brand asset (logo / favicon) from the private uploads folder. */
    public function upload(string $file): void
    {
        $file = basename($file);
        if (!preg_match('/^[a-z0-9_\-]+\.(png|jpg|jpeg|gif|svg|webp|ico)$/i', $file)) { http_response_code(404); wl_stop(); }
        $path = WL_ROOT . '/uploads/' . $file;
        if (!is_file($path)) { http_response_code(404); wl_stop(); }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'webp' => 'image/webp', 'ico' => 'image/x-icon'][$ext];
        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=86400');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        wl_stop();
    }
}
