<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Models\WebhookEvent;
use App\Services\Billing\SubscriptionService;
use App\Support\SecurityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Webhook público de confirmação de pagamento (sem JWT/CSRF).
 * Valida tamanho máximo de payload, allowlist opcional de IP, assinatura HMAC
 * em tempo constante, janela de timestamp anti-replay e idempotência.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    public function __invoke(Request $request, string $gateway): JsonResponse
    {
        if (! in_array($gateway, ['mercadopago', 'stripe', 'sandbox'], true)) {
            return response()->json(['error' => 'Gateway não suportado.'], 404);
        }

        // Allowlist opcional de IPs do gateway (configurável por ambiente).
        $allowedIps = (array) config('security.webhook.allowed_ips', []);
        if ($allowedIps !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowedIps)) {
            SecurityLogger::event('webhook.ip_blocked', ['gateway' => $gateway], 'warning', $request);

            return response()->json(['error' => 'Origem não autorizada.'], 403);
        }

        $rawContent = $request->getContent();
        $maxBytes = (int) config('security.webhook.max_payload_bytes', 262144);

        if (strlen($rawContent) > $maxBytes) {
            SecurityLogger::event('webhook.payload_too_large', ['gateway' => $gateway, 'bytes' => strlen($rawContent)], 'warning', $request);

            return response()->json(['error' => 'Payload excede o limite permitido.'], 413);
        }

        $secret = (string) config('services.payments.webhook_secret', '');

        if ($secret === '') {
            return response()->json(['error' => 'Webhook não configurado.'], 503);
        }

        // Janela anti-replay por timestamp (obrigatória se configurada, ou validada sempre que o header vier).
        $timestampHeader = $request->header('X-Webhook-Timestamp');
        $requireTimestamp = (bool) config('security.webhook.require_timestamp', false);

        if ($requireTimestamp && ($timestampHeader === null || $timestampHeader === '')) {
            SecurityLogger::event('webhook.timestamp_missing', ['gateway' => $gateway], 'warning', $request);

            return response()->json(['error' => 'Timestamp ausente.'], 401);
        }

        if ($timestampHeader !== null && $timestampHeader !== '') {
            $tolerance = (int) config('security.webhook.timestamp_tolerance_seconds', 300);
            if (! ctype_digit((string) $timestampHeader) || abs(time() - (int) $timestampHeader) > $tolerance) {
                SecurityLogger::event('webhook.timestamp_replay_rejected', ['gateway' => $gateway], 'warning', $request);

                return response()->json(['error' => 'Timestamp fora da janela permitida.'], 401);
            }
        }

        $assinatura = (string) ($request->header('X-Webhook-Signature') ?? '');
        $esperada = hash_hmac('sha256', $rawContent, $secret);

        if ($assinatura === '' || ! hash_equals($esperada, $assinatura)) {
            SecurityLogger::event('webhook.invalid_signature', ['gateway' => $gateway], 'warning', $request);

            return response()->json(['error' => 'Assinatura inválida.'], 401);
        }

        $payload = $request->json()->all();
        $eventId = (string) ($payload['event_id'] ?? $payload['id'] ?? '');
        $externalRef = (string) ($payload['external_reference'] ?? '');
        $status = (string) ($payload['status'] ?? '');

        if ($eventId === '' || $externalRef === '') {
            return response()->json(['error' => 'Payload incompleto.'], 422);
        }

        // Idempotência: eventos já processados retornam 200 sem duplicar efeito.
        if (WebhookEvent::query()->where('event_id', $eventId)->exists()) {
            return response()->json(['status' => 'duplicate_ignored']);
        }

        $evento = WebhookEvent::query()->create([
            'gateway' => $gateway,
            'event_id' => $eventId,
            'event_type' => (string) ($payload['event_type'] ?? $status),
            'status' => 'processing',
            'payload' => $payload,
        ]);

        $pagamento = SubscriptionPayment::query()->where('external_reference', $externalRef)->first();

        if ($pagamento === null) {
            $evento->forceFill(['status' => 'not_found', 'processed_at' => now()])->save();

            return response()->json(['status' => 'payment_not_found'], 404);
        }

        if ($status === 'approved') {
            $this->service->aprovarPagamento(
                $pagamento,
                isset($payload['gateway_payment_id']) ? (string) $payload['gateway_payment_id'] : null,
                $payload,
            );
        } elseif (in_array($status, ['refused', 'canceled', 'refunded'], true)) {
            $this->service->recusarPagamento($pagamento, $status, $payload);
        }

        $evento->forceFill(['status' => 'processed', 'processed_at' => now()])->save();

        return response()->json(['status' => 'ok']);
    }
}
