<?php
/**
 * Tiny pattern router. Routes are "METHOD /path/{param}" → [Class, method].
 */
declare(strict_types=1);

class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, callable|array $handler): void
    {
        $regex = '#^' . preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[^/]+)', $pattern) . '/?$#';
        $this->routes[] = [strtoupper($method), $regex, $handler];
    }

    public function get(string $p, callable|array $h): void { $this->add('GET', $p, $h); }
    public function post(string $p, callable|array $h): void { $this->add('POST', $p, $h); }
    public function any(string $p, callable|array $h): void { $this->add('*', $p, $h); }

    public static function path(): string
    {
        $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = wl_base_path();
        if ($base !== '' && str_starts_with($uri, $base)) $uri = substr($uri, strlen($base));
        $uri = '/' . trim(rawurldecode($uri), '/');
        return $uri === '' ? '/' : $uri;
    }

    public function dispatch(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = self::path();
        $allowed = false;
        foreach ($this->routes as [$m, $regex, $handler]) {
            if (!preg_match($regex, $path, $mm)) continue;
            $allowed = true;
            if ($m !== '*' && $m !== $method) continue;
            $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
            if (is_array($handler)) {
                [$class, $fn] = $handler;
                (new $class())->$fn(...array_values($params));
            } else {
                $handler(...array_values($params));
            }
            return;
        }
        if ($allowed) {
            http_response_code(405);
            if (wl_wants_json()) api_error('Method not allowed', 405);
            View::render('errors/405', ['title' => 'Method not allowed']);
            return;
        }
        http_response_code(404);
        if (wl_wants_json()) api_error('Not found', 404);
        View::render('errors/404', ['title' => t('err.404_title')]);
    }
}
