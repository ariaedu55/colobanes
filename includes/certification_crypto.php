<?php
/**
 * Chiffrement au repos des documents de certification (AES-256-GCM).
 *
 * Les fichiers restent sous upload/certifications (interdit en direct) et ne
 * sont déchiffrés qu'en mémoire par media/certification.php après contrôle
 * d'accès. La clé est dans storage/secrets, répertoire interdit en accès HTTP.
 */

if (!function_exists('certification_crypto_key')) {
    function certification_crypto_key(): string
    {
        static $key = null;
        if ($key !== null) {
            return $key;
        }

        $dir = dirname(__DIR__) . '/storage/secrets';
        $file = $dir . '/certification_key';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        if (is_file($file) || is_link($file)) {
            $raw = is_link($file) ? false : @file_get_contents($file);
            if (!is_string($raw) || strlen($raw) !== 32) {
                error_log('[certification_crypto] clé existante illisible ou invalide');
                return $key = '';
            }
            return $key = $raw;
        }

        $temporary = @tempnam($dir, '.certification-key-');
        if ($temporary === false) {
            error_log('[certification_crypto] fichier temporaire de clé indisponible');
            return $key = '';
        }
        try {
            $raw = random_bytes(32);
            if (!@chmod($temporary, 0600) || @file_put_contents($temporary, $raw) !== 32) {
                return $key = '';
            }
            // Publie la clé complète sans écraser celle créée par un autre processus.
            if (@link($temporary, $file)) {
                return $key = $raw;
            }
            $existing = is_link($file) ? false : @file_get_contents($file);
            return $key = (is_string($existing) && strlen($existing) === 32) ? $existing : '';
        } catch (Throwable $e) {
            error_log('[certification_crypto] initialisation de clé impossible');
            return $key = '';
        } finally {
            @unlink($temporary);
        }
    }
}

if (!function_exists('certification_crypto_magic')) {
    function certification_crypto_magic(): string
    {
        return "CERTENC1";
    }
}

if (!function_exists('certification_crypto_is_encrypted_blob')) {
    function certification_crypto_is_encrypted_blob(string $blob): bool
    {
        return strncmp($blob, certification_crypto_magic(), 8) === 0;
    }
}

if (!function_exists('certification_crypto_encrypt_string')) {
    function certification_crypto_encrypt_string(string $plain): ?string
    {
        $key = certification_crypto_key();
        if ($key === '' || !function_exists('openssl_encrypt')) {
            return null;
        }
        $ivLen = openssl_cipher_iv_length('aes-256-gcm');
        if ($ivLen <= 0) {
            return null;
        }
        $iv = random_bytes($ivLen);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false || strlen($tag) !== 16) {
            return null;
        }
        return certification_crypto_magic() . $iv . $tag . $cipher;
    }
}

if (!function_exists('certification_crypto_decrypt_string')) {
    function certification_crypto_decrypt_string(string $blob): ?string
    {
        if (!certification_crypto_is_encrypted_blob($blob)) {
            return null;
        }
        $key = certification_crypto_key();
        if ($key === '' || !function_exists('openssl_decrypt')) {
            return null;
        }
        $ivLen = openssl_cipher_iv_length('aes-256-gcm');
        if ($ivLen <= 0 || strlen($blob) < 8 + $ivLen + 16) {
            return null;
        }
        $iv = substr($blob, 8, $ivLen);
        $tag = substr($blob, 8 + $ivLen, 16);
        $cipher = substr($blob, 8 + $ivLen + 16);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }
}

if (!function_exists('certification_crypto_read_file')) {
    /**
     * Lit un fichier de certification et renvoie son contenu en clair.
     * Les anciens fichiers non chiffrés restent lisibles (migration progressive).
     */
    function certification_crypto_read_file(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        $blob = @file_get_contents($path);
        if (!is_string($blob)) {
            return null;
        }
        if (!certification_crypto_is_encrypted_blob($blob)) {
            return $blob;
        }
        return certification_crypto_decrypt_string($blob);
    }
}

if (!function_exists('certification_crypto_encrypt_file')) {
    /**
     * Chiffre un fichier sur place. Idempotent : un fichier déjà chiffré est laissé tel quel.
     */
    function certification_crypto_encrypt_file(string $path): bool
    {
        if (!is_file($path)) {
            return false;
        }
        $plain = @file_get_contents($path);
        if (!is_string($plain)) {
            return false;
        }
        if (certification_crypto_is_encrypted_blob($plain)) {
            return certification_crypto_decrypt_string($plain) !== null;
        }
        $blob = certification_crypto_encrypt_string($plain);
        if ($blob === null) {
            return false;
        }
        $tmp = $path . '.enc-' . bin2hex(random_bytes(4));
        $handle = @fopen($tmp, 'xb');
        if ($handle === false) {
            return false;
        }
        $written = @chmod($tmp, 0600) && @fwrite($handle, $blob) === strlen($blob) && @fflush($handle);
        fclose($handle);
        $verified = $written ? certification_crypto_read_file($tmp) : null;
        if ($verified === null || !hash_equals($plain, $verified) || !@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }
}
