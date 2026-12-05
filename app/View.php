<?php
/**
 * Minimal template renderer: views/<name>.php inside views/layout/<layout>.php.
 */
declare(strict_types=1);

class View
{
    /** Extra markup a view wants in the layout's <head> / before </body>. */
    public static string $head = '';
    public static string $foot = '';

    public static function render(string $view, array $vars = [], string $layout = 'public'): void
    {
        $content = self::partial($view, $vars);
        $vars['content'] = $content;
        echo self::partial('layout/' . $layout, $vars);
    }

    public static function partial(string $view, array $vars = []): string
    {
        $file = WL_ROOT . '/views/' . $view . '.php';
        if (!is_file($file)) throw new RuntimeException('View not found: ' . $view);
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } finally {
            $out = (string) ob_get_clean();
        }
        return $out;
    }

    /** Simple pager: ['page','per','total','pages','offset'] */
    public static function pager(int $total, int $per = 25): array
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $pages = max(1, (int) ceil($total / $per));
        $page = min($page, $pages);
        return ['page' => $page, 'per' => $per, 'total' => $total, 'pages' => $pages, 'offset' => ($page - 1) * $per];
    }

    public static function pagerHtml(array $pg): string
    {
        if ($pg['pages'] <= 1) return '';
        $qs = $_GET; $mk = function (int $p) use ($qs): string { $qs['page'] = $p; return '?' . http_build_query($qs); };
        $h = '<nav><ul class="pagination pagination-sm mb-0">';
        $h .= '<li class="page-item' . ($pg['page'] <= 1 ? ' disabled' : '') . '"><a class="page-link" href="' . e($mk(max(1, $pg['page'] - 1))) . '">&laquo;</a></li>';
        $start = max(1, $pg['page'] - 3); $end = min($pg['pages'], $pg['page'] + 3);
        for ($i = $start; $i <= $end; $i++) {
            $h .= '<li class="page-item' . ($i === $pg['page'] ? ' active' : '') . '"><a class="page-link" href="' . e($mk($i)) . '">' . $i . '</a></li>';
        }
        $h .= '<li class="page-item' . ($pg['page'] >= $pg['pages'] ? ' disabled' : '') . '"><a class="page-link" href="' . e($mk(min($pg['pages'], $pg['page'] + 1))) . '">&raquo;</a></li>';
        return $h . '</ul></nav>';
    }
}
