<?php
/**
 * Shared <head>: Bootstrap 5 (CDN) + the app.css design layer + themes.css
 * variations. Brand tokens come from the active colour preset (Theme), the
 * style knobs ride on <html> as data-wl-* attributes.
 */
$siteTitle = setting('site_title', 'Crypto Payments');
$brand = Theme::brandHex();
$theme = $_COOKIE['wl_theme'] ?? setting('default_theme', 'light');
$theme = $theme === 'dark' ? 'dark' : 'light';
$favicon = setting('favicon_path') !== '' ? brand_url((string) setting('favicon_path')) : (setting('logo_path') !== '' ? brand_url((string) setting('logo_path')) : '');
?>
<!doctype html>
<html lang="<?= e($htmlLang ?? 'en') ?>" data-bs-theme="<?= e($theme) ?>"<?= Theme::attrString() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? '') !== '' && ($title ?? '') !== $siteTitle ? $title . ' · ' . $siteTitle : $siteTitle) ?></title>
<meta name="robots" content="<?= !empty($indexable) ? 'index,follow' : 'noindex,nofollow' ?>">
<meta name="theme-color" content="<?= e($brand) ?>">
<?php if ($favicon !== ''): ?><link rel="icon" href="<?= e($favicon) ?>"><?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="<?= e(Theme::fontsUrl()) ?>" rel="stylesheet" id="wl-fonts">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= e(url('/assets/css/app.css')) ?>?v=<?= WL_VERSION ?>" rel="stylesheet">
<link href="<?= e(url('/assets/css/themes.css')) ?>?v=<?= WL_VERSION ?>" rel="stylesheet">
<style id="wl-brand-vars"><?= Theme::brandCss() ?></style>
<?php if (setting('custom_css') !== ''): ?><style id="wl-custom-css"><?= setting('custom_css') ?></style><?php endif; ?>
<?= setting('custom_head_html') /* admin-supplied, output as-is by design */ ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<?= View::$head ?>
</head>
