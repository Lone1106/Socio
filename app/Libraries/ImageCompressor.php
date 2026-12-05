<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;
use Throwable;

/**
 * Uploaded images (the club logo) are never stored as they came: CodeIgniter's image library (GD) turns them upright
 * (EXIF orientation), scales them down to a maximum size and saves them as WebP – a photo from a phone shrinks from
 * several MB to a few dozen KB, and its metadata (location, camera) is dropped with the re-encoding.
 * Where the server's GD can't write WebP: JPEG for opaque images, PNG where transparency must stay.
 */
final class ImageCompressor
{
    public const MAX_PIXELS = 6000;  // larger images would need too much memory to decode
    public const QUALITY    = 80;

    /**
     * Compress $source into $target (whose extension must match outputType($opaque)). $opaque: fill transparency with
     * white; otherwise it is kept (logos). Never enlarges. Returns false (and logs) if that failed.
     */
    public static function compress(string $source, string $target, int $maxWidth, int $maxHeight, bool $opaque): bool
    {
        self::raiseMemoryLimit();

        try {
            // Turned upright last: CodeIgniter's GD handler keeps the old size after rotate(), so resizing a rotated
            // image would distort it. The limits are applied to the upright size (EXIF 5–8 = turned by 90°).
            $image   = service('image', null, null, false)->withFile($source);
            $orient  = (int) $image->getEXIF('Orientation', true); // read now – only JPEGs have it, see convert() below
            $turned  = in_array($orient, [5, 6, 7, 8], true);
            [$w, $h] = [$image->getWidth(), $image->getHeight()];
            $scale   = $turned ? min(1, $maxWidth / $h, $maxHeight / $w) : min(1, $maxWidth / $w, $maxHeight / $h);
            if ($opaque) {
                $image->flatten(); // transparency → white
            }
            // Converted before resizing: CodeIgniter keeps transparency while resizing only for PNG/WebP, not GIF
            $image->convert(self::outputType($opaque)[0]);
            if ($scale < 1) {
                $image->resize(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
            }
            match ($orient) { // what reorient() does – it can't read the EXIF any more after convert()
                2       => $image->flip('horizontal'),
                3       => $image->rotate(180),
                4       => $image->rotate(180)->flip('horizontal'),
                5       => $image->rotate(270)->flip('horizontal'),
                6       => $image->rotate(270),
                7       => $image->rotate(90)->flip('horizontal'),
                8       => $image->rotate(90),
                default => $image,
            };
            $image->save($target, self::QUALITY);
        } catch (Throwable $ex) {
            log_error('Cannot process the uploaded image', $ex);
            @unlink($target);

            return false;
        }
        @chmod($target, 0644);

        return true;
    }

    /**
     * WebP – about a third smaller than JPEG at the same quality, with transparency, shown by every current browser.
     * Without WebP support in GD: JPEG, or PNG if transparency must stay.
     *
     * @return array{int, string} [IMAGETYPE_* constant, file extension]
     */
    public static function outputType(bool $opaque): array
    {
        if (function_exists('imagewebp') && (imagetypes() & IMG_WEBP)) {
            return [IMAGETYPE_WEBP, 'webp'];
        }

        return $opaque ? [IMAGETYPE_JPEG, 'jpg'] : [IMAGETYPE_PNG, 'png'];
    }

    /**
     * Rules for an image upload (CodeIgniter's file rules), with the app's messages. Empty if no file was chosen.
     * $tooLarge: the message for a too large file (only built when needed).
     *
     * @return array<string, array{rules: string, errors: array<string, string>}>
     */
    public static function rules(string $field, ?UploadedFile $file, int $maxKb, callable $tooLarge): array
    {
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        $type     = t('Please upload a PNG, JPG, GIF or WebP image.');
        $tooLarge = $tooLarge();

        return [$field => [
            'rules' => "uploaded[{$field}]|max_size[{$field},{$maxKb}]|is_image[{$field}]"
                . "|mime_in[{$field},image/png,image/jpeg,image/gif,image/webp]|max_dims[{$field}," . self::MAX_PIXELS . ',' . self::MAX_PIXELS . ']',
            'errors' => [
                'uploaded' => in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? $tooLarge : t('Upload failed. Please try again.'),
                'max_size' => $tooLarge, 'is_image' => $type, 'mime_in' => $type,
                'max_dims' => t('The image is too large – at most {max} × {max} pixels.', ['max' => self::MAX_PIXELS]),
            ],
        ]];
    }

    /** Upload limit in bytes – $maxKb or the server's, whichever is lower. */
    public static function maxBytes(int $maxKb): int
    {
        $limits = [$maxKb * 1024];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = self::iniBytes((string) ini_get($key));
            if ($bytes > 0) {
                $limits[] = $bytes;
            }
        }

        return min($limits);
    }

    /** The upload limit for people, e.g. "10 MB". */
    public static function maxLabel(int $maxKb): string
    {
        $mb = self::maxBytes($maxKb) / 1048576;

        return $mb >= 1 ? (string) floor($mb) . ' MB' : (string) max(1, (int) floor($mb * 1024)) . ' KB';
    }

    /** Decoding a large photo takes about 5 bytes per pixel – make room for MAX_PIXELS² where the host allows it. */
    private static function raiseMemoryLimit(): void
    {
        $current = self::iniBytes((string) ini_get('memory_limit'));
        if ($current > 0 && $current < 256 * 1048576) {
            @ini_set('memory_limit', '256M');
        }
    }

    /** php.ini size ("8M", "2G", "512K", "-1") in bytes; 0 = unlimited or unknown. */
    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || (int) $value <= 0) {
            return 0;
        }

        return (int) $value * match (strtolower(substr($value, -1))) {
            'g'     => 1073741824,
            'm'     => 1048576,
            'k'     => 1024,
            default => 1,
        };
    }
}
