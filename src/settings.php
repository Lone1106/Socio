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

function primary_color(): string
{
    $c = setting('primary_color', DEFAULT_COLOR);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : DEFAULT_COLOR;
}
