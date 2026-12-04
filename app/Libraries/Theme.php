<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Accent colour.
 *
 * Any colour can be chosen as accent. The app uses its hue and colourfulness at a fixed lightness, so a pale yellow
 * and a dark blue end up equally bright: white text on buttons and accent-coloured links stay readable for every
 * choice. Lightness is measured in OKLCH, where equal values look equally bright across all hues (unlike HSL, where
 * yellow at 40% is far lighter than blue at 40%). A contrast check (WCAG 4.5:1) then corrects the rare exceptions.
 */
final class Theme
{
    /** Default accent colour = the purple of the Socio logo. */
    public const DEFAULT_COLOR = '#4b57e0';

    public const ACCENT_LIGHTNESS      = 0.53; // OKLCH lightness of the accent: buttons, links (light theme), e-mails
    public const ACCENT_LIGHTNESS_DARK = 0.80; // accent text and links in the dark theme

    /** Backgrounds accent-coloured text is shown on – keep in sync with public/assets/css/tokens.css and tokens-dark.css. */
    private const ACCENT_BACKGROUNDS = [
        'light' => ['surface' => '#ffffff', 'others' => ['#f4f5f7', '#fafbfc'], 'soft' => 0.10],
        'dark'  => ['surface' => '#1a1a1a', 'others' => ['#121212', '#202020'], 'soft' => 0.22],
    ];

    /** @var array<string, array{primary: string, primary_dark: string}> */
    private static array $cache = [];

    /** A valid #rrggbb accent colour (lower case), or the default. */
    public static function normalize(string $color): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : self::DEFAULT_COLOR;
    }

    /**
     * The accent colours actually used, derived from the chosen one:
     *   'primary'      buttons and accent fills (white text on it), links in the light theme, e-mails
     *   'primary_dark' links and accent text in the dark theme
     *
     * @return array{primary: string, primary_dark: string}
     */
    public static function accentColors(string $chosen): array
    {
        $chosen = self::normalize($chosen);
        if (isset(self::$cache[$chosen])) {
            return self::$cache[$chosen];
        }
        [, $chroma, $hue] = self::rgbToOklch(self::hexToRgb($chosen));
        $colors = [];
        foreach (['primary' => [self::ACCENT_LIGHTNESS, -0.01, 'light'], 'primary_dark' => [self::ACCENT_LIGHTNESS_DARK, 0.01, 'dark']]
                 as $key => [$lightness, $step, $theme]) {
            // Darken (light theme) or lighten (dark theme) step by step until text in this colour is readable everywhere
            do {
                $color = self::oklchToHex($lightness, $chroma, $hue);
                $lightness += $step;
            } while (self::accentMinContrast($color, $colors['primary'] ?? $color, $theme) < 4.5 && $lightness > 0 && $lightness < 1);
            $colors[$key] = $color;
        }

        return self::$cache[$chosen] = $colors;
    }

    /** WCAG contrast ratio between two #rrggbb colours (1–21). */
    public static function contrastRatio(string $a, string $b): float
    {
        $lum = static function (string $hex): float {
            $c = array_map(static fn ($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, self::hexToRgb($hex));

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$l1, $l2] = [$lum($a), $lum($b)];

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    /**
     * Lowest contrast of text in $color on the backgrounds of $theme – including the pale accent tint behind the active
     * menu item (--primary-soft, made from the accent $fill) – and, for the light theme, of white text on $color itself
     * (buttons).
     */
    private static function accentMinContrast(string $color, string $fill, string $theme): float
    {
        $bg          = self::ACCENT_BACKGROUNDS[$theme];
        $backgrounds = [...$bg['others'], $bg['surface'], self::mixColors($fill, $bg['surface'], $bg['soft'])];
        if ($theme === 'light') {
            $backgrounds[] = '#ffffff';
        }

        return min(array_map(static fn ($b) => self::contrastRatio($color, $b), $backgrounds));
    }

    /** #rrggbb → [r, g, b] (0–1, gamma-encoded sRGB). */
    private static function hexToRgb(string $hex): array
    {
        return array_map(static fn ($i) => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
    }

    /** [r, g, b] (0–1) → #rrggbb */
    private static function rgbToHex(array $rgb): string
    {
        return '#' . implode('', array_map(static fn ($v) => sprintf('%02x', (int) round(max(0, min(1, $v)) * 255)), $rgb));
    }

    /** $a mixed with $b, $share of $a (like CSS color-mix() in sRGB). */
    private static function mixColors(string $a, string $b, float $share): string
    {
        [$x, $y] = [self::hexToRgb($a), self::hexToRgb($b)];

        return self::rgbToHex(array_map(static fn ($i) => $x[$i] * $share + $y[$i] * (1 - $share), [0, 1, 2]));
    }

    /** sRGB (0–1) → OKLCH [lightness 0–1, chroma, hue in degrees] (https://bottosson.github.io/posts/oklab/). */
    private static function rgbToOklch(array $rgb): array
    {
        [$r, $g, $b] = array_map(static fn ($c) => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);
        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
        $L = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $A = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $B = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return [$L, sqrt($A * $A + $B * $B), rad2deg(atan2($B, $A))];
    }

    /** OKLCH → linear sRGB (components may lie outside 0–1 if the colour can't be shown on screen). */
    private static function oklchToLinearRgb(float $L, float $C, float $h): array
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
    private static function oklchToHex(float $L, float $C, float $h): string
    {
        $fits = static fn (float $c) => max(array_map(static fn ($v) => abs($v - 0.5), self::oklchToLinearRgb($L, $c, $h))) <= 0.5 + 1e-6;
        if (! $fits($C)) {
            [$lo, $hi] = [0.0, $C];
            for ($i = 0; $i < 20; $i++) {
                $mid = ($lo + $hi) / 2;
                $fits($mid) ? $lo = $mid : $hi = $mid;
            }
            $C = $lo;
        }
        $linear = self::oklchToLinearRgb($L, $C, $h);

        return self::rgbToHex(array_map(static fn ($c) => $c <= 0.0031308 ? 12.92 * $c : 1.055 * max(0, $c) ** (1 / 2.4) - 0.055, $linear));
    }
}
