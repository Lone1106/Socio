<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Creates encryption.key during the first setup, so nobody needs `php spark key:generate` on a command line. The key
 * is written into .env – the file administrators are told to keep a copy of. If .env can't be written, the setup shows
 * the line to add by hand instead.
 */
final class EncryptionKey
{
    /** A new key as .env expects it (the same format as `php spark key:generate`). */
    public static function generate(): string
    {
        return 'hex2bin:' . bin2hex(random_bytes(32));
    }

    /**
     * $env with encryption.key set to $key: fills an empty `encryption.key =` line, or appends one if there is no
     * active line. Null if a non-empty key is already there – it's never overwritten.
     */
    public static function insertInto(string $env, string $key): ?string
    {
        $line = 'encryption.key = ' . $key;
        if (preg_match('/^[ \t]*encryption\.key[ \t]*=[ \t]*(\S.*)?$/m', $env, $m)) {
            $value = trim($m[1] ?? '');
            if ($value !== '' && $value !== "''" && $value !== '""') {
                return null;
            }

            return preg_replace('/^[ \t]*encryption\.key[ \t]*=.*$/m', $line, $env, 1);
        }

        return ($env === '' || str_ends_with($env, "\n") ? $env : $env . "\n") . $line . "\n";
    }

    /**
     * Makes sure the running request has a key: creates one, writes it into $envFile and applies it. Returns null when
     * done (or a key was set already), otherwise the line to add to .env by hand.
     */
    public static function ensure(string $envFile = ROOTPATH . '.env'): ?string
    {
        $config = config('Encryption');
        if ($config->key !== '') {
            return null;
        }
        $key     = self::generate();
        $current = is_file($envFile) ? file_get_contents($envFile) : false;
        $updated = $current === false ? null : self::insertInto($current, $key);
        if ($updated === null || ! is_writable($envFile) || file_put_contents($envFile, $updated, LOCK_EX) === false) {
            return 'encryption.key = ' . $key;
        }
        $config->key = hex2bin(substr($key, 8));

        return null;
    }
}
