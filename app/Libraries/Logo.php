<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\SettingModel;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Club logo: upload validation and storage in public/uploads/.
 * Files get a random name and an extension derived from the detected image type – never from the user's file name –
 * so nothing executable can end up in the public uploads/ folder.
 */
final class Logo
{
    public const MAX_KB = 2048;
    public const DIR    = FCPATH . 'uploads';

    /**
     * Rules for the logo upload (CodeIgniter's file rules), with the app's messages. Empty if no file was chosen.
     *
     * @return array<string, array{rules: string, errors: array<string, string>}>
     */
    public static function rules(?UploadedFile $file): array
    {
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        $tooLarge = t('The logo must be smaller than 2 MB.');
        $type     = t('Please upload a PNG, JPG, GIF or WebP image.');

        return ['logo' => [
            'rules'  => 'uploaded[logo]|max_size[logo,' . self::MAX_KB . ']|is_image[logo]|mime_in[logo,image/png,image/jpeg,image/gif,image/webp]',
            'errors' => [
                'uploaded' => in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? $tooLarge : t('Upload failed. Please try again.'),
                'max_size' => $tooLarge, 'is_image' => $type, 'mime_in' => $type,
            ],
        ]];
    }

    /**
     * Store a validated logo upload under a random name – the extension comes from the detected image type, never from
     * the user's file name. Returns the file name, or null if it couldn't be stored.
     */
    public static function store(UploadedFile $file): ?string
    {
        $name = 'logo-' . bin2hex(random_bytes(8)) . '.' . $file->guessExtension();
        if (! is_dir(self::DIR) || ! $file->move(self::DIR, $name)) {
            return null;
        }
        @chmod(self::DIR . DIRECTORY_SEPARATOR . $name, 0644);

        return $name;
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
