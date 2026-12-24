<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Registro estruturado de eventos de segurança com mascaramento automático
 * de campos sensíveis e disparo opcional de alerta externo via webhook.
 */
final class SecurityLogger
{
    /** @var array<int, string> */
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'senha_atual', 'token', 'secret',
        'authorization', 'cookie', 'two_factor_secret', 'recovery_codes',
        'card_number', 'cvv', 'document', 'cpf', 'cnpj', 'phone',
        'x-api-key', 'api_key', 'bearer', 'session',
    ];

    /**
     * @param  array<string, mixed>  $context
     */
    public static function event(string $event, array $context = [], string $level = 'info', ?Request $request = null): void
    {
        $req = $request ?? (app()->bound('request') ? request() : null);

        $payload = array_merge([
            'event' => $event,
            'request_id' => $req?->headers->get('X-Request-Id') ?: (string) Str::uuid(),
            'company_id' => TenantContext::id(),
            'user_id' => auth()->id(),
            'ip' => $req?->ip(),
            'method' => $req?->method(),
            'path' => $req?->path(),
            'timestamp' => now()->toIso8601String(),
        ], self::scrub($context));

        Log::log($level, 'security.'.$event, $payload);

        try {
            Log::channel('security_json')->log($level, 'security.'.$event, $payload);
        } catch (Throwable) {
            // Falha de canal secundário JSON nunca interrompe o fluxo principal.
        }

        if (in_array($level, ['warning', 'error', 'critical', 'alert'], true)) {
            self::notifyWebhook($event, $level, $payload);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function scrub(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            $keyStr = strtolower((string) $key);

            if (is_array($value)) {
                $clean[$key] = self::scrub($value);

                continue;
            }

            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $blocked) {
                if (str_contains($keyStr, $blocked)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($keyStr === 'email' && is_string($value) && str_contains($value, '@')) {
                [$local, $domain] = explode('@', $value, 2);
                $clean[$key] = mb_substr($local, 0, 2).'***@'.$domain;

                continue;
            }

            $clean[$key] = $isSensitive ? CryptoVault::maskField($keyStr, is_scalar($value) ? (string) $value : '[oculto]') : $value;
        }

        return $clean;
    }

    /** @param  array<string, mixed>  $payload */
    private static function notifyWebhook(string $event, string $level, array $payload): void
    {
        $url = (string) config('security.alerts.webhook_url', '');

        if ($url === '' || ! SafeUrl::isSafe($url)) {
            return;
        }

        try {
            Http::timeout((int) config('security.alerts.timeout_seconds', 3))
                ->asJson()
                ->post($url, [
                    'source' => config('app.name', 'NEXUS-FIELD'),
                    'level' => $level,
                    'event' => $event,
                    'details' => $payload,
                ]);
        } catch (Throwable) {
            // Alerta externo jamais pode derrubar o fluxo principal da requisição.
        }
    }
}
