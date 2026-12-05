<?php
/**
 * Look & feel. A colour preset (brand, accent, neutral tone) plus independent
 * style knobs — typography, corners, cards, background, sidebar, header, hero,
 * checkout, buttons, density. Every knob becomes a data-wl-* attribute on
 * <html>; assets/css/themes.css does the rest, so a new variation is CSS only.
 *
 * The first option of every knob and the "emerald" preset reproduce the
 * original design exactly, so upgrading changes nothing until the admin picks
 * something else.
 */
declare(strict_types=1);

class Theme
{
    /** brand = light-mode colour, dark = dark-mode colour ('' = derived), accent = gradient partner ('' = darker brand). */
    public const PRESETS = [
        'emerald'  => ['label' => 'Emerald',       'brand' => '#08a05a', 'dark' => '',        'accent' => '',        'tone' => 'slate'],
        'ruby'     => ['label' => 'Ruby Red',      'brand' => '#c8102e', 'dark' => '#f04660', 'accent' => '#7a0019', 'tone' => 'rose'],
        'sapphire' => ['label' => 'Sapphire',      'brand' => '#1d4ed8', 'dark' => '#6b93ff', 'accent' => '#1e3a8a', 'tone' => 'navy'],
        'amethyst' => ['label' => 'Amethyst',      'brand' => '#7c3aed', 'dark' => '#a78bfa', 'accent' => '#c026d3', 'tone' => 'violet'],
        'ocean'    => ['label' => 'Ocean',         'brand' => '#0e7490', 'dark' => '#22c1d6', 'accent' => '#1d4ed8', 'tone' => 'slate'],
        'amber'    => ['label' => 'Amber',         'brand' => '#b45309', 'dark' => '#f5a524', 'accent' => '#9a3412', 'tone' => 'stone'],
        'sunset'   => ['label' => 'Sunset',        'brand' => '#ea580c', 'dark' => '#fb7a3c', 'accent' => '#db2777', 'tone' => 'stone'],
        'graphite' => ['label' => 'Graphite',      'brand' => '#18181b', 'dark' => '#f4f4f5', 'accent' => '#52525b', 'tone' => 'zinc'],
        'custom'   => ['label' => 'Custom colour', 'brand' => '',        'dark' => '',        'accent' => '',        'tone' => 'slate'],
    ];

    /** Google Fonts families per typography pack; the matching font stacks live in themes.css. */
    public const FONTS = [
        'grotesk'   => 'family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@600;700&family=JetBrains+Mono:wght@400;600',
        'geometric' => 'family=Manrope:wght@400;500;600;700;800&family=Sora:wght@600;700&family=JetBrains+Mono:wght@400;600',
        'editorial' => 'family=DM+Sans:wght@400;500;600;700;800&family=Fraunces:wght@600;700&family=DM+Mono:wght@400;500',
        'technical' => 'family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Sans+Condensed:wght@600;700&family=IBM+Plex+Mono:wght@400;600',
        'friendly'  => 'family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Outfit:wght@600;700&family=Fira+Code:wght@400;600',
    ];

    /** setting key => [label, [value => label]]. First option = default. */
    public const KNOBS = [
        'ui_font'     => ['Typography', ['grotesk' => 'Grotesk', 'geometric' => 'Geometric', 'editorial' => 'Editorial', 'technical' => 'Technical', 'friendly' => 'Friendly']],
        'ui_radius'   => ['Corners', ['soft' => 'Soft', 'sharp' => 'Sharp', 'round' => 'Round']],
        'ui_surface'  => ['Cards', ['outlined' => 'Outlined', 'elevated' => 'Elevated', 'flat' => 'Flat', 'glass' => 'Glass']],
        'ui_backdrop' => ['Background', ['grid' => 'Glow + grid', 'aurora' => 'Aurora', 'dots' => 'Dots', 'lines' => 'Lines', 'plain' => 'Plain']],
        'ui_buttons'  => ['Buttons', ['solid' => 'Solid', 'gradient' => 'Gradient', 'soft' => 'Soft']],
        'ui_sidebar'  => ['Dashboard sidebar', ['light' => 'Standard', 'brand' => 'Brand colour', 'ink' => 'Dark', 'floating' => 'Floating']],
        'ui_header'   => ['Website header', ['glass' => 'Glass', 'solid' => 'Solid', 'brand' => 'Brand colour']],
        'ui_hero'     => ['Homepage hero', ['split' => 'Split', 'centered' => 'Centered']],
        'ui_checkout' => ['Checkout', ['card' => 'Card', 'banner' => 'Brand banner', 'minimal' => 'Minimal']],
        'ui_density'  => ['Density', ['comfortable' => 'Comfortable', 'compact' => 'Compact']],
    ];

