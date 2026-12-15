<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Support\Auditor;
use App\Support\PlanCatalog;
use App\Support\UserContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Painel administrativo da conta raiz: CRUD de planos comerciais (cores,
 * estrelas, preço, limites e módulos liberados) e gestão de assinaturas.
 */
class PlatformPlanController extends Controller
{
    public function index(): View
    {
        PlanCatalog::ensureCommercialPlans();

        $planos = Plan::query()
            ->withCount('companies')
            ->orderBy('sort_order')
            ->orderBy('price_monthly')
            ->orderBy('id')
            ->get();

        return view('platform.plans.index', [
            'planos' => $planos,
            'catalogoFeatures' => PlanCatalog::FEATURES,
            'tons' => PlanCatalog::ACCENT_TONES,
        ]);
    }

    public function create(): View
    {
        return view('platform.plans.form', [
            'plano' => new Plan([
                'stars' => 3,
                'icon' => 'fa-solid fa-layer-group',
                'accent_tone' => 'core',
                'sort_order' => 10,
                'is_active' => true,
                'features' => ['orders', 'tickets', 'agenda'],
            ]),
            'catalogoFeatures' => PlanCatalog::FEATURES,
            'tons' => PlanCatalog::ACCENT_TONES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request);
        $dados['slug'] = $this->slugUnico($dados['name']);

        $plano = Plan::query()->create($dados);
        Cache::forget('plans:public:v1');

        Auditor::gravar('plano criado', $plano, ['price_monthly' => $plano->price_monthly], 'Plano comercial criado na plataforma.');

        return redirect()
            ->route('platform.plans.index')
            ->with('status', 'Plano '.$plano->name.' criado com sucesso.');
    }

    public function edit(Plan $plano): View
    {
        return view('platform.plans.form', [
            'plano' => $plano,
            'catalogoFeatures' => PlanCatalog::FEATURES,
            'tons' => PlanCatalog::ACCENT_TONES,
        ]);
    }

    public function update(Request $request, Plan $plano): RedirectResponse
    {
        $dados = $this->validar($request);
        $plano->update($dados);
        Cache::forget('plans:public:v1');

        Auditor::gravar('plano atualizado', $plano, ['price_monthly' => $plano->price_monthly], 'Plano comercial atualizado na plataforma.');

        return redirect()
            ->route('platform.plans.index')
            ->with('status', 'Plano '.$plano->name.' atualizado.');
    }

    public function subscriptions(): View
    {
        $empresas = Company::query()
            ->with('plan')
            ->withCount('users')
            ->orderByDesc('id')
            ->get();

        $planos = Plan::query()->orderBy('sort_order')->orderBy('price_monthly')->get();
        $pagamentos = SubscriptionPayment::query()->with(['company', 'plan'])->latest()->limit(15)->get();

        return view('platform.subscriptions.index', [
            'empresas' => $empresas,
            'planos' => $planos,
            'pagamentos' => $pagamentos,
        ]);
    }

    public function updateSubscription(Request $request, Company $empresa): RedirectResponse
    {
        $dados = $request->validate([
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'subscription_status' => ['required', 'string', Rule::in(['pending_payment', 'trial', 'active', 'past_due', 'expired', 'canceled'])],
        ]);

        $empresa->forceFill([
            'plan_id' => $dados['plan_id'] ?? null,
            'subscription_status' => $dados['subscription_status'],
            'subscribed_at' => $dados['subscription_status'] === 'active' ? ($empresa->subscribed_at ?? now()) : $empresa->subscribed_at,
        ])->save();

        UserContext::invalidate();

        Auditor::gravar(
            'assinatura ajustada',
            $empresa,
            $dados,
            'Plano ou status de assinatura atualizado pela conta raiz.',
        );

        return back()->with('status', 'Assinatura de '.$empresa->name.' atualizada.');
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        $dados = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'price_monthly' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'stars' => ['required', 'integer', 'between:1,5'],
            'icon' => ['required', 'string', 'max:80'],
            'accent_tone' => ['required', 'string', Rule::in(array_keys(PlanCatalog::ACCENT_TONES))],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'max_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'max_technicians' => ['required', 'integer', 'min:1', 'max:100000'],
            'max_clients' => ['required', 'integer', 'min:1', 'max:1000000'],
            'max_service_orders_per_month' => ['required', 'integer', 'min:1', 'max:1000000'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', Rule::in(array_keys(PlanCatalog::FEATURES))],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $dados['features'] = array_values($dados['features'] ?? []);
        $dados['is_active'] = $request->boolean('is_active');

        return $dados;
    }

    private function slugUnico(string $nome): string
    {
        $base = Str::slug($nome) ?: 'plano';
        $slug = $base;
        $i = 2;

        while (Plan::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
