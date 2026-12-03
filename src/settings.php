<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Club settings stored in the database (settings table): name, language, logo, accent colour.
 * Server configuration (mail, security) lives in config.php instead – see config() in helpers.php.
 */

function settings_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = db()->query('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    $all = settings_all();
    return isset($all[$key]) && $all[$key] !== '' ? $all[$key] : $default;
}

function set_setting(string $key, string $value): void
{
    db()->prepare('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value')
        ->execute([$key, $value]);
    settings_all(true);
}

function club_name(): string
{
    return setting('club_name', 'My Club');
}

function logo_url(): ?string
{
    $logo = setting('logo');
    return $logo !== '' && is_file(UPLOAD_DIR . '/' . $logo) ? 'uploads/' . rawurlencode($logo) : null;
}

/** Default accent colour = the purple of the Socio logo. */
const DEFAULT_COLOR = '#4b57e0';

/** WCAG contrast ratio between two #rrggbb colours (1–21). */
function contrast_ratio(string $a, string $b): float
{
    $lum = static function (string $hex): float {
        $c = array_map(fn($i) => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
        $c = array_map(fn($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    [$l1, $l2] = [$lum($a), $lum($b)];
    return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
}

// ------------------------------------------------------------------------------------------- accent colour
//
// Any colour can be chosen as accent. The app uses its hue and colourfulness at a fixed lightness, so a pale yellow
// and a dark blue end up equally bright: white text on buttons and accent-coloured links stay readable for every
// choice. Lightness is measured in OKLCH, where equal values look equally bright across all hues (unlike HSL, where
// yellow at 40% is far lighter than blue at 40%). A contrast check (WCAG 4.5:1) then corrects the rare exceptions.

const ACCENT_LIGHTNESS      = 0.53; // OKLCH lightness of the accent: buttons, links (light theme), e-mails
const ACCENT_LIGHTNESS_DARK = 0.80; // accent text and links in the dark theme

/** Backgrounds accent-coloured text is shown on – keep in sync with assets/css/tokens.css and tokens-dark.css. */
const ACCENT_BACKGROUNDS = [
    'light' => ['surface' => '#ffffff', 'others' => ['#f4f5f7', '#fafbfc'], 'soft' => 0.10],
    'dark'  => ['surface' => '#1a1a1a', 'others' => ['#121212', '#202020'], 'soft' => 0.22],
];

/** The accent colour chosen in the settings (as entered). */
function accent_setting(): string
{
    $c = setting('primary_color', DEFAULT_COLOR);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : DEFAULT_COLOR;
}

/**
 * The accent colours actually used, derived from the setting:
 *   'primary'      buttons and accent fills (white text on it), links in the light theme, e-mails
 *   'primary_dark' links and accent text in the dark theme
 */
function accent_colors(): array
{
    static $cache = [];
    $chosen = accent_setting();
    if (isset($cache[$chosen])) {
        return $cache[$chosen];
    }
    [, $chroma, $hue] = rgb_to_oklch(hex_to_rgb($chosen));
    $colors = [];
    foreach (['primary' => [ACCENT_LIGHTNESS, -0.01, 'light'], 'primary_dark' => [ACCENT_LIGHTNESS_DARK, 0.01, 'dark']]
             as $key => [$lightness, $step, $theme]) {
        // Darken (light theme) or lighten (dark theme) step by step until text in this colour is readable everywhere
        do {
            $color = oklch_to_hex($lightness, $chroma, $hue);
            $lightness += $step;
        } while (accent_min_contrast($color, $colors['primary'] ?? $color, $theme) < 4.5 && $lightness > 0 && $lightness < 1);
        $colors[$key] = $color;
    }
    return $cache[$chosen] = $colors;
}

/**
 * Lowest contrast of text in $color on the backgrounds of $theme – including the pale accent tint behind the active
 * menu item (--primary-soft, made from the accent $fill) – and, for the light theme, of white text on $color itself
 * (buttons).
 */
function accent_min_contrast(string $color, string $fill, string $theme): float
{
    $bg = ACCENT_BACKGROUNDS[$theme];
    $backgrounds = [...$bg['others'], $bg['surface'], mix_colors($fill, $bg['surface'], $bg['soft'])];
    if ($theme === 'light') {
        $backgrounds[] = '#ffffff';
    }
    return min(array_map(fn($b) => contrast_ratio($color, $b), $backgrounds));
}

/** The accent for buttons, the light theme and e-mails (see accent_colors()). */
function primary_color(): string
{
    return accent_colors()['primary'];
}

/** CSS custom properties for the accent, set on <html> so every colour derived from them in the CSS follows. */
function accent_css(): string
{
    $c = accent_colors();
    return '--primary: ' . $c['primary'] . '; --primary-dark-theme: ' . $c['primary_dark'];
}

/** #rrggbb → [r, g, b] (0–1, gamma-encoded sRGB). */
function hex_to_rgb(string $hex): array
{
    return array_map(fn($i) => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
}

/** [r, g, b] (0–1) → #rrggbb */
function rgb_to_hex(array $rgb): string
{
    return '#' . implode('', array_map(fn($v) => sprintf('%02x', (int)round(max(0, min(1, $v)) * 255)), $rgb));
}

/** $a mixed with $b, $share of $a (like CSS color-mix() in sRGB). */
function mix_colors(string $a, string $b, float $share): string
{
    [$x, $y] = [hex_to_rgb($a), hex_to_rgb($b)];
    return rgb_to_hex(array_map(fn($i) => $x[$i] * $share + $y[$i] * (1 - $share), [0, 1, 2]));
}

/** sRGB (0–1) → OKLCH [lightness 0–1, chroma, hue in degrees] (https://bottosson.github.io/posts/oklab/). */
function rgb_to_oklch(array $rgb): array
{
    [$r, $g, $b] = array_map(fn($c) => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);
    $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
    $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
    $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
    $L = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
    $A = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
    $B = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;
    return [$L, sqrt($A * $A + $B * $B), rad2deg(atan2($B, $A))];
}

/** OKLCH → linear sRGB (components may lie outside 0–1 if the colour can't be shown on screen). */
function oklch_to_linear_rgb(float $L, float $C, float $h): array
{
    [$A, $B] = [$C * cos(deg2rad($h)), $C * sin(deg2rad($h))];
    $l = ($L + 0.3963377774 * $A + 0.2158037573 * $B) ** 3;
    $m = ($L - 0.1055613458 * $A - 0.0638541728 * $B) ** 3;
    $s = ($L - 0.0894841775 * $A - 1.2914855480 * $B) ** 3;
    return [
        4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
        -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
        -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
    ];
}

/** OKLCH → #rrggbb; if the colour is too colourful for a screen at this lightness, chroma is reduced (hue and lightness stay). */
function oklch_to_hex(float $L, float $C, float $h): string
{
    $fits = fn(float $c) => max(array_map(fn($v) => abs($v - 0.5), oklch_to_linear_rgb($L, $c, $h))) <= 0.5 + 1e-6;
    if (!$fits($C)) {
        [$lo, $hi] = [0.0, $C];
        for ($i = 0; $i < 20; $i++) {
            $mid = ($lo + $hi) / 2;
            $fits($mid) ? $lo = $mid : $hi = $mid;
        }
        $C = $lo;
    }
    $linear = oklch_to_linear_rgb($L, $C, $h);
    return rgb_to_hex(array_map(fn($c) => $c <= 0.0031308 ? 12.92 * $c : 1.055 * max(0, $c) ** (1 / 2.4) - 0.055, $linear));
}
