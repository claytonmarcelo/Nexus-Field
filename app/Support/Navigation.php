<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Mapa unificado do menu lateral em 3 grupos:
 * 1. Visão Geral
 * 2. Comercial & Operação (com cadeado nos módulos fora do plano contratado)
 * 3. Administração & Sistema (incluindo CMS & Preloader e telas da conta raiz)
 */
class Navigation
{
    /**
     * @return array<int, array{label: string, items: array<int, array{label: string, route: string, permission: string|null, icon: string, feature?: string, root?: bool}>}>
     */
    public static function sections(): array
    {
        return [
            [
                'label' => 'Visão Geral',
                'items' => [
                    [
                        'label' => 'Dashboard',
                        'route' => 'dashboard',
                        'permission' => 'dashboard.view',
                        'icon' => 'fa-solid fa-gauge-high',
                    ],
                    [
                        'label' => 'Notificações',
                        'route' => 'notifications.index',
                        'permission' => 'notifications.view',
                        'icon' => 'fa-regular fa-bell',
                    ],
                ],
            ],
            [
                'label' => 'Comercial & Operação',
                'items' => [
                    [
                        'label' => 'Ordens de serviço',
                        'route' => 'orders.index',
                        'permission' => 'orders.view',
                        'feature' => 'orders',
                        'icon' => 'fa-solid fa-clipboard-list',
                    ],
                    [
                        'label' => 'Chamados',
                        'route' => 'tickets.index',
                        'permission' => 'tickets.view',
                        'feature' => 'tickets',
                        'icon' => 'fa-solid fa-headset',
                    ],
                    [
                        'label' => 'Agenda',
                        'route' => 'agenda.index',
                        'permission' => 'agenda.view',
                        'feature' => 'agenda',
                        'icon' => 'fa-solid fa-calendar-days',
                    ],
                    [
                        'label' => 'Visitas de campo',
                        'route' => 'checkins.index',
                        'permission' => 'orders.view',
                        'feature' => 'orders',
                        'icon' => 'fa-solid fa-route',
                    ],
                    [
                        'label' => 'Mapa GPS',
                        'route' => 'gps.index',
                        'permission' => 'orders.view',
                        'feature' => 'gps',
                        'icon' => 'fa-solid fa-map-location-dot',
                    ],
                    [
                        'label' => 'Aplicativo de Campo',
                        'route' => 'field.app',
                        'permission' => 'orders.view',
                        'feature' => 'gps',
                        'icon' => 'fa-solid fa-mobile-screen-button',
                    ],
                    [
                        'label' => 'Estoque',
                        'route' => 'movements.index',
                        'permission' => 'stock.view',
                        'feature' => 'stock',
                        'icon' => 'fa-solid fa-right-left',
                    ],
                    [
                        'label' => 'Financeiro',
                        'route' => 'financial.index',
                        'permission' => 'financial.view',
                        'feature' => 'financial',
                        'icon' => 'fa-solid fa-sack-dollar',
                    ],
                    [
                        'label' => 'Relatórios',
                        'route' => 'reports.index',
                        'permission' => 'reports.view',
                        'feature' => 'reports',
                        'icon' => 'fa-solid fa-chart-column',
                    ],
                    [
                        'label' => 'Clientes',
                        'route' => 'clients.index',
                        'permission' => 'clients.view',
                        'icon' => 'fa-solid fa-building-user',
                    ],
                    [
                        'label' => 'Técnicos',
                        'route' => 'technicians.index',
                        'permission' => 'technicians.view',
                        'icon' => 'fa-solid fa-user-gear',
                    ],
                    [
                        'label' => 'Equipes',
                        'route' => 'teams.index',
                        'permission' => 'teams.view',
                        'icon' => 'fa-solid fa-users-rectangle',
                    ],
                    [
                        'label' => 'Especialidades',
                        'route' => 'specialties.index',
                        'permission' => 'technicians.view',
                        'icon' => 'fa-solid fa-certificate',
                    ],
                    [
                        'label' => 'Serviços',
                        'route' => 'services.index',
                        'permission' => 'services.view',
                        'icon' => 'fa-solid fa-screwdriver-wrench',
                    ],
                    [
                        'label' => 'Produtos',
                        'route' => 'products.index',
                        'permission' => 'products.view',
                        'icon' => 'fa-solid fa-boxes-stacked',
                    ],
                    [
                        'label' => 'Categorias de serviço',
                        'route' => 'categories.index',
                        'permission' => 'services.view',
                        'icon' => 'fa-solid fa-layer-group',
                    ],
                    [
                        'label' => 'Assinatura & Planos',
                        'route' => 'billing.index',
                        'permission' => 'settings.view',
                        'icon' => 'fa-solid fa-crown',
                    ],
                ],
            ],
            [
                'label' => 'Administração & Sistema',
                'items' => [
                    [
                        'label' => 'Usuários',
                        'route' => 'users.index',
                        'permission' => 'users.view',
                        'icon' => 'fa-solid fa-user-shield',
                    ],
                    [
                        'label' => 'Papéis',
                        'route' => 'roles.index',
                        'permission' => 'roles.view',
                        'icon' => 'fa-solid fa-key',
                    ],
                    [
                        'label' => 'Organização',
                        'route' => 'organization.index',
                        'permission' => 'organization.view',
                        'feature' => 'organization',
                        'icon' => 'fa-solid fa-sitemap',
                    ],
                    [
                        'label' => 'Empresas',
                        'route' => 'cadastro.create',
                        'permission' => 'organization.create',
                        'icon' => 'fa-solid fa-building-columns',
                    ],
                    [
                        'label' => 'Configurações',
                        'route' => 'settings.index',
                        'permission' => 'settings.view',
                        'icon' => 'fa-solid fa-sliders',
                    ],
                    [
                        'label' => 'Auditoria',
                        'route' => 'audit.index',
                        'permission' => 'audit.view',
                        'feature' => 'audit',
                        'icon' => 'fa-solid fa-shield-halved',
                    ],
                    [
                        'label' => 'CMS & Site Público',
                        'route' => 'platform.cms.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-wand-magic-sparkles',
                    ],
                    [
                        'label' => 'Gerenciar planos',
                        'route' => 'platform.plans.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-tags',
                    ],
                    [
                        'label' => 'Assinaturas',
                        'route' => 'platform.subscriptions.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-building-circle-check',
                    ],
                    [
                        'label' => 'Mapa de rotas',
                        'route' => 'platform.routes.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-diagram-project',
                    ],
                    [
                        'label' => 'Status, Cron & Backups',
                        'route' => 'platform.status.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-heart-pulse',
                    ],
                    [
                        'label' => 'E-mail & SMTP',
                        'route' => 'settings.index',
                        'permission' => 'settings.view',
                        'icon' => 'fa-solid fa-envelope-open-text',
                    ],
                    [
                        'label' => 'Segurança & Proteção',
                        'route' => 'platform.security.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-user-lock',
                    ],
                ],
            ],
            [
                'label' => 'Minha Conta',
                'items' => [
                    [
                        'label' => 'Meu Perfil',
                        'route' => 'profile.show',
                        'permission' => null,
                        'icon' => 'fa-regular fa-id-badge',
                    ],
                    [
                        'label' => 'Editar dados & segurança',
                        'route' => 'profile.show',
                        'permission' => null,
                        'icon' => 'fa-solid fa-user-pen',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{label: string, items: array<int, array{label: string, url: string, icon: string, active: bool, locked?: bool}>}>
     */
    public static function for(User $user): array
    {
        // Conta nova ou sem pagamento confirmado: navegação estritamente limitada
        // à tela de escolha/pagamento de plano e ao próprio perfil.
        if (! PlanCatalog::hasOperationalAccess($user)) {
            $restrito = [];

            if (Route::has('billing.index')) {
                $restrito[] = [
                    'label' => 'Assinatura & Planos',
                    'url' => route('billing.index'),
                    'icon' => 'fa-solid fa-crown',
                    'active' => request()->routeIs('billing.*'),
                ];
            }

            if (Route::has('profile.show')) {
                $restrito[] = [
                    'label' => 'Meu perfil',
                    'url' => route('profile.show'),
                    'icon' => 'fa-regular fa-id-badge',
                    'active' => request()->routeIs('profile.*'),
                ];
            }

            return $restrito === [] ? [] : [['label' => 'Acesso inicial', 'items' => $restrito]];
        }

        // Navegação exclusiva para Técnico / Funcionário de Campo (sem menus administrativos).
        if (self::isFieldOnly($user)) {
            return self::buildScopedSections($user, [
                [
                    'label' => 'Minha Rota',
                    'items' => [
                        ['label' => 'Aplicativo de Campo', 'route' => 'field.app', 'permission' => 'orders.view', 'feature' => 'gps', 'icon' => 'fa-solid fa-mobile-screen-button'],
                        ['label' => 'Visitas de campo', 'route' => 'checkins.index', 'permission' => 'orders.view', 'feature' => 'orders', 'icon' => 'fa-solid fa-route'],
                        ['label' => 'Mapa GPS', 'route' => 'gps.index', 'permission' => 'orders.view', 'feature' => 'gps', 'icon' => 'fa-solid fa-map-location-dot'],
                        ['label' => 'Notificações', 'route' => 'notifications.index', 'permission' => 'notifications.view', 'icon' => 'fa-regular fa-bell'],
                    ],
                ],
                [
                    'label' => 'Meus Atendimentos',
                    'items' => [
                        ['label' => 'Ordens de serviço', 'route' => 'orders.index', 'permission' => 'orders.view', 'feature' => 'orders', 'icon' => 'fa-solid fa-clipboard-list'],
                        ['label' => 'Chamados', 'route' => 'tickets.index', 'permission' => 'tickets.view', 'feature' => 'tickets', 'icon' => 'fa-solid fa-headset'],
                        ['label' => 'Agenda', 'route' => 'agenda.index', 'permission' => 'agenda.view', 'feature' => 'agenda', 'icon' => 'fa-solid fa-calendar-days'],
                        ['label' => 'Estoque', 'route' => 'movements.index', 'permission' => 'stock.view', 'feature' => 'stock', 'icon' => 'fa-solid fa-right-left'],
                    ],
                ],
                [
                    'label' => 'Minha Conta',
                    'items' => [
                        ['label' => 'Meu Perfil', 'route' => 'profile.show', 'permission' => null, 'icon' => 'fa-regular fa-id-badge'],
                    ],
                ],
            ]);
        }

        // Navegação exclusiva para Cliente final (sem menus operacionais internos ou admin).
        if (self::isClientOnly($user)) {
            return self::buildScopedSections($user, [
                [
                    'label' => 'Portal do Cliente',
                    'items' => [
                        ['label' => 'Dashboard', 'route' => 'dashboard', 'permission' => 'dashboard.view', 'icon' => 'fa-solid fa-gauge-high'],
                        ['label' => 'Ordens de serviço', 'route' => 'orders.index', 'permission' => 'orders.view', 'feature' => 'orders', 'icon' => 'fa-solid fa-clipboard-list'],
                        ['label' => 'Chamados', 'route' => 'tickets.index', 'permission' => 'tickets.view', 'feature' => 'tickets', 'icon' => 'fa-solid fa-headset'],
                        ['label' => 'Notificações', 'route' => 'notifications.index', 'permission' => 'notifications.view', 'icon' => 'fa-regular fa-bell'],
                    ],
                ],
                [
                    'label' => 'Minha Conta',
                    'items' => [
                        ['label' => 'Meu Perfil', 'route' => 'profile.show', 'permission' => null, 'icon' => 'fa-regular fa-id-badge'],
                    ],
                ],
            ]);
        }

        return self::buildScopedSections($user, static::sections());
    }

    /**
     * Abas inferiores exclusivas do celular (`< 992px`), estritamente filtradas
     * pela função do usuário (Zero Trust RBAC).
     *
     * @return list<array{label: string, url: string, icon: string, active: bool}>
     */
    public static function mobileTabs(User $user): array
    {
        if (! PlanCatalog::hasOperationalAccess($user)) {
            return [];
        }

        $candidatos = match (true) {
            self::isFieldOnly($user) => [
                ['label' => 'Rota', 'route' => 'field.app', 'permission' => 'orders.view', 'feature' => 'gps', 'icon' => 'fa-solid fa-route'],
                ['label' => 'Ordens', 'route' => 'orders.index', 'permission' => 'orders.view', 'feature' => 'orders', 'icon' => 'fa-solid fa-clipboard-list'],
                ['label' => 'Chamados', 'route' => 'tickets.index', 'permission' => 'tickets.view', 'feature' => 'tickets', 'icon' => 'fa-solid fa-headset'],
                ['label' => 'Agenda', 'route' => 'agenda.index', 'permission' => 'agenda.view', 'feature' => 'agenda', 'icon' => 'fa-solid fa-calendar-days'],
                ['label' => 'Perfil', 'route' => 'profile.show', 'permission' => null, 'icon' => 'fa-regular fa-user'],
            ],
            self::isClientOnly($user) => [
                ['label' => 'Início', 'route' => 'dashboard', 'permission' => 'dashboard.view', 'icon' => 'fa-solid fa-house'],
                ['label' => 'Ordens', 'route' => 'orders.index', 'permission' => 'orders.view', 'feature' => 'orders', 'icon' => 'fa-solid fa-clipboard-list'],
                ['label' => 'Chamados', 'route' => 'tickets.index', 'permission' => 'tickets.view', 'feature' => 'tickets', 'icon' => 'fa-solid fa-headset'],
                ['label' => 'Avisos', 'route' => 'notifications.index', 'permission' => 'notifications.view', 'icon' => 'fa-regular fa-bell'],
                ['label' => 'Perfil', 'route' => 'profile.show', 'permission' => null, 'icon' => 'fa-regular fa-user'],
            ],
            default => [
                ['label' => 'Painel', 'route' => 'dashboard', 'permission' => 'dashboard.view', 'icon' => 'fa-solid fa-gauge-high'],
                ['label' => 'Ordens', 'route' => 'orders.index', 'permission' => 'orders.view', 'feature' => 'orders', 'icon' => 'fa-solid fa-clipboard-list'],
                ['label' => 'GPS', 'route' => 'gps.index', 'permission' => 'orders.view', 'feature' => 'gps', 'icon' => 'fa-solid fa-map-location-dot'],
                ['label' => 'Caixa', 'route' => 'financial.index', 'permission' => 'financial.view', 'feature' => 'financial', 'icon' => 'fa-solid fa-sack-dollar'],
                ['label' => 'Perfil', 'route' => 'profile.show', 'permission' => null, 'icon' => 'fa-regular fa-user'],
            ],
        };

        $tabs = [];
        foreach ($candidatos as $item) {
            if (! Route::has($item['route'])) {
                continue;
            }
            if ($item['permission'] !== null && ! $user->hasPermission($item['permission'])) {
                continue;
            }
            if (isset($item['feature']) && ! PlanCatalog::allowsFeature($user, $item['feature'])) {
                continue;
            }

            $tabs[] = [
                'label' => $item['label'],
                'url' => route($item['route']),
                'icon' => $item['icon'],
                'active' => request()->routeIs($item['route']) || request()->routeIs(static::familia($item['route'])),
            ];
        }

        return count($tabs) >= 2 ? array_slice($tabs, 0, 5) : [];
    }

    public static function roleBadge(User $user): string
    {
        return match (true) {
            $user->isRoot() => 'Administrador Raiz',
            $user->isAdministrator() => 'Administrador',
            $user->hasRole('supervisor') => 'Supervisor / Gestor',
            self::isFieldOnly($user) => 'Técnico de Campo',
            self::isClientOnly($user) => 'Cliente',
            $user->technician !== null => 'Operação de Campo',
            default => 'Equipe Interna',
        };
    }

    public static function isFieldOnly(User $user): bool
    {
        return ! $user->isRoot()
            && ! $user->isAdministrator()
            && $user->technician !== null
            && ! $user->hasAnyPermission(['users.view', 'roles.view', 'settings.view', 'financial.view', 'audit.view']);
    }

    public static function isClientOnly(User $user): bool
    {
        return ! $user->isRoot()
            && ! $user->isAdministrator()
            && $user->client_id !== null
            && ! $user->hasAnyPermission(['users.view', 'roles.view', 'settings.view', 'financial.view', 'orders.execute']);
    }

    /**
     * @param  array<int, array{label: string, items: array<int, array{label: string, route: string, permission: string|null, icon: string, feature?: string, root?: bool}>}>  $sections
     * @return array<int, array{label: string, items: array<int, array{label: string, url: string, icon: string, active: bool, locked?: bool}>}>
     */
    private static function buildScopedSections(User $user, array $sections): array
    {
        $visible = [];

        foreach ($sections as $section) {
            $items = [];

            foreach ($section['items'] as $item) {
                if (! Route::has($item['route'])) {
                    continue;
                }

                if (($item['root'] ?? false) && ! $user->isRoot()) {
                    continue;
                }

                if ($item['permission'] !== null && ! $user->hasPermission($item['permission'])) {
                    continue;
                }

                $bloqueadoPeloPlano = isset($item['feature']) && ! PlanCatalog::allowsFeature($user, $item['feature']);

                $items[] = [
                    'label' => $item['label'],
                    'url' => $bloqueadoPeloPlano
                        ? route('billing.index', ['recurso' => $item['feature']])
                        : route($item['route']),
                    'icon' => $item['icon'],
                    'locked' => $bloqueadoPeloPlano,
                    'badge' => $item['route'] === 'notifications.index' ? (NotificationBadge::para($user)['pendentes'] ?? 0) : null,
                    'active' => ! $bloqueadoPeloPlano && (request()->routeIs($item['route'])
                        || request()->routeIs(static::familia($item['route']))),
                ];
            }

            if ($items !== []) {
                $visible[] = ['label' => $section['label'], 'items' => $items];
            }
        }

        return $visible;
    }

    /** `clients.index` => `clients.*`; rota sem ponto (dashboard) fica ela mesma. */
    private static function familia(string $rota): string
    {
        return str_contains($rota, '.') ? Str::beforeLast($rota, '.').'.*' : $rota;
    }
}
