<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Encryption of sensitive fields (currently: IBAN).
 *
 * - Key: 32 random bytes in <data_dir>/encryption.key, created automatically on first use.
 *   It is NOT stored in the database, so a database backup or a stolen socio.sqlite alone reveals no IBANs.
 *   Keep a copy of the key in a safe place – without it, encrypted values can't be restored from a backup.
 * - Algorithm: libsodium secretbox (XSalsa20-Poly1305); fallback AES-256-GCM via OpenSSL.
 *   Stored values look like "enc1:<base64>" (sodium) or "enc2:<base64>" (OpenSSL).
 */

const ENCRYPTED_PREFIXES = ['enc1:', 'enc2:'];

function crypto_key_file(): string
{
    return DATA_DIR . '/encryption.key';
}

/** The encryption key (raw 32 bytes), created on first use. Null if it can't be read or created. */
function crypto_key(): ?string
{
    static $key = false;
    if ($key !== false) {
        return $key;
    }
    $file = crypto_key_file();
    if (!is_file($file)) {
        // Never replace a lost key silently: the stored IBANs could no longer be decrypted and new ones would use a
        // different key. A key is only created while no encrypted values exist.
        if (db()->query('SELECT 1 FROM members WHERE iban IS NOT NULL LIMIT 1')->fetchColumn()) {
            log_error('Encryption key missing: ' . $file . ' – stored IBANs cannot be decrypted. Restore the key file '
                . '(e.g. from the previous data folder or your copy). No new key is created while encrypted IBANs exist.');
            return $key = null;
        }
        if (!is_writable(DATA_DIR)) {
            log_error('Cannot create encryption key – data folder is not writable: ' . DATA_DIR);
            return $key = null;
        }
        $fh = @fopen($file, 'x'); // 'x' = only create if it doesn't exist (no race between two requests)
        if ($fh) {
            fwrite($fh, base64_encode(random_bytes(32)));
            fclose($fh);
            @chmod($file, 0600);
        }
    }
    $raw = base64_decode(trim((string)@file_get_contents($file)), true);
    if ($raw === false || strlen($raw) !== 32) {
        log_error('Encryption key missing or unreadable: ' . $file . ' (is the data folder writable?)');
        return $key = null;
    }
    return $key = $raw;
}

function crypto_available(): bool
{
    return (function_exists('sodium_crypto_secretbox') || function_exists('openssl_encrypt')) && crypto_key() !== null;
}

function is_encrypted(?string $value): bool
{
    return $value !== null && in_array(substr($value, 0, 5), ENCRYPTED_PREFIXES, true);
}

function encrypt_value(string $plain): string
{
    $key = crypto_key() ?? throw new RuntimeException('Encryption key not available.');
    if (function_exists('sodium_crypto_secretbox')) {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'enc1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
    }
    $iv = random_bytes(12);
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return 'enc2:' . base64_encode($iv . $tag . $cipher);
}

/** Decrypt a stored value. Returns null if it can't be decrypted (wrong/missing key, damaged data). */
function decrypt_value(?string $stored): ?string
{
    $key = crypto_key();
    if ($stored === null || $key === null || !is_encrypted($stored)) {
        return null;
    }
    $raw = base64_decode(substr($stored, 5), true);
    if ($raw === false) {
        return null;
    }
    if (str_starts_with($stored, 'enc1:') && function_exists('sodium_crypto_secretbox_open')) {
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $plain = sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), $key);
        return $plain === false ? null : $plain;
    }
    if (str_starts_with($stored, 'enc2:') && function_exists('openssl_decrypt')) {
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }
    return null;
}

// ------------------------------------------------------------------------------------------- IBAN

/** Remove spaces, upper case. */
function iban_normalize(string $iban): string
{
    return strtoupper(preg_replace('/\s+/', '', $iban));
}

/** Format and check digits (ISO 13616, mod 97). */
function iban_valid(string $iban): bool
{
    $iban = iban_normalize($iban);
    if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
        return false;
    }
    $rearranged = substr($iban, 4) . substr($iban, 0, 4);
    $digits = preg_replace_callback('/[A-Z]/', fn($m) => (string)(ord($m[0]) - 55), $rearranged);
    $mod = 0;
    foreach (str_split($digits, 7) as $chunk) {
        $mod = (int)(($mod . $chunk) % 97);
    }
    return $mod === 1;
}

/** "DE89370400440532013000" → "DE89 3704 0044 0532 0130 00" */
function iban_format(string $iban): string
{
    return trim(chunk_split(iban_normalize($iban), 4, ' '));
}

/** "DE89 •••• •••• •••• •••• 3000" – country, check digits and last 4 characters only. */
function iban_mask(string $iban): string
{
    $iban = iban_normalize($iban);
    $hiddenGroups = max(1, (int)ceil((strlen($iban) - 8) / 4));
    return substr($iban, 0, 4) . str_repeat(' ••••', $hiddenGroups) . ' ' . substr($iban, -4);
}

/** Masked IBAN of a member for display ('' if none, a notice if it can't be decrypted). */
function member_iban_masked(array $member): string
{
    if (empty($member['iban'])) {
        return '';
    }
    $plain = decrypt_value($member['iban']);
    return $plain === null ? t('(cannot be decrypted – encryption key missing?)') : iban_mask($plain);
}
