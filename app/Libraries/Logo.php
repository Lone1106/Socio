<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\SettingModel;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Club logo: upload validation and storage in public/uploads/.
 * The upload is compressed by ImageCompressor (WebP, transparency kept, at most MAX_SIZE px) under a random name –
 * the extension comes from the output type, never from the user's file name, so nothing executable can end up in
 * the public uploads/ folder.
 * Square PNG icons are made from it, so the browser tab, a phone's home screen and the installed app show the
 * club's logo instead of Socio's (see logo_icons(), layouts/head.php and the Manifest controller): a wide logo
 * is centred in them, not stretched.
 */
final class Logo
{
    public const MAX_KB     = 10240;
    public const MAX_SIZE   = 512;  // shown at up to 56 px – room for sharp screens and later uses
    public const DIR        = FCPATH . 'uploads';
    public const ICON_SIZE  = 96;   // browser tab – shown at 16–32 px, sharp on high-resolution screens
    public const TOUCH_SIZE = 180;  // phone home screen (apple-touch-icon)
    public const APP_SIZES  = [192, 512]; // installed app (web app manifest) – Android may cut it to a circle
    private const WHITE     = [255, 255, 255];

    /**
     * Rules for the logo upload, with the app's messages. Empty if no file was chosen.
     *
     * @return array<string, array{rules: string, errors: array<string, string>}>
     */
    public static function rules(?UploadedFile $file): array
    {
        return ImageCompressor::rules('logo', $file, self::MAX_KB,
            static fn () => t('The logo must be smaller than {size}.', ['size' => self::maxLabel()]));
    }

    /** Compress a validated logo upload into uploads/. Returns the file name, or null if it couldn't be stored. */
    public static function store(UploadedFile $file): ?string
    {
        $name = 'logo-' . bin2hex(random_bytes(8)) . '.' . ImageCompressor::outputType(false)[1];
        if (! is_dir(self::DIR)) {
            return null;
        }

        if (! ImageCompressor::compress($file->getTempName(), self::DIR . DIRECTORY_SEPARATOR . $name, self::MAX_SIZE, self::MAX_SIZE, false)) {
            return null;
        }
        self::makeIcons($name); // without them the tab keeps Socio's icon – no reason to refuse the logo

        return $name;
    }

    /**
     * File names of the icons made from logo $name: 'icon' for the browser tab (transparent, filled by the logo),
     * 'touch' for the home screen and 'app192'/'app512' for the installed app (see APP_SIZES). Those are opaque – iOS
     * fills transparency with black: on the logo's own background, or on white for a logo with transparent edges.
     *
     * @return array<string, string> key => file name
     */
    public static function iconNames(string $name): array
    {
        $base  = pathinfo(basename($name), PATHINFO_FILENAME);
        $names = ['icon' => $base . '-icon.png', 'touch' => $base . '-touch.png'];
        foreach (self::APP_SIZES as $size) {
            $names['app' . $size] = $base . '-' . $size . '.png';
        }

        return $names;
    }

    /** Make the icons for logo $name in uploads/. Returns whether that worked (if not: logged, nothing left behind). */
    public static function makeIcons(string $name): bool
    {
        $names = self::iconNames($name);
        $logo  = @imagecreatefromstring((string) @file_get_contents(self::DIR . DIRECTORY_SEPARATOR . basename($name)));
        if ($logo !== false && self::drawIcons($logo, $names)) {
            return true;
        }
        log_error('Cannot make the tab and home screen icons from the logo ' . basename($name));
        self::deleteIcons($name);

        return false;
    }

    /** Make the icons for the current logo if they are missing – e.g. for a logo uploaded before there were icons. */
    public static function addMissingIcons(): void
    {
        $logo = setting('logo');
        if ($logo === '' || ! is_file(self::DIR . DIRECTORY_SEPARATOR . basename($logo))) {
            return;
        }
        foreach (self::iconNames($logo) as $icon) {
            if (! is_file(self::DIR . DIRECTORY_SEPARATOR . $icon)) {
                self::makeIcons($logo);

                return;
            }
        }
    }

