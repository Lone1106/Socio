<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;
use App\Libraries\EncryptionKey;
use App\Libraries\Iban;
use Config\Socio;
use RuntimeException;

/**
 * IBANs move to CodeIgniter's Encryption service (key: encryption.key in .env). Values encrypted before ("enc1:" with
 * libsodium, "enc2:" with OpenSSL, key in <data folder>/encryption.key) are decrypted with the old key and encrypted
 * again. Nothing is changed unless every value can be converted; the old key file can be deleted afterwards.
 * Without encryption.key in .env, a new key is created and written there (EncryptionKey), like the first setup does.
 */
class ReencryptIbans extends Migration
{
    public function up(): void
    {
        $rows = $this->db->table('members')->select('id, iban')
            ->groupStart()->like('iban', 'enc1:', 'after')->orLike('iban', 'enc2:', 'after')->groupEnd()
            ->get()->getResultArray();
        if ($rows === []) {
            return;
        }
        $keyFile = config(Socio::class)->dataDir() . DIRECTORY_SEPARATOR . 'encryption.key';
        $oldKey  = base64_decode(trim((string) @file_get_contents($keyFile)), true);
        if ($oldKey === false || strlen($oldKey) !== 32) {
            throw new RuntimeException("Stored IBANs need the old key file {$keyFile} to be converted – restore it.");
        }
        if (($manualKey = EncryptionKey::ensure()) !== null) {
            throw new RuntimeException(".env can't be written: add the line \"{$manualKey}\" to .env – stored IBANs are converted to that key.");
        }

        $this->transaction(function () use ($rows, $oldKey): void {
            foreach ($rows as $row) {
                $plain = $this->decryptOld($row['iban'], $oldKey)
                    ?? throw new RuntimeException('The IBAN of member #' . $row['id'] . ' can\'t be decrypted with the old key file.');
                $this->db->table('members')->where('id', $row['id'])->update(['iban' => Iban::encrypt($plain)]);
            }
        });
    }

    public function down(): void
    {
        // The old format is not restored.
    }

    private function decryptOld(string $stored, string $key): ?string
    {
        $raw = base64_decode(substr($stored, 5), true);
        if ($raw === false) {
            return null;
        }
        if (str_starts_with($stored, 'enc1:') && function_exists('sodium_crypto_secretbox_open')) {
            $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            if (strlen($raw) < $n + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
                return null;
            }
            $plain = sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), $key);
        } elseif (str_starts_with($stored, 'enc2:') && strlen($raw) >= 28) {
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        } else {
            return null;
        }

        return $plain === false ? null : $plain;
    }
}
