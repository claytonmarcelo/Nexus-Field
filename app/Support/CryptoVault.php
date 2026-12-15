<?php

namespace App\Support;

use RuntimeException;

/**
 * Cofre de criptografia de nível de aplicação (AES-256-GCM) com versionamento
 * de chave para permitir rotação sem derrubar dados existentes, além de
 * mascaramento de PII para logs e auditoria (LGPD).
 */
final class CryptoVault
{
    private const CIPHER = 'aes-256-gcm';

    private const PREFIX = 'NFENC:';

    public static function encrypt(string $plaintext): string
    {
        $version = (string) config('security.crypto.key_version', 'v1');
        $key = self::resolveKey($version);
        $iv = random_bytes(12);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $version,
            16,
        );

        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('Falha ao criptografar dado sensível com AES-256-GCM.');
        }

        return self::PREFIX.$version.':'.base64_encode($iv.$tag.$ciphertext);
    }

    public static function decrypt(string $payload): string
    {
        if (! self::isEncrypted($payload)) {
            return $payload;
        }

        $body = substr($payload, strlen(self::PREFIX));
        $parts = explode(':', $body, 2);

        if (count($parts) !== 2) {
            throw new RuntimeException('Formato de envelope criptográfico inválido.');
        }

        [$version, $encoded] = $parts;
        $raw = base64_decode($encoded, true);

        if ($raw === false || strlen($raw) < 28) {
            throw new RuntimeException('Carga criptográfica corrompida.');
        }

        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);
        $key = self::resolveKey($version);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $version,
        );

        if ($plaintext === false) {
            throw new RuntimeException('Falha de integridade ao descriptografar dado sensível.');
        }

        return $plaintext;
    }

    public static function isEncrypted(?string $value): bool
    {
        return is_string($value) && str_starts_with($value, self::PREFIX);
    }

    /**
     * Mascara CPF/CNPJ, telefone ou e-mail para logs e trilha de auditoria.
     */
    public static function maskField(string $field, mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return $value;
        }

        $normalized = strtolower($field);

        if (str_contains($normalized, 'secret') || str_contains($normalized, 'token') || str_contains($normalized, 'password') || str_contains($normalized, 'recovery')) {
            return '[oculto]';
        }

        if (in_array($normalized, ['document', 'cpf', 'cnpj'], true)) {
            $digits = preg_replace('/\D+/', '', $value) ?? '';
            if (strlen($digits) >= 4) {
                return str_repeat('*', max(0, strlen($digits) - 4)).substr($digits, -4);
            }

            return '***';
        }

        if (in_array($normalized, ['phone', 'telefone', 'celular'], true)) {
            $digits = preg_replace('/\D+/', '', $value) ?? '';
            if (strlen($digits) >= 4) {
                return str_repeat('*', max(0, strlen($digits) - 4)).substr($digits, -4);
            }

            return '***';
        }

        return $value;
    }

    private static function resolveKey(string $version): string
    {
        $currentVersion = (string) config('security.crypto.key_version', 'v1');

        if ($version === $currentVersion) {
            $rawKey = (string) (config('security.crypto.key') ?: config('app.key') ?: '');

            return self::deriveBinaryKey($rawKey, $version);
        }

        foreach ((array) config('security.crypto.previous_keys', []) as $entry) {
            if (! is_string($entry) || ! str_contains($entry, ':')) {
                continue;
            }

            [$entryVersion, $entryKey] = explode(':', $entry, 2);

            if (trim($entryVersion) === $version) {
                return self::deriveBinaryKey(trim($entryKey), $version);
            }
        }

        throw new RuntimeException("Chave de criptografia para a versão [{$version}] não configurada.");
    }

    private static function deriveBinaryKey(string $rawKey, string $version): string
    {
        if ($rawKey === '') {
            throw new RuntimeException('Nenhuma chave de criptografia (NEXUS_CRYPTO_KEY ou APP_KEY) configurada.');
        }

        if (str_starts_with($rawKey, 'base64:')) {
            $decoded = base64_decode(substr($rawKey, 7), true);
            $rawKey = $decoded !== false ? $decoded : $rawKey;
        }

        return hash_hkdf('sha256', $rawKey, 32, 'nexusfield-vault-'.$version);
    }
}
