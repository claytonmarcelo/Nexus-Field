<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Services\Billing\SubscriptionService;
use App\Support\PlanCatalog;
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

        return view('billing.index', [
            'empresa' => $empresa,
            'planos' => $planos,
            'pagamentos' => $pagamentos,
            'acessoLiberado' => PlanCatalog::hasOperationalAccess($usuario),
            'gateway' => $this->service->gatewayAtivo(),
        ]);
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
