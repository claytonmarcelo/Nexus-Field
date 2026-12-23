<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Criptografia de Dados Sensíveis (AES-256-GCM com rotação de chaves)
    |--------------------------------------------------------------------------
    */
    'crypto' => [
        'key_version' => env('NEXUS_CRYPTO_KEY_VERSION', 'v1'),
        'key' => env('NEXUS_CRYPTO_KEY'),
        // Mapa opcional separado por vírgula no formato "v0:base64:...,v1:base64:..."
        // usado apenas para descriptografar registros antigos durante rotação.
        'previous_keys' => array_filter(array_map('trim', explode(',', (string) env('NEXUS_CRYPTO_PREVIOUS_KEYS', '')))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks de Pagamento — Anti-replay, Limite de Payload e Allowlist
    |--------------------------------------------------------------------------
    */
    'webhook' => [
        'max_payload_bytes' => (int) env('PAYMENT_WEBHOOK_MAX_BYTES', 262144), // 256 KB
        'timestamp_tolerance_seconds' => (int) env('PAYMENT_WEBHOOK_TIMESTAMP_TOLERANCE', 300), // 5 min
        'require_timestamp' => filter_var(env('PAYMENT_WEBHOOK_REQUIRE_TIMESTAMP', false), FILTER_VALIDATE_BOOLEAN),
        'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('PAYMENT_WEBHOOK_ALLOWED_IPS', ''))))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alertas de Segurança (Webhook externo opcional: Slack/Discord/Telegram)
    |--------------------------------------------------------------------------
    */
    'alerts' => [
        'webhook_url' => env('SECURITY_ALERT_WEBHOOK_URL'),
        'timeout_seconds' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Limites de Payload JSON (Anti-DoS na camada de aplicação)
    |--------------------------------------------------------------------------
    */
    'payload' => [
        'max_json_bytes' => (int) env('SECURITY_MAX_JSON_BYTES', 4194304), // 4 MB
        'max_evidence_bytes' => (int) env('SECURITY_MAX_EVIDENCE_BYTES', 6291456), // 6 MB (2 fotos câmera)
    ],

    /*
    |--------------------------------------------------------------------------
    | Autenticação em Dois Fatores (2FA TOTP)
    |--------------------------------------------------------------------------
    */
    'two_factor' => [
        'issuer' => env('APP_NAME', 'NEXUS-FIELD'),
        'window' => 1,
    ],
];
