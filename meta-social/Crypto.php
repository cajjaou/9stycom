<?php
/**
 * meta-social/Crypto.php — AES-256-GCM at-rest encryption for Meta tokens & secrets,
 * masking for UI display, and token redaction for logs.
 */

declare(strict_types=1);

class MetaSocialCrypto
{
    private const CIPHER = 'aes-256-gcm';
    private const PREFIX = 'v1:';

    private static function getKey(): string
    {
        $envKey = trim((string) getenv('SOCIAL_ENCRYPTION_KEY'));
        if ($envKey !== '') {
            if (preg_match('/^[a-f0-9]{64}$/i', $envKey)) {
                return (string) hex2bin($envKey);
            }
            $decoded = base64_decode($envKey, true);
            if ($decoded !== false && strlen($decoded) >= 32) {
                return substr($decoded, 0, 32);
            }
            return hash('sha256', $envKey, true);
        }

        // Safe derived fallback when SOCIAL_ENCRYPTION_KEY is not explicitly set
        $seed = (defined('DB_PASS') ? (string) DB_PASS : '')
            . '|' . (defined('DB_NAME') ? (string) DB_NAME : '')
            . '|9sty_meta_social_enc_key_2027';
        return hash('sha256', $seed, true);
    }

    public static function encrypt(string $plaintext): string
    {
        if ($plaintext === '') {
            return '';
        }
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            self::getKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            16
        );
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('Failed to encrypt sensitive Meta credential.');
        }
        return self::PREFIX . base64_encode($iv . $tag . $ciphertext);
    }

    public static function decrypt(string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '') {
            return '';
        }
        if (!str_starts_with($stored, self::PREFIX)) {
            return '';
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);
        $plain = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            self::getKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );
        return is_string($plain) ? $plain : '';
    }

    public static function mask(string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            return '';
        }
        $len = strlen($secret);
        if ($len <= 6) {
            return str_repeat('•', 8);
        }
        return '••••••••' . substr($secret, -4);
    }

    /**
     * Recursively redact tokens & secrets from request/response payloads before writing to social_logs.
     *
     * @param mixed $data
     * @return mixed
     */
    public static function redactForLog($data)
    {
        if (is_array($data)) {
            $out = [];
            foreach ($data as $k => $v) {
                $lk = strtolower((string) $k);
                if (
                    str_contains($lk, 'token') ||
                    str_contains($lk, 'secret') ||
                    str_contains($lk, 'password') ||
                    $lk === 'authorization'
                ) {
                    $out[$k] = '[REDACTED]';
                } else {
                    $out[$k] = self::redactForLog($v);
                }
            }
            return $out;
        }
        if (is_string($data)) {
            // Strip any query string access_token=... or client_secret=...
            $data = preg_replace('/(access_token|client_secret|fb_exchange_token)=[^&\s"\']+/i', '$1=[REDACTED]', $data) ?? $data;
            if (strlen($data) > 4000) {
                $data = substr($data, 0, 3997) . '...';
            }
            return $data;
        }
        return $data;
    }
}
