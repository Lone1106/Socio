<?php

declare(strict_types=1);

namespace App\Libraries;

use Throwable;

/**
 * IBANs: format checks, display and encryption.
 *
 * Stored encrypted with CodeIgniter's Encryption service (AES-256-CTR + HMAC-SHA512) and the key encryption.key in
 * .env – not in the database, so a backup or a stolen socio.sqlite alone reveals no IBANs. Keep a copy of the key:
 * without it, IBANs can't be restored from a backup. Stored values look like "ci4:<base64>".
 */
final class Iban
{
    private const PREFIX = 'ci4:';

    /** Can IBANs be encrypted: is the key set (encryption.key in .env) and PHP's OpenSSL extension installed? */
    public static function encryptionAvailable(): bool
    {
        if (! extension_loaded('openssl')) {
            log_error('IBANs can\'t be stored: the PHP extension openssl is missing.');

            return false;
        }
        if (config('Encryption')->key !== '') {
            return true;
        }
        log_error('IBANs can\'t be stored: encryption.key is missing in .env (create it with: php spark key:generate).');

        return false;
    }

    public static function isEncrypted(?string $value): bool
    {
        return $value !== null && str_starts_with($value, self::PREFIX);
    }

    public static function encrypt(string $plain): string
    {
        return self::PREFIX . service('encrypter')->encrypt($plain);
    }

    /** Decrypt a stored value. Null if it can't be decrypted (missing or wrong key, damaged data). */
    public static function decrypt(?string $stored): ?string
    {
        if (! self::isEncrypted($stored)) {
            return null;
        }

        try {
            return service('encrypter')->decrypt(substr($stored, strlen(self::PREFIX)));
        } catch (Throwable) {
            return null;
        }
    }

    /** Remove spaces, upper case. */
    public static function normalize(string $iban): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $iban));
    }

    /** Format and check digits (ISO 13616, mod 97). */
    public static function valid(string $iban): bool
    {
        $iban = self::normalize($iban);
        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }
        $rearranged = substr($iban, 4) . substr($iban, 0, 4);
        $digits     = (string) preg_replace_callback('/[A-Z]/', static fn ($m) => (string) (ord($m[0]) - 55), $rearranged);
        $mod        = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $mod = (int) (($mod . $chunk) % 97);
        }

        return $mod === 1;
    }

    /** "DE89370400440532013000" → "DE89 3704 0044 0532 0130 00" */
    public static function format(string $iban): string
    {
        return trim(chunk_split(self::normalize($iban), 4, ' '));
    }

    /** "DE89 •••• •••• •••• •••• 3000" – country, check digits and last 4 characters only. */
    public static function mask(string $iban): string
    {
        $iban         = self::normalize($iban);
        $hiddenGroups = max(1, (int) ceil((strlen($iban) - 8) / 4));

        return substr($iban, 0, 4) . str_repeat(' ••••', $hiddenGroups) . ' ' . substr($iban, -4);
    }
}