    /** The upload limit for people, e.g. "10 MB". */
    public static function maxLabel(): string
    {
        return ImageCompressor::maxLabel(self::MAX_KB);
    }

    /** Delete a logo file and its icons from uploads/ (ignores unknown names). */
    public static function delete(string $name): void
    {
        $name = basename($name);
        if ($name === '') {
            return;
        }
        self::removeFile($name);
        self::deleteIcons($name);
    }

    /** Make $newLogo the club logo (or remove the logo when null) and delete the previous file. */
    public static function replace(?string $newLogo): void
    {
        self::delete(setting('logo'));
        model(SettingModel::class)->store('logo', $newLogo ?? '');
    }

    /** @param array<string, string> $names see iconNames() */
    private static function drawIcons(\GdImage $logo, array $names): bool
    {
        imagepalettetotruecolor($logo);
        [$w, $h]    = [imagesx($logo), imagesy($logo)];
        // A logo with its own background is a tile already: it fills the icons (a smaller one would show its edge on
        // the background colour – that is never exactly the same after compression). A shape with transparent edges
        // gets a margin, so the home screen's rounded corners can't cut it; Android may show only the circle of 80 %
        // width of the app icon ("maskable"), so there the whole shape fits into that circle.
        $background = self::background($logo);
        if (! self::square($logo, self::ICON_SIZE, self::ICON_SIZE / max($w, $h), null, $names['icon'])
            || ! self::square($logo, self::TOUCH_SIZE, ($background ? 1.0 : 0.8) * self::TOUCH_SIZE / max($w, $h), $background ?? self::WHITE, $names['touch'])) {
            return false;
        }
        foreach (self::APP_SIZES as $size) {
            $scale = $background ? $size / max($w, $h) : 0.8 * $size / hypot($w, $h);
            if (! self::square($logo, $size, $scale, $background ?? self::WHITE, $names['app' . $size])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Draw $logo centred into a $size × $size square, scaled by $scale, and save it as PNG in uploads/.
     * $background: [r, g, b], or null for transparency.
     *
     * @param array{int, int, int}|null $background
     */
    private static function square(\GdImage $logo, int $size, float $scale, ?array $background, string $target): bool
    {
        $opaque = $background !== null;
        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false); // transparent background: copy the logo's alpha instead of blending it
        imagefill($canvas, 0, 0, $opaque ? imagecolorallocate($canvas, ...$background) : imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagealphablending($canvas, $opaque);
        imagesavealpha($canvas, ! $opaque);
        [$w, $h]   = [imagesx($logo), imagesy($logo)];
        [$dw, $dh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        imagecopyresampled($canvas, $logo, intdiv($size - $dw, 2), intdiv($size - $dh, 2), 0, 0, $dw, $dh, $w, $h);
        $path = self::DIR . DIRECTORY_SEPARATOR . $target;
        if (! @imagepng($canvas, $path, 9)) {
            return false;
        }
        @chmod($path, 0644);

        return true;
    }

    /**
     * The logo's own background – the colour of its top left corner – if none of its corners is transparent; null for
     * a shape with transparent edges.
     *
     * @return array{int, int, int}|null
     */
    private static function background(\GdImage $logo): ?array
    {
        [$x, $y] = [imagesx($logo) - 1, imagesy($logo) - 1];
        foreach ([[0, 0], [$x, 0], [0, $y], [$x, $y]] as [$cx, $cy]) {
            if (imagecolorsforindex($logo, imagecolorat($logo, $cx, $cy))['alpha'] > 0) {
                return null;
            }
        }
        $c = imagecolorsforindex($logo, imagecolorat($logo, 0, 0));

        return [$c['red'], $c['green'], $c['blue']];
    }

    private static function deleteIcons(string $name): void
    {
        foreach (self::iconNames($name) as $icon) {
            self::removeFile($icon);
        }
    }

    private static function removeFile(string $name): void
    {
        if (is_file(self::DIR . DIRECTORY_SEPARATOR . $name)) {
            @unlink(self::DIR . DIRECTORY_SEPARATOR . $name);
        }
    }
}
