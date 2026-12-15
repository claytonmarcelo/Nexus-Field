<?php

namespace App\Support;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Catálogo central dos módulos controlados por plano e dos planos comerciais
 * padrão do NEXUS-FIELD. A checagem real acontece no servidor (middlewares);
 * a interface apenas reflete o que o plano da empresa autoriza.
 */
final class PlanCatalog
{
    /**
     * Módulos reais do NEXUS-FIELD exibidos na tabela comparativa e verificados
     * no backend. Ordem fixa para que os cartões comparem linha por linha.
     *
     * @var array<string, string>
     */
    public const FEATURES = [
        'orders' => 'Ordens de serviço e visitas',
        'tickets' => 'Chamados com fila de SLA',
        'agenda' => 'Agenda operacional por técnico',
        'gps' => 'Mapa GPS em tempo real',
        'stock' => 'Estoque central e carga técnica',
        'financial' => 'Carteira financeira e cobranças',
        'reports' => 'Relatórios gerenciais e exportação',
        'organization' => 'Filiais, setores, cargos e vínculos',
        'audit' => 'Trilha completa de auditoria',
    ];

    /**
     * Tons disponíveis dentro da paleta original verde-cromada do NEXUS-FIELD.
     *
     * @var array<string, string>
     */
    public const ACCENT_TONES = [
        'deep' => 'Verde Profundo (Base)',
        'core' => 'Verde Núcleo (Destaque)',
        'vivid' => 'Verde Esmeralda (Premium)',
    ];

    /**
     * Planos comerciais padrão semeados automaticamente quando a tabela ainda
     * não possui planos pagos configurados.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function defaultPlans(): array
    {
        return [
            [
                'slug' => 'essencial',
                'name' => 'Essencial',
                'description' => 'Para equipes em campo que precisam organizar ordens, chamados e agenda.',
                'max_users' => 5,
                'max_technicians' => 5,
                'max_clients' => 250,
                'max_service_orders_per_month' => 500,
                'price_monthly' => 149.00,
                'stars' => 2,
                'icon' => 'fa-solid fa-compass',
                'accent_tone' => 'deep',
                'sort_order' => 1,
                'features' => ['orders', 'tickets', 'agenda'],
                'is_active' => true,
            ],
            [
                'slug' => 'profissional',
                'name' => 'Profissional',
                'description' => 'Operação completa com GPS em campo, controle de estoque e financeiro integrado.',
                'max_users' => 15,
                'max_technicians' => 15,
                'max_clients' => 1500,
                'max_service_orders_per_month' => 2500,
                'price_monthly' => 299.00,
                'stars' => 3,
                'icon' => 'fa-solid fa-arrows-rotate',
                'accent_tone' => 'core',
                'sort_order' => 2,
                'features' => ['orders', 'tickets', 'agenda', 'gps', 'stock', 'financial'],
                'is_active' => true,
            ],
            [
                'slug' => 'enterprise',
                'name' => 'Enterprise',
                'description' => 'Governança total multifilial com relatórios, estrutura organizacional e auditoria.',
                'max_users' => 100,
                'max_technicians' => 100,
                'max_clients' => 10000,
                'max_service_orders_per_month' => 20000,
                'price_monthly' => 599.00,
                'stars' => 5,
                'icon' => 'fa-solid fa-gears',
                'accent_tone' => 'vivid',
                'sort_order' => 3,
                'features' => array_keys(self::FEATURES),
                'is_active' => true,
            ],
        ];
    }

    public const CACHE_KEY = 'plans:commercial:v1';

    /** Garante que os 3 planos comerciais padrão existam e usa cache curto para evitar idas ao TiDB em cada página. */
    public static function ensureCommercialPlans(): Collection
    {
        if (app()->runningUnitTests()) {
            return self::loadOrSeedCommercialPlans();
        }

        $atributos = Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes(10),
            static fn (): array => self::loadOrSeedCommercialPlans()
                ->map(static fn (Plan $plano): array => $plano->getAttributes())
                ->all(),
        );

        return new EloquentCollection(array_map(static function (array $attrs): Plan {
            $modelo = new Plan;
            $modelo->forceFill($attrs);
            $modelo->exists = true;
            $modelo->syncOriginal();

            return $modelo;
        }, $atributos));
    }

    private static function loadOrSeedCommercialPlans(): Collection
    {
        $comerciais = Plan::query()
            ->where('is_active', true)
            ->where('price_monthly', '>', 0)
            ->orderBy('sort_order')
            ->orderBy('price_monthly')
            ->orderBy('id')
            ->get();

        if ($comerciais->isNotEmpty()) {
            return $comerciais;
        }

        foreach (self::defaultPlans() as $dados) {
            Plan::query()->firstOrCreate(['slug' => $dados['slug']], $dados);
        }

        return Plan::query()
            ->where('is_active', true)
            ->where('price_monthly', '>', 0)
            ->orderBy('sort_order')
            ->orderBy('price_monthly')
            ->orderBy('id')
            ->get();
    }

    /** Verifica se o usuário tem assinatura ativa que libera navegação operacional. */
    public static function hasOperationalAccess(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isRoot()) {
            return true;
        }

        $company = $user->company;

        if ($company === null || $company->status !== 'active') {
            return false;
        }

        return in_array($company->subscription_status, ['active', 'trial'], true);
    }

    /** Verifica se o plano da empresa libera o módulo informado. */
    public static function allowsFeature(?User $user, string $feature): bool
    {
        if (! self::hasOperationalAccess($user)) {
            return false;
        }

        if ($user->isRoot()) {
            return true;
        }

        $plan = $user->company?->plan;

        if ($plan === null) {
            return false;
        }

        return $plan->hasFeature($feature);
    }

    /** Mapeamento de chave de feature para rótulo humano. */
    public static function featureLabel(string $feature): string
    {
        return self::FEATURES[$feature] ?? ucfirst($feature);
    }
}
