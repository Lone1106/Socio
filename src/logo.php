<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Club logo: upload validation and storage in uploads/.
 * Files get a random name and an extension derived from the detected image type – never from the
 * user's file name – so nothing executable can end up in the public uploads/ folder.
 */

const MAX_LOGO_BYTES = 2 * 1024 * 1024;
const LOGO_TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

/**
 * Validate and store an uploaded logo ($_FILES entry).
 * Returns [new file name or null if no file was uploaded, error message or null].
 */
function store_logo_upload(mixed $file): array
{
    if (!is_array($file) || !is_int($file['error'] ?? null) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($file['size'] ?? 0) > MAX_LOGO_BYTES) {
        return [null, t('The logo must be smaller than 2 MB.')];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, t('Upload failed. Please try again.')];
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !isset(LOGO_TYPES[$info[2]])) {
        return [null, t('Please upload a PNG, JPG, GIF or WebP image.')];
    }
    $name = 'logo-' . bin2hex(random_bytes(8)) . '.' . LOGO_TYPES[$info[2]];
    if (!is_dir(UPLOAD_DIR) || !move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        return [null, t('Could not store the uploaded file. Is the uploads/ folder writable?')];
    }
    @chmod(UPLOAD_DIR . '/' . $name, 0644);
    return [$name, null];
}

/** Delete a logo file from uploads/ (ignores unknown names). */
function delete_logo_file(string $name): void
{
    $name = basename($name);
    if ($name !== '' && is_file(UPLOAD_DIR . '/' . $name)) {
        @unlink(UPLOAD_DIR . '/' . $name);
    }
}

/** Make $newLogo the club logo (or remove the logo when null) and delete the previous file. */
function replace_logo(?string $newLogo): void
{
    delete_logo_file(setting('logo'));
    set_setting('logo', $newLogo ?? '');
}
