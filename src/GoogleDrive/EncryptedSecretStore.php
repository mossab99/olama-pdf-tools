<?php
declare(strict_types=1);

namespace Olama\PdfTools\GoogleDrive;

use RuntimeException;

final class EncryptedSecretStore {
    private const VERSION = 1;

    public function encrypt(string $plaintext): string {
        if ($plaintext === '') throw new RuntimeException('drive_secret_empty');
        $key = $this->key();
        if (function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, 'olama-pdf-tools-drive-v1', $nonce, $key);
            return 'v1:sodium:' . base64_encode($nonce . $cipher);
        }
        if (!function_exists('openssl_encrypt')) throw new RuntimeException('drive_encryption_unavailable');
        $iv = random_bytes(12); $tag = '';
        $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'olama-pdf-tools-drive-v1', 16);
        if ($cipher === false) throw new RuntimeException('drive_encryption_failed');
        return 'v1:gcm:' . base64_encode($iv . $tag . $cipher);
    }

    public function decrypt(string $encoded): string {
        if (!preg_match('/^v1:(sodium|gcm):(.+)$/', $encoded, $m)) throw new RuntimeException('drive_secret_invalid');
        $raw = base64_decode($m[2], true); if ($raw === false) throw new RuntimeException('drive_secret_invalid');
        $key = $this->key();
        if ($m[1] === 'sodium') {
            $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
            if (strlen($raw) <= $n) throw new RuntimeException('drive_secret_invalid');
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, $n), 'olama-pdf-tools-drive-v1', substr($raw, 0, $n), $key);
        } else {
            if (strlen($raw) <= 28) throw new RuntimeException('drive_secret_invalid');
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'olama-pdf-tools-drive-v1');
        }
        if (!is_string($plain)) throw new RuntimeException('drive_secret_authentication_failed');
        return $plain;
    }

    private function key(): string {
        $material = (defined('AUTH_KEY') ? AUTH_KEY : '') . '|' . (defined('SECURE_AUTH_KEY') ? SECURE_AUTH_KEY : '') . '|' . (defined('LOGGED_IN_SALT') ? LOGGED_IN_SALT : '');
        if (trim($material, '|') === '') throw new RuntimeException('drive_encryption_key_unavailable');
        return hash_hkdf('sha256', $material, 32, 'olama-pdf-tools-drive-secrets-v1');
    }
}
