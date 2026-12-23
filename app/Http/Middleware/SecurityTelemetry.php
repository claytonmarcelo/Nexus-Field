<?php

namespace App\Http\Middleware;

use App\Support\SecurityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Telemetria e contenção de borda da aplicação (Zero Trust / OWASP ASVS L3):
 * - Propaga ou gera Correlation ID (`X-Request-Id`) sanitizado em toda requisição.
 * - Impõe limite máximo de payload JSON contra abuso/DoS antes do controlador.
 * - Registra eventos estruturados (401, 403, 413 e 429) com redação automática.
 */
class SecurityTelemetry
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $this->resolveRequestId($request);
        $request->headers->set('X-Request-Id', $requestId);

        Log::withContext(['request_id' => $requestId]);

        if ($this->exceedsJsonLimit($request)) {
            $maxBytes = $this->maxBytesFor($request);
            SecurityLogger::event('http.payload_too_large', [
                'bytes' => strlen((string) $request->getContent()),
                'max_bytes' => $maxBytes,
            ], 'warning', $request);

            return response()->json([
                'message' => 'O corpo da requisição excede o limite máximo permitido.',
                'request_id' => $requestId,
            ], 413, ['X-Request-Id' => $requestId]);
        }

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        $status = $response->getStatusCode();
        if (in_array($status, [401, 403, 429], true)) {
            SecurityLogger::event('http.status_'.$status, [
                'status' => $status,
                'route' => $request->route()?->getName(),
            ], $status === 429 ? 'warning' : 'info', $request);
        }

        return $response;
    }

    private function resolveRequestId(Request $request): string
    {
        $incoming = trim((string) $request->headers->get('X-Request-Id', ''));

        if ($incoming !== '' && preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming) === 1) {
            return $incoming;
        }

        return (string) Str::uuid();
    }

    private function exceedsJsonLimit(Request $request): bool
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            return false;
        }

        // Webhooks têm limite próprio mais restrito (256 KB) no PaymentWebhookController.
        if ($request->is('webhooks/payments/*')) {
            return false;
        }

        $contentType = strtolower((string) $request->headers->get('Content-Type', ''));
        if (! str_contains($contentType, 'application/json')) {
            return false;
        }

        return strlen((string) $request->getContent()) > $this->maxBytesFor($request);
    }

    private function maxBytesFor(Request $request): int
    {
        if ($request->routeIs('field.evidence.store') || $request->is('campo/ordens/*/evidencia')) {
            return (int) config('security.payload.max_evidence_bytes', 6291456);
        }

        return (int) config('security.payload.max_json_bytes', 4194304);
    }
}