    public const DEFAULT_BRAND = '#08a05a';

    /**
     * Active preset. Installs from before presets existed have no theme_preset
     * row: a non-default brand_color means they picked their own colour, so they
     * stay on it as "custom".
     */
    public static function preset(): string
    {
        $p = (string) setting('theme_preset', '');
        if (isset(self::PRESETS[$p])) return $p;
        return strtolower(self::customColor()) === self::DEFAULT_BRAND ? 'emerald' : 'custom';
    }

    public static function customColor(): string
    {
        $c = (string) setting('brand_color', self::DEFAULT_BRAND);
        return self::validHex($c) ? strtolower($c) : self::DEFAULT_BRAND;
    }

    public static function knob(string $key): string
    {
        $opts = self::KNOBS[$key][1] ?? [];
        $v = (string) setting($key, '');
        return isset($opts[$v]) ? $v : (string) array_key_first($opts);
    }

    /** data-wl-* attributes for <html>. */
    public static function attrs(): array
    {
        $p = self::preset();
        $a = ['data-wl-preset' => $p, 'data-wl-tone' => self::PRESETS[$p]['tone']];
        foreach (array_keys(self::KNOBS) as $k) $a['data-wl-' . substr($k, 3)] = self::knob($k);
        return $a;
    }

    public static function attrString(): string
    {
        $out = '';
        foreach (self::attrs() as $k => $v) $out .= ' ' . $k . '="' . e($v) . '"';
        return $out;
    }

    public static function fontsUrl(?string $pack = null): string
    {
        $pack = $pack ?? self::knob('ui_font');
        return 'https://fonts.googleapis.com/css2?' . (self::FONTS[$pack] ?? self::FONTS['grotesk']) . '&display=swap';
    }

    /** Light-mode brand hex of a preset (emails, theme-color meta). */
    public static function brandHex(?string $preset = null, ?string $custom = null): string
    {
        $preset = $preset ?? self::preset();
        if ($preset === 'custom' || !isset(self::PRESETS[$preset])) return $custom ?? self::customColor();
        return self::PRESETS[$preset]['brand'];
    }

    /**
     * Every colour token the stylesheet reads, for light and dark mode.
     * @return array{light: array<string,string>, dark: array<string,string>}
     */
    public static function tokens(?string $preset = null, ?string $custom = null): array
    {
        $preset = $preset ?? self::preset();
        $def = self::PRESETS[$preset] ?? self::PRESETS['emerald'];
        $brand = self::brandHex($preset, $custom);
        $explicitDark = $preset !== 'custom' && $def['dark'] !== '';
        $dark = $explicitDark ? $def['dark'] : self::mix($brand, '#ffffff', 0.16);
        $namedAccent = $preset !== 'custom' && $def['accent'] !== '';
        $accent = $namedAccent ? $def['accent'] : self::mix($brand, '#000000', 0.14);
        $darkHover = $explicitDark ? self::mix($dark, '#000000', 0.14) : $brand;
        // A named accent is lifted for dark backgrounds; a derived one follows the hover shade, as before.
        $darkAccent = $namedAccent ? self::mix($accent, '#ffffff', 0.22) : $darkHover;

        return [
            'light' => [
                '--wl-brand' => $brand, '--wl-brand-rgb' => self::rgb($brand),
                '--wl-brand-dark' => self::mix($brand, '#000000', 0.14), '--wl-on-brand' => self::onColor($brand, false),
                '--wl-accent' => $accent, '--wl-accent-rgb' => self::rgb($accent),
            ],
            'dark' => [
                '--wl-brand' => $dark, '--wl-brand-rgb' => self::rgb($dark),
                // Hover/pressed: original behaviour (base colour) unless the preset names its own dark shade.
                '--wl-brand-dark' => $darkHover,
                '--wl-on-brand' => self::onColor($dark, true),
                '--wl-accent' => $darkAccent, '--wl-accent-rgb' => self::rgb($darkAccent),
            ],
        ];
    }

    public static function brandCss(?string $preset = null, ?string $custom = null): string
    {
        $t = self::tokens($preset, $custom);
        $decl = function (array $vars): string {
            $s = '';
            foreach ($vars as $k => $v) $s .= $k . ':' . $v . ';';
            return $s;
        };
        return ':root,[data-bs-theme=light]{' . $decl($t['light']) . '}[data-bs-theme=dark]{' . $decl($t['dark']) . '}';
    }

