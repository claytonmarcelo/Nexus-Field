<?php

/*
 * Política CORS estrita por ambiente (Zero Trust / OWASP ASVS L3).
 *
 * Nunca utiliza curinga (`*`) e mantém `supports_credentials = false` para
 * impedir leitura cross-origin autenticada por cookies.
 */
$rawOrigins = (string) env('CORS_ALLOWED_ORIGINS', '');
$allowedOrigins = array_values(array_filter(
    array_map('trim', explode(',', $rawOrigins)),
    static fn (string $origin): bool => $origin !== '' && $origin !== '*',
));

if ($allowedOrigins === []) {
    $appUrl = rtrim(trim((string) env('APP_URL', '')), '/');
    if ($appUrl !== '' && $appUrl !== '*') {
        $allowedOrigins[] = $appUrl;
    }
}

return [
    'paths' => ['api/*', 'gps/ao-vivo', 'gps/alertas-mensais', 'gps/geo/buscar', 'gps/geo/reverso', 'health/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Accept', 'X-Requested-With', 'X-CSRF-TOKEN', 'X-Request-Id'],

    'exposed_headers' => ['X-Request-Id', 'Retry-After'],

    'max_age' => 600,

    'supports_credentials' => false,
];
