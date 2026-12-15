<?php

namespace App\Services\Billing;

use App\Models\Company;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Support\Auditor;
use App\Support\UserContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SubscriptionService
{
    public function gatewayAtivo(): string
    {
        return (string) config('services.payments.gateway', 'sandbox');
    }

    public function criarCheckout(Company $company, Plan $plan, string $method = 'pix'): SubscriptionPayment
    {
        return SubscriptionPayment::query()->create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'gateway' => $this->gatewayAtivo(),
            'external_reference' => 'NF-'.$company->id.'-'.Str::upper(Str::random(10)),
            'method' => in_array($method, ['pix', 'card'], true) ? $method : 'pix',
            'status' => SubscriptionPayment::STATUS_PENDING,
            'amount' => $plan->price_monthly,
        ]);
    }

    /** @param array<string, mixed> $payload */
    public function aprovarPagamento(
        SubscriptionPayment $payment,
        ?string $gatewayPaymentId = null,
        array $payload = [],
    ): void {
        if ($payment->status === SubscriptionPayment::STATUS_APPROVED) {
            return;
        }

        DB::transaction(function () use ($payment, $gatewayPaymentId, $payload): void {
            $agora = now();

            $payment->forceFill([
                'status' => SubscriptionPayment::STATUS_APPROVED,
                'gateway_payment_id' => $gatewayPaymentId ?? $payment->gateway_payment_id ?? ('PAY-'.Str::upper(Str::random(12))),
                'paid_at' => $agora,
                'payload' => $payload !== [] ? $payload : $payment->payload,
            ])->save();

            $company = $payment->company()->firstOrFail();
            $company->forceFill([
                'plan_id' => $payment->plan_id,
                'subscription_status' => 'active',
                'subscribed_at' => $company->subscribed_at ?? $agora,
                'expires_at' => $agora->copy()->addMonth(),
                'status' => 'active',
            ])->save();

            UserContext::invalidate();

            Auditor::gravar(
                'assinatura ativada',
                $company,
                [
                    'plan_id' => $payment->plan_id,
                    'payment_id' => $payment->id,
                    'amount' => (float) $payment->amount,
                ],
                'Pagamento confirmado e plano ativado.',
            );
        });
    }

    /** @param array<string, mixed> $payload */
    public function recusarPagamento(
        SubscriptionPayment $payment,
        string $status = SubscriptionPayment::STATUS_REFUSED,
        array $payload = [],
    ): void {
        $payment->forceFill([
            'status' => $status,
            'payload' => $payload !== [] ? $payload : $payment->payload,
        ])->save();

        if (in_array($status, [SubscriptionPayment::STATUS_REFUNDED, SubscriptionPayment::STATUS_CANCELED], true)) {
            $company = $payment->company;

            if ($company !== null && $company->subscription_status === 'active') {
                $company->forceFill(['subscription_status' => 'past_due'])->save();
                UserContext::invalidate();
            }
        }
    }
}
