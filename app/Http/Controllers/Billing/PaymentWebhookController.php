<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Models\WebhookEvent;
use App\Services\Billing\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook público de confirmação de pagamento (sem JWT/CSRF).
 * Valida assinatura HMAC, garante idempotência via `webhook_events` e ativa o
 * plano somente mediante confirmação real do gateway.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    public function __invoke(Request $request, string $gateway): JsonResponse
    {
        if (! in_array($gateway, ['mercadopago', 'stripe', 'sandbox'], true)) {
            return response()->json(['error' => 'Gateway não suportado.'], 404);
        }

        $secret = (string) config('services.payments.webhook_secret', '');

        if ($secret === '') {
            return response()->json(['error' => 'Webhook não configurado.'], 503);
        }

        $assinatura = (string) ($request->header('X-Webhook-Signature') ?? '');
        $esperada = hash_hmac('sha256', $request->getContent(), $secret);

        if ($assinatura === '' || ! hash_equals($esperada, $assinatura)) {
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
