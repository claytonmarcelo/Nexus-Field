<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Plan;
use App\Models\ServiceOrder;
use App\Models\SubscriptionPayment;
use App\Models\Technician;
use App\Services\Billing\SubscriptionService;
use App\Support\Auditor;
use App\Support\PlanCatalog;
use App\Support\UserContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    public function index(Request $request): View
    {
        $usuario = $request->user();
        $empresa = $usuario->company;
        $planos = PlanCatalog::ensureCommercialPlans();

        $pagamentos = $empresa !== null
            ? $empresa->subscriptionPayments()->with('plan')->latest()->limit(10)->get()
            : collect();

        $acessoLiberado = PlanCatalog::hasOperationalAccess($usuario);
        $uso = [];

        if ($empresa !== null && $empresa->plan !== null) {
            $plano = $empresa->plan;
            $uso = [
                [
                    'label' => 'Usuários ativos',
                    'atual' => $empresa->users()->whereNull('deleted_at')->count(),
                    'limite' => $plano->max_users,
                ],
                [
                    'label' => 'Técnicos cadastrados',
                    'atual' => Technician::query()->count(),
                    'limite' => $plano->max_technicians,
                ],
                [
                    'label' => 'Clientes cadastrados',
                    'atual' => Client::query()->count(),
                    'limite' => $plano->max_clients,
                ],
                [
                    'label' => 'Ordens de serviço (mês)',
                    'atual' => ServiceOrder::query()->where('created_at', '>=', now()->startOfMonth())->count(),
                    'limite' => $plano->max_service_orders_per_month,
                ],
            ];
        }

        return view('billing.index', [
            'empresa' => $empresa,
            'planos' => $planos,
            'pagamentos' => $pagamentos,
            'uso' => $uso,
            'acessoLiberado' => $acessoLiberado,
            'gateway' => $this->service->gatewayAtivo(),
        ]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $empresa = $request->user()->company;

        if ($empresa === null || $empresa->subscription_status !== 'active') {
            return back()->with('aviso', 'Não há assinatura ativa para cancelar.');
        }

        $empresa->forceFill(['subscription_status' => 'canceled'])->save();
        UserContext::invalidate();

        Auditor::gravar('assinatura cancelada', $empresa, [], 'Cancelamento solicitado pelo administrador da empresa.');

        return redirect()
            ->route('billing.index')
            ->with('aviso', 'Assinatura cancelada. Você pode contratar um novo plano a qualquer momento abaixo.');
    }

    public function checkout(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'method' => ['nullable', 'string', 'in:pix,card'],
        ]);

        $plano = Plan::query()->where('is_active', true)->findOrFail($dados['plan_id']);
        $empresa = $request->user()->company;

        if ($empresa === null) {
            return back()->with('erro', 'Nenhuma empresa vinculada à sua conta.');
        }

        $pagamento = $this->service->criarCheckout($empresa, $plano, $dados['method'] ?? 'pix');

        return redirect()
            ->route('billing.payment', $pagamento)
            ->with('status', 'Pedido de assinatura gerado. Conclua o pagamento para liberar o plano '.$plano->name.'.');
    }

    public function showPayment(Request $request, SubscriptionPayment $pagamento): View
    {
        abort_unless((int) $pagamento->company_id === (int) $request->user()->company_id, 403);

        $pagamento->load('plan');

        return view('billing.payment', [
            'pagamento' => $pagamento,
            'permiteSandbox' => $this->service->gatewayAtivo() === 'sandbox',
        ]);
    }

    public function confirmSandbox(Request $request, SubscriptionPayment $pagamento): RedirectResponse
    {
        abort_unless((int) $pagamento->company_id === (int) $request->user()->company_id, 403);

        if ($this->service->gatewayAtivo() !== 'sandbox') {
            abort(403, 'A ativação manual só existe em modo sandbox; em produção o plano é liberado apenas via webhook do gateway.');
        }

        $this->service->aprovarPagamento($pagamento, 'SBX-'.$pagamento->external_reference, [
            'source' => 'sandbox_confirmation',
            'confirmed_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('dashboard')
            ->with('status', 'Pagamento confirmado! Seu plano foi ativado e os módulos contratados já estão liberados.');
    }
}
