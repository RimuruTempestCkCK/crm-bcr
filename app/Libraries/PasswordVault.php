<?php

namespace App\Libraries;

use Throwable;

/**
 * Encrypts/decrypts user passwords reversibly so Admin can inspect them,
 * while password_hash() remains the sole credential checked at login.
 */
class PasswordVault
{
    private const CIPHER = 'AES-256-CBC';

    private static function key(): string
    {
        $envKey = trim((string) (getenv('encryption.key') ?: ($_ENV['encryption.key'] ?? '')));
        if ($envKey !== '') {
            if (str_starts_with($envKey, 'hex2bin:')) {
                $bin = hex2bin(substr($envKey, 8));
                if ($bin !== false && $bin !== '') {
                    return hash('sha256', $bin, true);
                }
            }
            if (str_starts_with($envKey, 'base64:')) {
                $bin = base64_decode(substr($envKey, 7), true);
                if ($bin !== false && $bin !== '') {
                    return hash('sha256', $bin, true);
                }
            }

            return hash('sha256', $envKey, true);
        }

        $keyDir  = WRITEPATH . 'secrets';
        $keyFile = $keyDir . DIRECTORY_SEPARATOR . 'bcr_vault.key';
        if (is_file($keyFile)) {
            $raw = trim((string) @file_get_contents($keyFile));
            if ($raw !== '') {
                $bin = base64_decode($raw, true);
                if ($bin !== false && strlen($bin) >= 16) {
                    return hash('sha256', $bin, true);
                }
            }
        }

        if (! is_dir($keyDir)) {
            @mkdir($keyDir, 0700, true);
        }
        $secret = random_bytes(32);
        @file_put_contents($keyFile, base64_encode($secret));

        return hash('sha256', $secret, true);
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }

        $key    = self::key();
        $ivLen  = openssl_cipher_iv_length(self::CIPHER);
        $iv     = random_bytes($ivLen);
        $cipher = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            return '';
        }

        $mac = hash_hmac('sha256', $iv . $cipher, $key, true);

        return base64_encode($iv . $mac . $cipher);
    }

    public static function decrypt(?string $payload): ?string
    {
        if ($payload === null || trim($payload) === '') {
            return null;
        }

        try {
            $decoded = base64_decode($payload, true);
            $ivLen   = openssl_cipher_iv_length(self::CIPHER);
            if ($decoded === false || strlen($decoded) <= $ivLen + 32) {
                return null;
            }

            $key    = self::key();
            $iv     = substr($decoded, 0, $ivLen);
            $mac    = substr($decoded, $ivLen, 32);
            $cipher = substr($decoded, $ivLen + 32);

            $calcMac = hash_hmac('sha256', $iv . $cipher, $key, true);
            if (! hash_equals($mac, $calcMac)) {
                return null;
            }

            $plain = openssl_decrypt($cipher, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);

            return $plain === false ? null : $plain;
        } catch (Throwable) {
            return null;
        }
    }
}
