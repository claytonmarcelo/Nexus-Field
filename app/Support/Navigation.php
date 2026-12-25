<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Mapa unificado e hierarquizado do menu lateral por ordem de acesso diário:
 * 1. Visão Geral
 * 2. Operação & Campo
 * 3. Financeiro & Estoque
 * 4. Cadastros & Catálogo
 * 5. Administração & Sistema
 * 6. Plataforma (Raiz) — visível apenas à conta raiz
 * 7. Minha Conta
 */
class Navigation
{
    /**
     * @return array<int, array{key: string, label: string, items: array<int, array{label: string, route: string, permission: string|null, icon: string, feature?: string, root?: bool, keywords?: string}>}>
     */
    public static function sections(): array
    {
        return [
            [
                'key' => 'visao-geral',
                'label' => 'Visão Geral',
                'items' => [
                    [
                        'label' => 'Dashboard',
                        'route' => 'dashboard',
                        'permission' => 'dashboard.view',
                        'icon' => 'fa-solid fa-gauge-high',
                        'keywords' => 'inicio resumo indicadores kpi painel',
                    ],
                    [
                        'label' => 'Notificações',
                        'route' => 'notifications.index',
                        'permission' => 'notifications.view',
                        'icon' => 'fa-regular fa-bell',
                        'keywords' => 'avisos alertas mensagens sino pendencias',
                    ],
                ],
            ],
            [
                'key' => 'operacao',
                'label' => 'Operação & Campo',
                'items' => [
                    [
                        'label' => 'Ordens de serviço',
                        'route' => 'orders.index',
                        'permission' => 'orders.view',
                        'feature' => 'orders',
                        'icon' => 'fa-solid fa-clipboard-list',
                        'keywords' => 'os atendimento execucao fila',
                    ],
                    [
                        'label' => 'Chamados',
                        'route' => 'tickets.index',
                        'permission' => 'tickets.view',
                        'feature' => 'tickets',
                        'icon' => 'fa-solid fa-headset',
                        'keywords' => 'suporte sla tickets solicitacao',
                    ],
                    [
                        'label' => 'Agenda',
                        'route' => 'agenda.index',
                        'permission' => 'agenda.view',
                        'feature' => 'agenda',
                        'icon' => 'fa-solid fa-calendar-days',
                        'keywords' => 'calendario escala janelas compromissos',
                    ],
                    [
                        'label' => 'Visitas de campo',
                        'route' => 'checkins.index',
                        'permission' => 'orders.view',
                        'feature' => 'orders',
                        'icon' => 'fa-solid fa-route',
                        'keywords' => 'checkin checkout passagem deslocamento',
                    ],
                    [
                        'label' => 'Mapa GPS',
                        'route' => 'gps.index',
                        'permission' => 'orders.view',
                        'feature' => 'gps',
                        'icon' => 'fa-solid fa-map-location-dot',
                        'keywords' => 'rastreamento radar localizacao satelite rota ao vivo',
                    ],
                    [
                        'label' => 'Aplicativo de Campo',
                        'route' => 'field.app',
                        'permission' => 'orders.view',
                        'feature' => 'gps',
                        'icon' => 'fa-solid fa-mobile-screen-button',
                        'keywords' => 'app celular pwa tecnico entregas evidencia foto',
                    ],
                ],
            ],
            [
                'key' => 'financeiro',
                'label' => 'Financeiro & Estoque',
                'items' => [
                    [
                        'label' => 'Estoque',
                        'route' => 'movements.index',
                        'permission' => 'stock.view',
                        'feature' => 'stock',
                        'icon' => 'fa-solid fa-right-left',
                        'keywords' => 'movimentacao saldo pecas entrada saida carga',
                    ],
                    [
                        'label' => 'Financeiro',
                        'route' => 'financial.index',
                        'permission' => 'financial.view',
                        'feature' => 'financial',
                        'icon' => 'fa-solid fa-sack-dollar',
                        'keywords' => 'caixa cobranca recebiveis pix pagamento contas',
                    ],
                    [
                        'label' => 'Relatórios',
                        'route' => 'reports.index',
                        'permission' => 'reports.view',
                        'feature' => 'reports',
                        'icon' => 'fa-solid fa-chart-column',
                        'keywords' => 'exportar csv excel pdf fechamento metricas',
                    ],
                ],
            ],
            [
                'key' => 'cadastros',
                'label' => 'Cadastros & Catálogo',
                'items' => [
                    [
                        'label' => 'Clientes',
                        'route' => 'clients.index',
                        'permission' => 'clients.view',
                        'icon' => 'fa-solid fa-building-user',
                        'keywords' => 'carteira contatos enderecos empresas',
                    ],
                    [
                        'label' => 'Técnicos',
                        'route' => 'technicians.index',
                        'permission' => 'technicians.view',
                        'icon' => 'fa-solid fa-user-gear',
                        'keywords' => 'colaboradores funcionarios campo celular',
                    ],
                    [
                        'label' => 'Equipes',
                        'route' => 'teams.index',
                        'permission' => 'teams.view',
                        'icon' => 'fa-solid fa-users-rectangle',
                        'keywords' => 'grupos times membros',
                    ],
                    [
                        'label' => 'Especialidades',
                        'route' => 'specialties.index',
                        'permission' => 'technicians.view',
                        'icon' => 'fa-solid fa-certificate',
                        'keywords' => 'competencias habilidades certificacao',
                    ],
                    [
                        'label' => 'Serviços',
                        'route' => 'services.index',
                        'permission' => 'services.view',
                        'icon' => 'fa-solid fa-screwdriver-wrench',
                        'keywords' => 'catalogo manutencao precos',
                    ],
                    [
                        'label' => 'Categorias de serviço',
                        'route' => 'categories.index',
                        'permission' => 'services.view',
                        'icon' => 'fa-solid fa-layer-group',
                        'keywords' => 'grupos servicos classificacao',
                    ],
                    [
                        'label' => 'Produtos',
                        'route' => 'products.index',
                        'permission' => 'products.view',
                        'icon' => 'fa-solid fa-boxes-stacked',
                        'keywords' => 'catalogo itens pecas codigo barras qrcode',
                    ],
                ],
            ],
            [
                'key' => 'administracao',
                'label' => 'Administração & Sistema',
                'items' => [
                    [
                        'label' => 'Usuários',
                        'route' => 'users.index',
                        'permission' => 'users.view',
                        'icon' => 'fa-solid fa-user-shield',
                        'keywords' => 'contas acessos login equipe permissoes',
                    ],
                    [
                        'label' => 'Papéis e permissões',
                        'route' => 'roles.index',
                        'permission' => 'roles.view',
                        'icon' => 'fa-solid fa-key',
                        'keywords' => 'rbac cargos perfil acesso matriz',
                    ],
                    [
                        'label' => 'Organização',
                        'route' => 'organization.index',
                        'permission' => 'organization.view',
                        'feature' => 'organization',
                        'icon' => 'fa-solid fa-sitemap',
                        'keywords' => 'filiais setores cargos estrutura',
                    ],
                    [
                        'label' => 'Empresas',
                        'route' => 'cadastro.create',
                        'permission' => 'organization.create',
                        'icon' => 'fa-solid fa-building-columns',
                        'keywords' => 'cnpj filial novo cadastro',
                    ],
                    [
                        'label' => 'Assinatura & Planos',
                        'route' => 'billing.index',
                        'permission' => 'settings.view',
                        'icon' => 'fa-solid fa-crown',
                        'keywords' => 'fatura pagamento mensalidade upgrade checkout',
                    ],
                    [
                        'label' => 'Configurações',
                        'route' => 'settings.index',
                        'permission' => 'settings.view',
                        'icon' => 'fa-solid fa-sliders',
                        'keywords' => 'smtp email notificacoes empresa raio geofence bateria alerta',
                    ],
                    [
                        'label' => 'Auditoria',
                        'route' => 'audit.index',
                        'permission' => 'audit.view',
                        'feature' => 'audit',
                        'icon' => 'fa-solid fa-shield-halved',
                        'keywords' => 'logs historico trilha acoes alteracoes',
                    ],
                ],
            ],
            [
                'key' => 'plataforma',
                'label' => 'Plataforma (Raiz)',
                'items' => [
                    [
                        'label' => 'CMS & Site Público',
                        'route' => 'platform.cms.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-wand-magic-sparkles',
                        'keywords' => 'preloader logo aparencia boas-vindas precos rodape acesso preview',
                    ],
                    [
                        'label' => 'Gerenciar planos',
                        'route' => 'platform.plans.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-tags',
                        'keywords' => 'precos limites modulos pacotes',
                    ],
                    [
                        'label' => 'Assinaturas',
                        'route' => 'platform.subscriptions.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-building-circle-check',
                        'keywords' => 'clientes pagamentos webhooks status',
                    ],
                    [
                        'label' => 'Mapa de rotas',
                        'route' => 'platform.routes.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-diagram-project',
                        'keywords' => 'endpoints urls rbac permissoes',
                    ],
                    [
                        'label' => 'Status, Cron & Backups',
                        'route' => 'platform.status.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-heart-pulse',
                        'keywords' => 'saude banco latencia tls tarefas cache',
                    ],
                    [
                        'label' => 'Segurança & Proteção',
                        'route' => 'platform.security.index',
                        'permission' => 'settings.manage',
                        'root' => true,
                        'icon' => 'fa-solid fa-user-lock',
                        'keywords' => 'zero trust cloudflare waf aes 2fa blindagem',
                    ],
                ],
            ],
            [
                'key' => 'conta',
                'label' => 'Minha Conta',
                'items' => [
                    [
                        'label' => 'Meu Perfil & 2FA',
                        'route' => 'profile.show',
                        'permission' => null,
                        'icon' => 'fa-regular fa-id-badge',
                        'keywords' => 'senha email seguranca 2fa editar dados tema sino',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, has_active: bool, items: array<int, array{label: string, url: string, icon: string, active: bool, locked?: bool, badge?: int|null, keywords: string}>}>
     */
    public static function for(User $user): array
    {
        // Conta nova ou sem pagamento confirmado: navegação estritamente limitada
        // à tela de escolha/pagamento de plano e ao próprio perfil.
        if (! PlanCatalog::hasOperationalAccess($user)) {
            $restrito = [];

            if (Route::has('billing.index')) {
                $active = request()->routeIs('billing.*');
                $restrito[] = [
                    'label' => 'Assinatura & Planos',
                    'url' => route('billing.index'),
                    'icon' => 'fa-solid fa-crown',
                    'active' => $active,
                    'keywords' => 'acesso inicial assinatura planos pagamento checkout',
                ];
            }

            if (Route::has('profile.show')) {
                $active = request()->routeIs('profile.*');
                $restrito[] = [
                    'label' => 'Meu Perfil & 2FA',
                    'url' => route('profile.show'),
                    'icon' => 'fa-regular fa-id-badge',
                    'active' => $active,
                    'keywords' => 'acesso inicial meu perfil 2fa senha email seguranca',
                ];
            }

            return $restrito === [] ? [] : [[
                'key' => 'acesso-inicial',
                'label' => 'Acesso inicial',
                'has_active' => collect($restrito)->contains('active', true),
                'items' => $restrito,
            ]];
        }

        // Navegação exclusiva para Técnico / Funcionário de Campo (sem menus administrativos).
        if (self::isFieldOnly($user)) {
            return self::buildScopedSections($user, [
                [
                    'key' => 'minha-rota',
                    'label' => 'Minha Rota',
                    'items' => [
                        ['label' => 'Aplicativo de Campo', 'route' => 'field.app', 'permission' => 'orders.view', 'feature' => 'gps', 'icon' => 'fa-solid fa-mobile-screen-button', 'keywords' => 'app gps entregas foto'],
                        ['label' => 'Visitas de campo', 'route' => 'checkins.index', 'permission' => 'orders.view', 'feature' => 'orders', 'icon' => 'fa-solid fa-route', 'keywords' => 'checkin checkout passagem'],
                        ['label' => 'Mapa GPS', 'route' => 'gps.index', 'permission' => 'orders.view', 'feature' => 'gps', 'icon' => 'fa-solid fa-map-location-dot', 'keywords' => 'mapa radar rota'],
                        ['label' => 'Notificações', 'route' => 'notifications.index', 'permission' => 'notifications.view', 'icon' => 'fa-regular fa-bell', 'keywords' => 'avisos alertas mensagens'],
                    ],
                ],
                [
                    'key' => 'meus-atendimentos',
                    'label' => 'Meus Atendimentos',
                    'items' => [
                        ['label' => 'Ordens de serviço', 'route' => 'orders.index', 'permission' => 'orders.view', 'feature' => 'orders', 'icon' => 'fa-solid fa-clipboard-list', 'keywords' => 'os fila'],
                        ['label' => 'Chamados', 'route' => 'tickets.index', 'permission' => 'tickets.view', 'feature' => 'tickets', 'icon' => 'fa-solid fa-headset', 'keywords' => 'suporte sla'],
                        ['label' => 'Agenda', 'route' => 'agenda.index', 'permission' => 'agenda.view', 'feature' => 'agenda', 'icon' => 'fa-solid fa-calendar-days', 'keywords' => 'calendario escala'],
                        ['label' => 'Estoque', 'route' => 'movements.index', 'permission' => 'stock.view', 'feature' => 'stock', 'icon' => 'fa-solid fa-right-left', 'keywords' => 'pecas carga'],
                    ],
                ],
                [
                    'key' => 'conta',
                    'label' => 'Minha Conta',
                    'items' => [
                        ['label' => 'Meu Perfil & 2FA', 'route' => 'profile.show', 'permission' => null, 'icon' => 'fa-regular fa-id-badge', 'keywords' => 'senha email seguranca 2fa'],
                    ],
                ],
            ]);
        }

        // Navegação exclusiva para Cliente final (sem menus operacionais internos ou admin).
        if (self::isClientOnly($user)) {
            return self::buildScopedSections($user, [
                [
                    'key' => 'portal-cliente',
                    'label' => 'Portal do Cliente',
                    'items' => [
                        ['label' => 'Dashboard', 'route' => 'dashboard', 'permission' => 'dashboard.view', 'icon' => 'fa-solid fa-gauge-high', 'keywords' => 'inicio resumo'],
                        ['label' => 'Ordens de serviço', 'route' => 'orders.index', 'permission' => 'orders.view', 'feature' => 'orders', 'icon' => 'fa-solid fa-clipboard-list', 'keywords' => 'os atendimento'],
                        ['label' => 'Chamados', 'route' => 'tickets.index', 'permission' => 'tickets.view', 'feature' => 'tickets', 'icon' => 'fa-solid fa-headset', 'keywords' => 'suporte sla'],
                        ['label' => 'Notificações', 'route' => 'notifications.index', 'permission' => 'notifications.view', 'icon' => 'fa-regular fa-bell', 'keywords' => 'avisos alertas'],
                    ],
                ],
                [
                    'key' => 'conta',
                    'label' => 'Minha Conta',
                    'items' => [
                        ['label' => 'Meu Perfil & 2FA', 'route' => 'profile.show', 'permission' => null, 'icon' => 'fa-regular fa-id-badge', 'keywords' => 'senha email seguranca 2fa'],
                    ],
                ],
            ]);
        }

        return self::buildScopedSections($user, static::sections());
    }

    /**
     * Abas inferiores exclusivas do celular/tablet (`< 992px`), estritamente filtradas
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
     * @param  array<int, array{key: string, label: string, items: array<int, array{label: string, route: string, permission: string|null, icon: string, feature?: string, root?: bool, keywords?: string}>}>  $sections
     * @return array<int, array{key: string, label: string, has_active: bool, items: array<int, array{label: string, url: string, icon: string, active: bool, locked?: bool, badge?: int|null, keywords: string}>}>
     */
    private static function buildScopedSections(User $user, array $sections): array
    {
        $visible = [];

        foreach ($sections as $section) {
            $items = [];
            $hasActive = false;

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
                $ativo = ! $bloqueadoPeloPlano && (request()->routeIs($item['route'])
                    || request()->routeIs(static::familia($item['route'])));

                if ($ativo) {
                    $hasActive = true;
                }

                $keywords = mb_strtolower(trim($item['label'].' '.$section['label'].' '.($item['keywords'] ?? '')));

                $items[] = [
                    'label' => $item['label'],
                    'url' => $bloqueadoPeloPlano
                        ? route('billing.index', ['recurso' => $item['feature']])
                        : route($item['route']),
                    'icon' => $item['icon'],
                    'locked' => $bloqueadoPeloPlano,
                    'badge' => $item['route'] === 'notifications.index' ? (NotificationBadge::para($user)['pendentes'] ?? 0) : null,
                    'active' => $ativo,
                    'keywords' => $keywords,
                ];
            }

            if ($items !== []) {
                $visible[] = [
                    'key' => $section['key'],
                    'label' => $section['label'],
                    'has_active' => $hasActive,
                    'items' => $items,
                ];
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
