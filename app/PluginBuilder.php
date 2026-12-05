<?php
/**
 * Builds merchant plugins branded for THIS site: the templates under
 * app/plugin-templates/ (PHP ones end in .tpl so nothing lints or runs them
 * unrendered) get the site's name, a derived slug / PHP identifier
 * and this install's public URL baked in, and are zipped on the fly. A
 * merchant installs the zip and only has to paste their API key.
 */
declare(strict_types=1);

class PluginBuilder
{
    public const PLUGINS = [
        'woocommerce' => ['WooCommerce', 'WordPress / WooCommerce store — classic and block checkout.', 'bi-cart3'],
        'whmcs'       => ['WHMCS', 'Hosting and billing: a "Pay now" button on every unpaid invoice.', 'bi-hdd-stack'],
        'php'         => ['PHP client', 'One file, no Composer: create payments and verify webhooks from any PHP app.', 'bi-filetype-php'],
    ];

    /** Names derived from the site title, safe for file names, PHP identifiers and constants. */
    public static function names(?string $title = null): array
    {
        // The title lands in PHP/JS comments and strings of code merchants run: strip anything
        // that could close a comment or a PHP block, and control characters.
        $title = str_replace(['*/', '/*', '<?', '?>', '`'], '', (string) ($title ?? setting('site_title', 'Crypto Payments')));
        $title = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $title));
        $ascii = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: '');
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');
        if ($slug === '' || !preg_match('/^[a-z]/', $slug)) $slug = 'crypto-' . ($slug !== '' ? $slug : 'gateway');
        $slug = substr($slug, 0, 40);
        $id = str_replace('-', '_', $slug);
        $class = str_replace(' ', '', ucwords(str_replace('_', ' ', $id)));
        return [
            '{{BRAND}}'     => $title !== '' ? $title : 'Crypto Payments',
            '{{BRAND_PHP}}' => str_replace(['\\', "'"], ['\\\\', "\\'"], $title !== '' ? $title : 'Crypto Payments'),
            '{{SLUG}}'      => $slug,
            '{{ID}}'        => $id,
            '{{CLASS}}'     => $class,
            '{{CONST}}'     => strtoupper($id),
            '{{BASE}}'      => self::safeBase(),
            '{{VERSION}}'   => WL_VERSION,
        ];
    }

    /** This site's URL, only if it is a plain http(s) URL (it is embedded in quoted code). */
    private static function safeBase(): string
    {
        $u = rtrim(wl_site_url(), '/');
        return preg_match('#^https?://[A-Za-z0-9.\-]+(:\d+)?(/[A-Za-z0-9._~\-/%]*)?$#', $u) ? $u : 'https://example.com';
    }

    public static function fileName(string $type): string
    {
        $n = self::names();
        return $n['{{SLUG}}'] . '-' . $type . '.zip';
    }

    /** Build the zip into a temp file and return its path (caller deletes it). */
    public static function build(string $type): string
    {
        if (!isset(self::PLUGINS[$type])) throw new InvalidArgumentException('Unknown plugin');
        $dir = WL_APP . '/plugin-templates/' . $type;
        $map = self::names();
        $root = $map['{{SLUG}}'] . '-' . $type;
        $tmp = tempnam(sys_get_temp_dir(), 'wlplg');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot create zip');
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) continue;
            $rel = substr($file->getPathname(), strlen($dir) + 1);
            $rel = preg_replace('/\.tpl$/', '', strtr(str_replace('\\', '/', $rel), $map));   // x.php.tpl → x.php
            // WHMCS files must land in the store's own modules/ tree, so no wrapper folder for them.
            $path = $type === 'whmcs' ? $rel : $root . '/' . $rel;
            $zip->addFromString($path, strtr((string) file_get_contents($file->getPathname()), $map));
        }
        $zip->close();
        return $tmp;
    }
}