    /** Swatch colours for the preset picker: brand, accent, page background. */
    public static function swatch(string $preset, string $custom): array
    {
        $t = self::tokens($preset, $custom)['light'];
        $bg = ['slate' => '#f4f7fb', 'rose' => '#fbf5f6', 'navy' => '#f3f6fc', 'violet' => '#f7f5fd', 'stone' => '#faf7f2', 'zinc' => '#f4f4f5'];
        return ['brand' => $t['--wl-brand'], 'accent' => $t['--wl-accent'], 'bg' => $bg[self::PRESETS[$preset]['tone']] ?? '#f4f7fb'];
    }

    /** Validate posted appearance fields into setting rows. Unknown values fall back to defaults. */
    public static function sanitize(array $in): array
    {
        $preset = (string) ($in['theme_preset'] ?? '');
        $out = ['theme_preset' => isset(self::PRESETS[$preset]) ? $preset : 'emerald'];
        $color = (string) ($in['brand_color'] ?? '');
        if (self::validHex($color)) $out['brand_color'] = strtolower($color);
        $out['default_theme'] = ($in['default_theme'] ?? '') === 'dark' ? 'dark' : 'light';
        foreach (self::KNOBS as $k => [, $opts]) {
            $v = (string) ($in[$k] ?? '');
            $out[$k] = isset($opts[$v]) ? $v : (string) array_key_first($opts);
        }
        return $out;
    }

    /** A random but coherent look: random named preset + random knobs. */
    public static function random(bool $withPreset = true): array
    {
        $out = [];
        if ($withPreset) {
            $names = array_values(array_diff(array_keys(self::PRESETS), ['custom']));
            $out['theme_preset'] = $names[random_int(0, count($names) - 1)];
        }
        foreach (self::KNOBS as $k => [, $opts]) {
            $keys = array_keys($opts);
            $out[$k] = $keys[random_int(0, count($keys) - 1)];
        }
        return $out;
    }

    /** Everything the admin live preview needs, as JSON-safe data. */
    public static function previewConfig(string $custom): array
    {
        $css = [];
        foreach (array_keys(self::PRESETS) as $p) $css[$p] = self::brandCss($p, $custom);
        $fonts = [];
        foreach (array_keys(self::FONTS) as $f) $fonts[$f] = self::fontsUrl($f);
        $tones = array_map(fn($p) => $p['tone'], self::PRESETS);
        $knobs = array_map(fn($k) => array_keys($k[1]), self::KNOBS);
        return ['css' => $css, 'fonts' => $fonts, 'tones' => $tones, 'knobs' => $knobs];
    }

    // ── Colour maths ─────────────────────────────────────────────────────────

    public static function validHex(string $hex): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $hex);
    }

    /** "#rrggbb" → "r,g,b" */
    public static function rgb(string $hex): string
    {
        return implode(',', self::channels($hex));
    }

    /** Linear blend of $hex toward $to by $t (0..1). */
    public static function mix(string $hex, string $to, float $t): string
    {
        $a = self::channels($hex); $b = self::channels($to);
        $c = [];
        for ($i = 0; $i < 3; $i++) $c[] = (int) round($a[$i] + ($b[$i] - $a[$i]) * $t);
        return vsprintf('#%02x%02x%02x', $c);
    }

    /**
     * Text colour on a solid $hex fill. Light mode keeps the original
     * perceived-brightness cut (white on most brands, ink on yellow/lime);
     * dark mode, where the brand is lightened, picks the higher WCAG contrast.
     */
    public static function onColor(string $hex, bool $wcag = true): string
    {
        if (!$wcag) {
            [$r, $g, $b] = self::channels($hex);
            return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) > 170 ? '#0b0f1a' : '#ffffff';
        }
        $l = self::luminance($hex);
        $withWhite = 1.05 / ($l + 0.05);
        $withInk = ($l + 0.05) / (self::luminance('#0b0f1a') + 0.05);
        return $withInk > $withWhite ? '#0b0f1a' : '#ffffff';
    }

    private static function luminance(string $hex): float
    {
        $lin = array_map(static function (int $v): float {
            $c = $v / 255;
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::channels($hex));
        return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
    }

    /** @return int[] */
    private static function channels(string $hex): array
    {
        if (!self::validHex($hex)) $hex = self::DEFAULT_BRAND;
        return array_map('intval', sscanf($hex, '#%02x%02x%02x'));
    }
}
