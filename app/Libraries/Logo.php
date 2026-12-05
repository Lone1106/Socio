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
 */
final class Logo
{
    public const MAX_KB   = 10240;
    public const MAX_SIZE = 512;  // shown at up to 56 px – room for sharp screens and later uses
    public const DIR      = FCPATH . 'uploads';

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

        return ImageCompressor::compress($file->getTempName(), self::DIR . DIRECTORY_SEPARATOR . $name, self::MAX_SIZE, self::MAX_SIZE, false)
            ? $name : null;
    }

    /** The upload limit for people, e.g. "10 MB". */
    public static function maxLabel(): string
    {
        return ImageCompressor::maxLabel(self::MAX_KB);
    }

    /** Delete a logo file from uploads/ (ignores unknown names). */
    public static function delete(string $name): void
    {
        $name = basename($name);
        if ($name !== '' && is_file(self::DIR . DIRECTORY_SEPARATOR . $name)) {
            @unlink(self::DIR . DIRECTORY_SEPARATOR . $name);
        }
    }

    /** Make $newLogo the club logo (or remove the logo when null) and delete the previous file. */
    public static function replace(?string $newLogo): void
    {
        self::delete(setting('logo'));
        model(SettingModel::class)->store('logo', $newLogo ?? '');
    }
}
