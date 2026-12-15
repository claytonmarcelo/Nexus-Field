<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\WebhookEvent;
use App\Services\Billing\SubscriptionService;
use App\Support\Auditor;
use App\Support\PlanCatalog;
use App\Support\UserContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    public function subscriptions(Request $request): View
    {
        $busca = trim((string) $request->query('q', ''));
        $statusFiltro = trim((string) $request->query('status', ''));

        $consulta = Company::query()
            ->with('plan')
            ->withCount('users')
            ->orderByDesc('id');

        if ($busca !== '') {
            $consulta->where(function ($q) use ($busca): void {
                $q->where('name', 'like', '%'.$busca.'%')
                    ->orWhere('slug', 'like', '%'.$busca.'%')
                    ->orWhere('email', 'like', '%'.$busca.'%');
            });
        }

        if ($statusFiltro !== '') {
            $consulta->where('subscription_status', $statusFiltro);
        }

        $empresas = $consulta->get();
        $planos = Plan::query()->orderBy('sort_order')->orderBy('price_monthly')->get();
        $pagamentos = SubscriptionPayment::query()->with(['company', 'plan'])->latest()->limit(15)->get();
        $webhooks = WebhookEvent::query()->latest()->limit(15)->get();

        // KPIs executivos no padrão do Nexus Control App e Nexus Business Manager.
        $mrr = (float) DB::table('companies')
            ->join('plans', 'plans.id', '=', 'companies.plan_id')
            ->whereNull('companies.deleted_at')
            ->whereIn('companies.subscription_status', ['active', 'past_due'])
            ->sum('plans.price_monthly');

        $receita30d = (float) SubscriptionPayment::query()
            ->where('status', SubscriptionPayment::STATUS_APPROVED)
            ->where('paid_at', '>=', now()->subDays(30))
            ->sum('amount');

        $pagamentos30d = SubscriptionPayment::query()
            ->where('status', SubscriptionPayment::STATUS_APPROVED)
            ->where('paid_at', '>=', now()->subDays(30))
            ->count();

        $contagens = Company::query()
            ->selectRaw(
                "sum(case when subscription_status = 'active' then 1 else 0 end) as ativas, "
                ."sum(case when subscription_status = 'pending_payment' then 1 else 0 end) as pendentes, "
                ."sum(case when subscription_status in ('past_due', 'expired', 'canceled') then 1 else 0 end) as risco"
            )
            ->first();

        $webhooksFalha = WebhookEvent::query()->whereIn('status', ['failed', 'not_found'])->count();

        return view('platform.subscriptions.index', [
            'empresas' => $empresas,
            'planos' => $planos,
            'pagamentos' => $pagamentos,
            'webhooks' => $webhooks,
            'busca' => $busca,
            'statusFiltro' => $statusFiltro,
            'resumo' => [
                'mrr' => $mrr,
                'receita_30d' => $receita30d,
                'pagamentos_30d' => $pagamentos30d,
                'ativas' => (int) ($contagens->ativas ?? 0),
                'pendentes' => (int) ($contagens->pendentes ?? 0),
                'risco' => (int) ($contagens->risco ?? 0),
                'webhooks_total' => $webhooks->count(),
                'webhooks_falha' => $webhooksFalha,
            ],
        ]);
    }

    public function updateSubscription(Request $request, Company $empresa): RedirectResponse
    {
        $dados = $request->validate([
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'subscription_status' => ['required', 'string', Rule::in(['pending_payment', 'trial', 'active', 'past_due', 'expired', 'canceled'])],
            'company_status' => ['nullable', 'string', Rule::in(['active', 'suspended'])],
            'extend_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $estender = (int) ($dados['extend_days'] ?? 0);
        $novaValidade = $empresa->expires_at;

        if ($estender > 0) {
            $base = $empresa->expires_at !== null && $empresa->expires_at->isFuture()
                ? $empresa->expires_at->copy()
                : now();
            $novaValidade = $base->addDays($estender);
        }

        $empresa->forceFill([
            'plan_id' => $dados['plan_id'] ?? null,
            'subscription_status' => $dados['subscription_status'],
            'status' => $dados['company_status'] ?? $empresa->status,
            'subscribed_at' => $dados['subscription_status'] === 'active' ? ($empresa->subscribed_at ?? now()) : $empresa->subscribed_at,
            'expires_at' => $novaValidade,
        ])->save();

        UserContext::invalidate();

        $motivo = trim((string) ($dados['reason'] ?? ''));

        Auditor::gravar(
            'assinatura ajustada',
            $empresa,
            $dados,
            $motivo !== '' ? 'Ajuste administrativo: '.$motivo : 'Plano ou status de assinatura atualizado pela conta raiz.',
        );

        return back()->with('status', 'Assinatura de '.$empresa->name.' atualizada.');
    }

    public function reprocessWebhook(WebhookEvent $evento, SubscriptionService $service): RedirectResponse
    {
        $payload = is_array($evento->payload) ? $evento->payload : [];
        $externalRef = (string) ($payload['external_reference'] ?? '');
        $status = (string) ($payload['status'] ?? '');

        if ($externalRef === '') {
            return back()->with('erro', 'Este evento de webhook não possui referência de pagamento.');
        }

        $pagamento = SubscriptionPayment::query()->where('external_reference', $externalRef)->first();

        if ($pagamento === null) {
            return back()->with('erro', 'Pagamento não encontrado para a referência '.$externalRef.'.');
        }

        if ($status === 'approved') {
            $service->aprovarPagamento(
                $pagamento,
                isset($payload['gateway_payment_id']) ? (string) $payload['gateway_payment_id'] : null,
                $payload,
            );
        } elseif (in_array($status, ['refused', 'canceled', 'refunded'], true)) {
            $service->recusarPagamento($pagamento, $status, $payload);
        }

        $evento->forceFill([
            'status' => 'processed',
            'processed_at' => now(),
            'error' => null,
        ])->save();

        return back()->with('status', 'Webhook '.$evento->event_id.' reprocessado com sucesso.');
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
