@use('App\Models\Payment')
@use('App\Support\Formatters')
@use('App\Support\PlanCatalog')
@use('App\Support\StatusCatalog')

@php
    $kpisTopo = array_slice($painel['kpis'], 0, 5);
    $kpisBase = array_slice($painel['kpis'], 5);
    $atalhos = array_values(array_filter([
        $usuario->hasPermission('orders.create') && PlanCatalog::allowsFeature($usuario, 'orders') && Route::has('orders.create')
            ? ['label' => 'Nova ordem', 'href' => route('orders.create'), 'icon' => 'fa-solid fa-plus'] : null,
        $usuario->hasPermission('tickets.create') && PlanCatalog::allowsFeature($usuario, 'tickets') && Route::has('tickets.create')
            ? ['label' => 'Novo chamado', 'href' => route('tickets.create'), 'icon' => 'fa-solid fa-headset'] : null,
        $usuario->hasPermission('agenda.view') && PlanCatalog::allowsFeature($usuario, 'agenda') && Route::has('agenda.index')
            ? ['label' => 'Agenda', 'href' => route('agenda.index'), 'icon' => 'fa-solid fa-calendar-days'] : null,
        $usuario->hasPermission('clients.create') && Route::has('clients.create')
            ? ['label' => 'Novo cliente', 'href' => route('clients.create'), 'icon' => 'fa-solid fa-building-user'] : null,
        $usuario->hasPermission('settings.view') && Route::has('settings.index')
            ? ['label' => 'Configurações', 'href' => route('settings.index'), 'icon' => 'fa-solid fa-sliders'] : null,
    ]));
    $temRelatorios = $usuario->hasPermission('reports.view') && PlanCatalog::allowsFeature($usuario, 'reports');
    $temGps = $usuario->hasPermission('orders.view') && PlanCatalog::allowsFeature($usuario, 'gps');
@endphp

<x-layouts.app
    title="Dashboard"
    subtitle="Painel executivo consultado em tempo real no banco desta empresa, conforme as permissões do seu papel e do plano contratado."
    modulo="dashboard"
>
    {{-- Cabeçalho executivo de boas-vindas integrado com ações rápidas --}}
    <div class="nf-dash-hero">
        <div class="nf-dash-hero-top">
            <div>
                <p class="nf-dash-greeting mb-1">Bem‑vindo de volta, {{ $usuario->name }}</p>
                <p class="nf-text-muted-2 small mb-0">
                    Acompanhe o desempenho operacional e financeiro de <strong>{{ $usuario->company?->name ?? 'sua empresa' }}</strong> hoje.
                </p>
            </div>

            <div class="nf-dash-meta">
                <span class="nf-dash-pill">
                    <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                    {{ now()->format('d/m/Y') }}
                </span>
                @if ($usuario->company?->plan)
                    <span class="nf-dash-pill">
                        <i class="fa-solid fa-crown" aria-hidden="true"></i>
                        Plano {{ $usuario->company->plan->name }}
                    </span>
                @endif
            </div>
        </div>

        @if ($atalhos !== [])
            <nav class="nf-quick-actions" aria-label="Ações rápidas">
                @foreach ($atalhos as $atalho)
                    <x-ui.button :href="$atalho['href']" variant="{{ $loop->first ? 'primary' : 'ghost' }}" size="sm" :icon="$atalho['icon']">
                        {{ $atalho['label'] }}
                    </x-ui.button>
                @endforeach
            </nav>
        @endif
    </div>

    {{-- Faixa Executiva Superior (5 KPIs principais com medalhão circular) --}}
    @if ($kpisTopo !== [])
        <section class="nf-dashboard-section" aria-labelledby="nf-dashboard-visao">
            <div class="nf-dashboard-section-head">
                <h2 class="nf-dashboard-section-title" id="nf-dashboard-visao">Visão geral</h2>
                <p class="nf-dashboard-section-note">Números em tempo real do banco desta empresa</p>
            </div>

            <div class="nf-kpi-grid is-top-strip">
                @foreach ($kpisTopo as $kpi)
                    <div class="card nf-kpi tone-{{ $kpi['tone'] }}">
                        <div class="card-body">
                            <div class="d-flex gap-3 align-items-start">
                                <span class="nf-icon-tile tone-{{ $kpi['tone'] }}" aria-hidden="true">
                                    <i class="{{ $kpi['icon'] }}"></i>
                                </span>

                                <div class="flex-grow-1 nf-kpi-body">
                                    <p class="nf-kpi-label mb-1">{{ $kpi['label'] }}</p>
                                    <p class="nf-kpi-value mb-0 {{ str_starts_with((string) $kpi['value'], 'R$ ') ? 'nf-kpi-value-money' : '' }}">{{ $kpi['value'] }}</p>

                                    @if (isset($kpi['delta']))
                                        <p class="nf-kpi-delta is-{{ $kpi['delta']['direction'] }} mb-0 mt-2">
                                            <i class="fa-solid {{ $kpi['delta']['direction'] === 'down' ? 'fa-arrow-down' : ($kpi['delta']['direction'] === 'up' ? 'fa-arrow-up' : 'fa-minus') }}" aria-hidden="true"></i>
                                            <span>{{ $kpi['delta']['text'] }}</span>
                                        </p>
                                    @elseif (! empty($kpi['hint']))
                                        <p class="nf-kpi-hint mb-0 mt-2">{{ $kpi['hint'] }}</p>
                                    @endif

                                    @if (isset($kpi['spark']))
                                        <x-ui.sparkline :serie="$kpi['spark']" />
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Linha Analítica (4 módulos no desktop: Receita, Principais Serviços, Donut, Conclusões) --}}
    @if ($painel['financeiro'] !== [] || $painel['ordens'] !== [] || $usuario->hasPermission('services.view'))
        <section class="nf-dashboard-section" aria-labelledby="nf-dashboard-analise">
            <div class="nf-dashboard-section-head">
                <h2 class="nf-dashboard-section-title" id="nf-dashboard-analise">Desempenho analítico</h2>
                <p class="nf-dashboard-section-note">Evolução financeira, serviços em destaque, distribuição e ritmo de entregas</p>
            </div>

            <div class="nf-dash-analytics">
                @if ($painel['financeiro'] !== [])
                    @php
                        $serieRec = $painel['financeiro']['serie_receita']['valores'] ?? [];
                        $serieDesp = $painel['financeiro']['serie_despesa']['valores'] ?? [];
                        $rotulosMes = $painel['financeiro']['serie_receita']['rotulos'] ?? [];
                        $maxFin = max(1, (float) max(array_merge([0], $serieRec, $serieDesp)));
                        $temMovimentoFin = array_sum($serieRec) > 0 || array_sum($serieDesp) > 0;
                        $pontosArea = [];
                        $nMes = count($serieRec);
                        if ($temMovimentoFin && $nMes > 1) {
                            foreach ($serieRec as $idx => $val) {
                                $x = round(16 + ($idx * (328 / ($nMes - 1))), 1);
                                $y = round(112 - (((float) $val / $maxFin) * 90), 1);
                                $pontosArea[] = ['x' => $x, 'y' => $y, 'val' => (float) $val, 'mes' => $rotulosMes[$idx] ?? ''];
                            }
                            $linhaPath = implode(' ', array_map(fn ($p, $i) => ($i === 0 ? 'M' : 'L')." {$p['x']} {$p['y']}", $pontosArea, array_keys($pontosArea)));
                            $areaPath = $linhaPath.' L '.end($pontosArea)['x'].' 118 L '.$pontosArea[0]['x'].' 118 Z';
                        }
                    @endphp
                    <x-ui.card title="Evolução de receita" subtitle="Últimos 6 meses realizados.">
                        <div class="nf-exec-headline">
                            <strong>{{ Formatters::money($painel['financeiro']['receita_mes']) }}</strong>
                            <span>no mês atual</span>
                        </div>

                        @if (! $temMovimentoFin)
                            <x-ui.state tone="empty" title="Sem movimentação financeira registrada"
                                text="O gráfico de evolução aparece assim que houver pagamentos recebidos ou pagos." />
                        @else
                            <div class="nf-exec-chart mt-auto">
                                <svg viewBox="0 0 360 138" class="nf-exec-svg" role="img" aria-label="Evolução mensal de receita recebida nos últimos 6 meses">
                                    <defs>
                                        <linearGradient id="nfAreaGrad" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stop-color="var(--nf-primary)" stop-opacity="0.38" />
                                            <stop offset="100%" stop-color="var(--nf-primary)" stop-opacity="0.02" />
                                        </linearGradient>
                                    </defs>
                                    <g class="nf-exec-grid">
                                        <line x1="16" y1="24" x2="344" y2="24" />
                                        <line x1="16" y1="71" x2="344" y2="71" />
                                        <line x1="16" y1="118" x2="344" y2="118" />
                                    </g>
                                    <path d="{{ $areaPath }}" fill="url(#nfAreaGrad)" />
                                    <path d="{{ $linhaPath }}" class="nf-exec-line" />
                                    @foreach ($pontosArea as $ponto)
                                        <circle cx="{{ $ponto['x'] }}" cy="{{ $ponto['y'] }}" r="3.5" class="nf-exec-dot">
                                            <title>{{ $ponto['mes'] }}: {{ Formatters::money($ponto['val']) }}</title>
                                        </circle>
                                        <text x="{{ $ponto['x'] }}" y="133" text-anchor="middle" class="nf-exec-axis">{{ $ponto['mes'] }}</text>
                                    @endforeach
                                </svg>
                            </div>
                        @endif

                        <x-slot:tools>
                            <a class="nf-text-muted-2 small" href="{{ route('financial.index') }}">Ver carteira</a>
                        </x-slot:tools>
                    </x-ui.card>
                @endif

                @if ($usuario->hasPermission('services.view'))
                    @php
                        $servicosTop = $painel['servicos_destaque'] ?? [];
                        $maxSrvPrice = max(1, (float) collect($servicosTop)->max('price'));
                    @endphp
                    <x-ui.card title="Principais serviços" subtitle="Maior valor padrão no catálogo ativo.">
                        @if ($servicosTop === [])
                            <x-ui.state tone="empty" title="Catálogo de serviços vazio"
                                text="Cadastre serviços ativos para acompanhar os principais itens." />
                        @else
                            <ul class="nf-top-services my-auto">
                                @foreach ($servicosTop as $srv)
                                    @php
                                        $pctSrv = max(8, (int) round(((float) $srv['price'] / $maxSrvPrice) * 100));
                                    @endphp
                                    <li>
                                        <span class="nf-top-services-icon" aria-hidden="true">
                                            <i class="fa-solid fa-screwdriver-wrench"></i>
                                        </span>
                                        <a href="{{ route('services.show', $srv['id']) }}" class="nf-top-services-name">{{ $srv['name'] }}</a>
                                        <span class="nf-top-services-val nf-mono">{{ Formatters::money($srv['price']) }}</span>
                                        <div class="nf-top-services-bar" aria-hidden="true">
                                            <span style="--nf-svc-w: {{ $pctSrv }}%"></span>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <x-slot:tools>
                            <a class="nf-text-muted-2 small" href="{{ route('services.index') }}">Ver todos</a>
                        </x-slot:tools>
                    </x-ui.card>
                @endif

                @if ($painel['ordens'] !== [])
                    @php
                        $dist = $painel['ordens']['distribuicao'] ?? [];
                        $totalOrd = (int) ($painel['ordens']['total_distribuido'] ?? 0);
                        $concValores = $painel['ordens']['concluidas_por_dia']['valores'] ?? [];
                        $concRotulos = $painel['ordens']['concluidas_por_dia']['rotulos'] ?? [];
                        $maxConc = max(1, (int) max(array_merge([0], $concValores)));
                        $temConc = array_sum($concValores) > 0;
                        $circ = 2 * pi() * 40;
                        $offsetAtual = 0.0;
                    @endphp

                    <x-ui.card title="Distribuição das ordens" subtitle="Proporção real por situação atual.">
                        @if ($dist === [])
                            <x-ui.state tone="empty" title="Sem ordens registradas"
                                text="O gráfico de distribuição aparece a partir da primeira ordem." />
                        @else
                            <div class="nf-donut-split">
                                <div class="nf-donut-wrap">
                                    <svg viewBox="0 0 110 110" class="nf-donut-svg" role="img" aria-label="Distribuição de {{ $totalOrd }} ordens por situação">
                                        <circle cx="55" cy="55" r="40" class="nf-donut-track" />
                                        @foreach ($dist as $fatia)
                                            @php
                                                $comprimento = $totalOrd > 0 ? ($fatia['total'] / $totalOrd) * $circ : 0;
                                                $dashOffset = -$offsetAtual;
                                                $offsetAtual += $comprimento;
                                            @endphp
                                            <circle
                                                cx="55"
                                                cy="55"
                                                r="40"
                                                class="nf-donut-seg tone-{{ $fatia['tone'] }}"
                                                stroke-dasharray="{{ round($comprimento, 2) }} {{ round($circ, 2) }}"
                                                stroke-dashoffset="{{ round($dashOffset, 2) }}"
                                            >
                                                <title>{{ $fatia['label'] }}: {{ $fatia['total'] }} ({{ $fatia['porcentagem'] }}%)</title>
                                            </circle>
                                        @endforeach
                                    </svg>
                                    <div class="nf-donut-center">
                                        <strong>{{ $totalOrd }}</strong>
                                        <span>ordens</span>
                                    </div>
                                </div>

                                <ul class="nf-donut-legend">
                                    @foreach ($dist as $fatia)
                                        <li class="tone-{{ $fatia['tone'] }}">
                                            <span class="nf-donut-dot" aria-hidden="true"></span>
                                            <span class="nf-donut-legend-name">{{ $fatia['label'] }}</span>
                                            <span class="nf-donut-legend-val nf-mono">{{ $fatia['total'] }} ({{ $fatia['porcentagem'] }}%)</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <x-slot:tools>
                            <a class="nf-text-muted-2 small" href="{{ route('orders.index') }}">Ver todas</a>
                        </x-slot:tools>
                    </x-ui.card>

                    <x-ui.card title="Conclusões diárias" subtitle="Ordens finalizadas nos últimos 14 dias.">
                        <div class="nf-exec-headline">
                            <strong>{{ array_sum($concValores) }}</strong>
                            <span>no período</span>
                        </div>

                        @if (! $temConc)
                            <x-ui.state tone="empty" title="Sem conclusões no período"
                                text="As barras diárias aparecem assim que ordens forem concluídas nos últimos 14 dias." />
                        @else
                            <div class="nf-exec-chart mt-auto">
                                <svg viewBox="0 0 320 138" class="nf-exec-svg" role="img" aria-label="Ordens concluídas por dia nos últimos 14 dias">
                                    <defs>
                                        <linearGradient id="nfBarGrad" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stop-color="var(--nf-brand-vivid)" />
                                            <stop offset="100%" stop-color="var(--nf-primary)" stop-opacity="0.72" />
                                        </linearGradient>
                                    </defs>
                                    <g class="nf-exec-grid">
                                        <line x1="8" y1="24" x2="312" y2="24" />
                                        <line x1="8" y1="71" x2="312" y2="71" />
                                        <line x1="8" y1="118" x2="312" y2="118" />
                                    </g>
                                    @foreach ($concValores as $idx => $qtd)
                                        @php
                                            $barH = $qtd > 0 ? max(5, round(($qtd / $maxConc) * 90, 1)) : 2;
                                            $barX = 12 + ($idx * 21.5);
                                            $barY = 118 - $barH;
                                        @endphp
                                        <rect
                                            x="{{ $barX }}"
                                            y="{{ $barY }}"
                                            width="13"
                                            height="{{ $barH }}"
                                            rx="3"
                                            class="nf-exec-bar{{ $qtd === 0 ? ' is-zero' : '' }}"
                                            @if ($qtd > 0) style="fill: url(#nfBarGrad)" @endif
                                        >
                                            <title>{{ $concRotulos[$idx] ?? '' }}: {{ $qtd }} concluída(s)</title>
                                        </rect>
                                        @if ($idx === 0 || $idx === 6 || $idx === 13)
                                            <text x="{{ $barX + 6.5 }}" y="133" text-anchor="middle" class="nf-exec-axis">{{ $concRotulos[$idx] ?? '' }}</text>
                                        @endif
                                    @endforeach
                                </svg>
                            </div>
                        @endif
                    </x-ui.card>
                @endif
            </div>
        </section>
    @endif

    {{-- Linha Operacional (3 colunas equilibradas com tabelas e CTAs na base) --}}
    @if ($painel['ordens'] !== [] || $usuario->hasPermission('clients.view') || $usuario->hasPermission('services.view'))
        <section class="nf-dashboard-section" aria-labelledby="nf-dashboard-fila">
            <div class="nf-dashboard-section-head">
                <h2 class="nf-dashboard-section-title" id="nf-dashboard-fila">Operação e catálogo</h2>
                <p class="nf-dashboard-section-note">Ordens em fila, clientes recentes e serviços ativos</p>
            </div>

            <div class="nf-dash-ops">
                @if ($painel['ordens'] !== [])
                    <x-ui.card title="Ordens na fila" subtitle="Próximos 7 dias, pela data agendada no banco.">
                        @if ($painel['ordens']['proximas']->isEmpty())
                            <x-ui.state tone="empty" title="Nenhuma ordem agendada">
                                Nada com data marcada para os próximos sete dias nesta empresa.
                            </x-ui.state>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm nf-table align-middle mb-0">
                                    <caption class="visually-hidden">Ordens de serviço agendadas para os próximos sete dias</caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">Número</th>
                                            <th scope="col">Cliente</th>
                                            <th scope="col">Agendada</th>
                                            <th scope="col">Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($painel['ordens']['proximas'] as $ordem)
                                            <tr>
                                                <td class="nf-mono">
                                                    <a class="fw-semibold" href="{{ route('orders.show', $ordem) }}">{{ $ordem->number }}</a>
                                                </td>
                                                <td>
                                                    <div>{{ $ordem->client->name }}</div>
                                                    <div class="small nf-text-muted-2">{{ $ordem->technician?->name ?? 'Sem técnico atribuído' }}</div>
                                                </td>
                                                <td class="nf-mono small">{{ Formatters::dateTime($ordem->scheduled_starts_at) }}</td>
                                                <td>
                                                    <span class="{{ StatusCatalog::badge('order', $ordem->status) }}">
                                                        {{ StatusCatalog::label('order', $ordem->status) }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        @can('orders.create')
                            @if (PlanCatalog::allowsFeature($usuario, 'orders') && Route::has('orders.create'))
                                <div class="nf-card-cta">
                                    <x-ui.button :href="route('orders.create')" variant="primary" size="sm" icon="fa-solid fa-plus">
                                        Nova ordem de serviço
                                    </x-ui.button>
                                </div>
                            @endif
                        @endcan

                        @if ($painel['ordens']['fila_atrasada']->isNotEmpty())
                            <x-slot:footer>
                                <p class="mb-1 nf-sub-label">Prazo vencido</p>
                                <ul class="nf-fact-list mb-0">
                                    @foreach ($painel['ordens']['fila_atrasada'] as $ordem)
                                        <li>
                                            <span>
                                                <span class="nf-mono">{{ $ordem->number }}</span>
                                                · {{ $ordem->client->name }}
                                            </span>
                                            <strong class="nf-mono nf-status-canceled">
                                                {{ Formatters::date($ordem->scheduled_ends_at) }}
                                            </strong>
                                        </li>
                                    @endforeach
                                </ul>
                            </x-slot:footer>
                        @endif

                        <x-slot:tools>
                            <a class="nf-text-muted-2 small" href="{{ route('orders.index') }}">Ver todas</a>
                        </x-slot:tools>
                    </x-ui.card>
                @endif

                @if ($usuario->hasPermission('clients.view'))
                    <x-ui.card title="Clientes recentes" subtitle="Últimas empresas e contatos cadastrados.">
                        @if (($painel['clientes_recentes'] ?? []) === [])
                            <x-ui.state tone="empty" title="Nenhum cliente cadastrado"
                                text="Cadastre o primeiro cliente para abrir ordens de serviço e agendamentos." />
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm nf-table align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col">Cliente</th>
                                            <th scope="col">Contato</th>
                                            <th scope="col" class="text-end">OS</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($painel['clientes_recentes'] as $cli)
                                            <tr>
                                                <td class="fw-semibold">
                                                    <a href="{{ route('clients.show', $cli['id']) }}">{{ $cli['name'] }}</a>
                                                </td>
                                                <td class="small nf-text-muted-2">{{ $cli['phone'] ?: ($cli['email'] ?: '—') }}</td>
                                                <td class="text-end nf-mono small">{{ $cli['service_orders_count'] ?? 0 }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        @if ($usuario->hasPermission('clients.create'))
                            <div class="nf-card-cta">
                                <x-ui.button :href="route('clients.create')" variant="primary" size="sm" icon="fa-solid fa-plus">
                                    Adicionar novo cliente
                                </x-ui.button>
                            </div>
                        @endif

                        <x-slot:tools>
                            <a class="nf-text-muted-2 small" href="{{ route('clients.index') }}">Ver todos</a>
                        </x-slot:tools>
                    </x-ui.card>
                @endif

                @if ($usuario->hasPermission('services.view'))
                    <x-ui.card title="Serviços em destaque" subtitle="Catálogo ativo com valor padrão e duração.">
                        @if (($painel['servicos_destaque'] ?? []) === [])
                            <x-ui.state tone="empty" title="Catálogo de serviços vazio"
                                text="Cadastre os serviços prestados para padronizar orçamentos e ordens." />
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm nf-table align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col">Serviço</th>
                                            <th scope="col" class="text-end">Valor</th>
                                            <th scope="col" class="text-end">Duração</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($painel['servicos_destaque'] as $srv)
                                            <tr>
                                                <td class="fw-semibold">
                                                    <a href="{{ route('services.show', $srv['id']) }}">{{ $srv['name'] }}</a>
                                                </td>
                                                <td class="text-end nf-mono small">{{ Formatters::money($srv['price']) }}</td>
                                                <td class="text-end nf-mono small nf-text-muted-2">{{ $srv['estimated_minutes'] ? $srv['estimated_minutes'].' min' : '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        @if ($usuario->hasPermission('services.create'))
                            <div class="nf-card-cta">
                                <x-ui.button :href="route('services.create')" variant="primary" size="sm" icon="fa-solid fa-screwdriver-wrench">
                                    Adicionar novo serviço
                                </x-ui.button>
                            </div>
                        @endif

                        <x-slot:tools>
                            <a class="nf-text-muted-2 small" href="{{ route('services.index') }}">Ver todos</a>
                        </x-slot:tools>
                    </x-ui.card>
                @endif
            </div>
        </section>
    @endif

    {{-- Linha de Chamados, Caixa, Relatórios e Radar de Campo --}}
    @if ($painel['chamados'] !== [] || $painel['financeiro'] !== [] || $temRelatorios || $painel['equipe'] !== [])
        <section class="nf-dashboard-section" aria-labelledby="nf-dashboard-caixa">
            <div class="nf-dashboard-section-head">
                <h2 class="nf-dashboard-section-title" id="nf-dashboard-caixa">Atendimento, caixa e inteligência</h2>
                <p class="nf-dashboard-section-note">Filas prioritárias, fluxo financeiro, relatórios e presença em campo</p>
            </div>

            <div class="nf-dash-intel">
                @if ($painel['chamados'] !== [])
                    <x-ui.card title="Chamados na fila" subtitle="Abertos, pela prioridade e pelo tempo em espera.">
                        @if ($painel['chamados']['fila']->isEmpty())
                            <x-ui.state tone="empty" title="Nenhum chamado aberto">
                                Fila zerada nesta empresa agora.
                            </x-ui.state>
                        @else
                            <div class="table-responsive">
                                <table class="table nf-table nf-table-wrap align-middle mb-0">
                                    <caption class="visually-hidden">Chamados abertos ordenados por prioridade</caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">Protocolo</th>
                                            <th scope="col">Assunto</th>
                                            <th scope="col">Cliente</th>
                                            <th scope="col">Prioridade</th>
                                            <th scope="col">Aberto em</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($painel['chamados']['fila'] as $chamado)
                                            <tr>
                                                <td class="nf-mono">
                                                    <a class="fw-semibold" href="{{ route('tickets.show', $chamado) }}">{{ $chamado->protocol }}</a>
                                                </td>
                                                <td>{{ $chamado->subject }}</td>
                                                <td>{{ $chamado->client->name }}</td>
                                                <td>
                                                    <span class="{{ StatusCatalog::badge('priority', $chamado->priority) }}">
                                                        {{ StatusCatalog::label('priority', $chamado->priority) }}
                                                    </span>
                                                </td>
                                                <td class="nf-mono text-nowrap">{{ Formatters::date($chamado->opened_at) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        <x-slot:footer>
                            <ul class="nf-fact-list mb-0">
                                <li>
                                    <span>Resolvidos nos últimos 7 dias</span>
                                    <strong class="nf-mono">{{ $painel['chamados']['resolvidos'] }}</strong>
                                </li>
                                <li>
                                    <span>Tempo médio de resolução (30 dias)</span>
                                    <strong class="nf-mono">
                                        @if ($painel['chamados']['tempo_medio'] === null)
                                            <span class="nf-text-muted-2">Sem resolução registrada</span>
                                        @else
                                            {{ Formatters::decimal($painel['chamados']['tempo_medio'], 1) }} h
                                        @endif
                                    </strong>
                                </li>
                            </ul>
                        </x-slot:footer>
                    </x-ui.card>
                @endif

                @if ($painel['financeiro'] !== [])
                    <x-ui.card title="Carteira financeira" subtitle="O que falta e o que mudou de mão: soma do banco, com o pagamento descontado.">
                        <ul class="nf-fact-list">
                            <li>
                                <span>A receber</span>
                                <strong class="nf-valor nf-mono">{{ Formatters::money($painel['financeiro']['a_receber']) }}</strong>
                            </li>
                            <li>
                                <span>Desses, vencidos</span>
                                <strong class="nf-valor nf-mono {{ $painel['financeiro']['vencido'] > 0 ? 'nf-status-canceled' : '' }}">
                                    {{ Formatters::money($painel['financeiro']['vencido']) }}
                                </strong>
                            </li>
                            <li>
                                <span>A pagar</span>
                                <strong class="nf-valor nf-mono">{{ Formatters::money($painel['financeiro']['a_pagar']) }}</strong>
                            </li>
                            <li>
                                <span>Desses, vencidos</span>
                                <strong class="nf-valor nf-mono {{ $painel['financeiro']['vencido_pagar'] > 0 ? 'nf-status-canceled' : '' }}">
                                    {{ Formatters::money($painel['financeiro']['vencido_pagar']) }}
                                </strong>
                            </li>
                            <li>
                                <span>Recebido no mês (pagamentos)</span>
                                <strong class="nf-valor nf-mono">{{ Formatters::money($painel['financeiro']['receita_mes']) }}</strong>
                            </li>
                            <li>
                                <span>Despesa paga no mês</span>
                                <strong class="nf-valor nf-mono">{{ Formatters::money($painel['financeiro']['despesa_mes']) }}</strong>
                            </li>
                            <li>
                                <span>Saldo do mês</span>
                                <strong class="nf-valor nf-mono">
                                    {{ Formatters::money($painel['financeiro']['receita_mes'] - $painel['financeiro']['despesa_mes']) }}
                                </strong>
                            </li>
                        </ul>

                        @if ($painel['financeiro']['venceram']->isNotEmpty())
                            <p class="nf-sub-label mb-1">Vencem em até 15 dias</p>
                            <ul class="nf-fact-list mb-0">
                                @foreach ($painel['financeiro']['venceram'] as $lancamento)
                                    <li>
                                        <span>
                                            {{ $lancamento->description }}
                                            <span class="nf-text-muted-2">· {{ $lancamento->client?->name ?? 'Sem cliente' }}</span>
                                        </span>
                                        <strong class="nf-valor nf-mono">
                                            {{ Formatters::money($lancamento->saldo()) }}
                                            <span class="nf-text-muted-2">{{ Formatters::date($lancamento->due_date) }}</span>
                                        </strong>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if ($painel['financeiro']['pagamentos']->isNotEmpty())
                            <div class="nf-form-secao">
                                <h2>Dinheiro que mudou de mão</h2>
                                <ul class="nf-fact-list mb-0">
                                    @foreach ($painel['financeiro']['pagamentos'] as $pagamento)
                                        <li>
                                            <span>
                                                {{ $pagamento->financialRecord?->description ?? 'Lançamento removido' }}
                                                <span class="nf-text-muted-2">
                                                    · {{ Payment::rotuloMetodo($pagamento->method) }}
                                                    · {{ $pagamento->user?->name ?? 'sistema' }}
                                                </span>
                                            </span>
                                            <strong class="nf-valor nf-mono">
                                                {{ Formatters::money($pagamento->amount) }}
                                                <span class="nf-text-muted-2">{{ Formatters::date($pagamento->paid_at) }}</span>
                                            </strong>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </x-ui.card>
                @endif

                @if ($temRelatorios || $temGps)
                    <x-ui.card title="Central de relatórios" subtitle="Fechamentos consolidados e atalhos rápidos de inteligência.">
                        <ul class="nf-report-list">
                            @if ($temRelatorios)
                                <li>
                                    <span class="nf-report-icon" aria-hidden="true"><i class="fa-solid fa-sack-dollar"></i></span>
                                    <div class="nf-report-meta">
                                        <strong>Relatório financeiro</strong>
                                        <span>Entradas, saídas e contas vencidas do período</span>
                                    </div>
                                    <x-ui.button :href="route('reports.financeiro')" variant="soft-primary" size="sm">Abrir</x-ui.button>
                                </li>
                                <li>
                                    <span class="nf-report-icon" aria-hidden="true"><i class="fa-solid fa-clipboard-check"></i></span>
                                    <div class="nf-report-meta">
                                        <strong>Desempenho operacional</strong>
                                        <span>Produção por técnico, prazos e visitas</span>
                                    </div>
                                    <x-ui.button :href="route('reports.operacao')" variant="soft-primary" size="sm">Abrir</x-ui.button>
                                </li>
                                <li>
                                    <span class="nf-report-icon" aria-hidden="true"><i class="fa-regular fa-life-ring"></i></span>
                                    <div class="nf-report-meta">
                                        <strong>Chamados e SLA</strong>
                                        <span>Protocolos por prioridade e tempo médio</span>
                                    </div>
                                    <x-ui.button :href="route('reports.chamados')" variant="soft-primary" size="sm">Abrir</x-ui.button>
                                </li>
                                <li>
                                    <span class="nf-report-icon" aria-hidden="true"><i class="fa-solid fa-boxes-stacked"></i></span>
                                    <div class="nf-report-meta">
                                        <strong>Posição de estoque</strong>
                                        <span>Saldo central, cargas e consumo por produto</span>
                                    </div>
                                    <x-ui.button :href="route('reports.estoque')" variant="soft-primary" size="sm">Abrir</x-ui.button>
                                </li>
                            @endif

                            @if ($temGps)
                                <li>
                                    <span class="nf-report-icon" aria-hidden="true"><i class="fa-solid fa-mobile-screen-button"></i></span>
                                    <div class="nf-report-meta">
                                        <strong>Aplicativo de Campo (PWA)</strong>
                                        <span>Check-in GPS e execução mobile para técnicos</span>
                                    </div>
                                    <x-ui.button :href="route('field.app')" variant="soft-primary" size="sm">Abrir</x-ui.button>
                                </li>
                            @endif
                        </ul>

                        <x-slot:tools>
                            @if ($temRelatorios)
                                <a class="nf-text-muted-2 small" href="{{ route('reports.index') }}">Ver todos</a>
                            @endif
                        </x-slot:tools>
                    </x-ui.card>
                @endif

                @if ($painel['equipe'] !== [])
                    <x-ui.card title="Radar de atividade em campo" subtitle="Visão instantânea da cobertura técnica da empresa.">
                        <div class="nf-fr-radar-wrap"
                            @if ($temGps)
                                data-nf-field-radar
                                data-nf-live-url="{{ route('gps.live') }}"
                                data-nf-geo-search-url="{{ route('gps.geo.search') }}"
                                data-nf-geo-reverse-url="{{ route('gps.geo.reverse') }}"
                                data-nf-geofence-radius="{{ $raioGeofence ?? 50 }}"
                            @endif
                        >
                            @if ($temGps)
                                <div class="nf-fr-toolbar">
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Modo de visualização do radar">
                                        <button type="button" class="btn btn-primary" data-nf-radar-mode="tactic" aria-pressed="true">Radar Tático</button>
                                        <button type="button" class="btn btn-outline-secondary" data-nf-radar-mode="satellite" aria-pressed="false">Mapa ao Vivo</button>
                                    </div>
                                    <span class="small nf-text-muted-2">Geofence: <strong>{{ $raioGeofence ?? 50 }} m</strong> · Brasil</span>
                                </div>

                                <div class="nf-fr-live-strip" aria-live="polite">
                                    <div class="nf-fr-live-chip is-online">
                                        <span class="nf-fr-live-dot" aria-hidden="true"></span>
                                        <strong class="nf-mono" data-nf-fr-stat="online">0</strong>
                                        <span>Online GPS</span>
                                    </div>
                                    <div class="nf-fr-live-chip is-alert">
                                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                        <strong class="nf-mono" data-nf-fr-stat="alert">0</strong>
                                        <span>Alerta</span>
                                    </div>
                                    <div class="nf-fr-live-chip">
                                        <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
                                        <strong class="nf-mono" data-nf-fr-stat="orders">0</strong>
                                        <span>Ordens no mapa</span>
                                    </div>
                                    <div class="nf-fr-live-chip">
                                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                                        <strong class="nf-mono" data-nf-fr-stat="points">0</strong>
                                        <span>Pontos GPS</span>
                                    </div>
                                </div>
                            @endif

                            <div class="nf-radar-box" data-nf-radar-pane="tactic" aria-hidden="true">
                                <div class="nf-radar-hud">
                                    <span class="nf-radar-hud-pill">
                                        <span class="nf-radar-hud-dot"></span>
                                        Telemetria em campo · Ao vivo
                                    </span>
                                    <span class="nf-radar-hud-freq">GPS · 15S</span>
                                </div>

                                <span class="nf-radar-sweep"></span>

                                <svg viewBox="0 0 400 196" class="nf-radar-svg">
                                    <g class="nf-radar-grid">
                                        <line x1="0" y1="49" x2="400" y2="49" />
                                        <line x1="0" y1="98" x2="400" y2="98" />
                                        <line x1="0" y1="147" x2="400" y2="147" />
                                        <line x1="80" y1="0" x2="80" y2="196" />
                                        <line x1="160" y1="0" x2="160" y2="196" />
                                        <line x1="240" y1="0" x2="240" y2="196" />
                                        <line x1="320" y1="0" x2="320" y2="196" />
                                    </g>
                                    <path d="M 18 158 Q 112 118 200 134 T 386 78" class="nf-radar-contour" />
                                    <path d="M 12 42 Q 110 88 206 54 T 390 142" class="nf-radar-contour" />
                                    <line x1="200" y1="18" x2="200" y2="178" class="nf-radar-axis" />
                                    <line x1="112" y1="98" x2="288" y2="98" class="nf-radar-axis" />
                                    <circle cx="200" cy="98" r="28" class="nf-radar-ring is-dashed" />
                                    <circle cx="200" cy="98" r="56" class="nf-radar-ring" />
                                    <circle cx="200" cy="98" r="82" class="nf-radar-ring is-dashed" />
                                    <text x="200" y="14" text-anchor="middle" class="nf-radar-cardinal">N</text>
                                    <text x="296" y="101" text-anchor="start" class="nf-radar-cardinal">L</text>
                                    <text x="200" y="191" text-anchor="middle" class="nf-radar-cardinal">S</text>
                                    <text x="104" y="101" text-anchor="end" class="nf-radar-cardinal">O</text>

                                    <path d="M 134 74 Q 170 64 200 98 T 258 64 L 296 120" class="nf-radar-route" />

                                    <circle cx="200" cy="98" r="3" class="nf-radar-pin" />

                                    <circle cx="134" cy="74" r="9" class="nf-radar-halo" />
                                    <circle cx="134" cy="74" r="4.5" class="nf-radar-pin" />

                                    <circle cx="258" cy="64" r="10" class="nf-radar-halo delay-1" />
                                    <circle cx="258" cy="64" r="4.5" class="nf-radar-pin" />

                                    <circle cx="176" cy="136" r="8" class="nf-radar-halo delay-2" />
                                    <circle cx="176" cy="136" r="4" class="nf-radar-pin" />

                                    <circle cx="296" cy="120" r="8" class="nf-radar-halo delay-3" />
                                    <circle cx="296" cy="120" r="4" class="nf-radar-pin" />
                                </svg>
                            </div>

                            @if ($temGps)
                                <div class="nf-map-fullscreen-host"
                                    data-nf-radar-pane="satellite"
                                    hidden
                                    data-nf-geo-search-url="{{ route('gps.geo.search') }}"
                                    data-nf-geo-reverse-url="{{ route('gps.geo.reverse') }}"
                                >
                                    <div class="nf-map-search-wrap">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
                                            <input type="search"
                                                class="form-control"
                                                data-nf-map-search-input
                                                placeholder="Buscar rua, avenida, viela, beco, bairro, comunidade ou CEP no Brasil…"
                                                aria-label="Buscar endereço real no Brasil"
                                                autocomplete="off">
                                            <button type="button" class="btn btn-outline-secondary" data-nf-map-search-clear hidden aria-label="Limpar busca">
                                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="btn btn-primary" data-nf-map-search-btn>Buscar</button>
                                        </div>
                                        <div class="nf-map-search-results" data-nf-map-search-results hidden role="listbox" aria-label="Resultados de endereço"></div>
                                    </div>

                                    <div class="nf-map-controls-bar">
                                        <div class="btn-group btn-group-sm nf-map-layer-group" role="group" aria-label="Camadas cartográficas reais">
                                            <button type="button" class="btn btn-primary" data-nf-map-layer="streets" aria-pressed="true">Ruas &amp; Vielas</button>
                                            <button type="button" class="btn btn-outline-secondary" data-nf-map-layer="hybrid" aria-pressed="false">Satélite + Ruas</button>
                                            <button type="button" class="btn btn-outline-secondary" data-nf-map-layer="satellite" aria-pressed="false">Satélite</button>
                                        </div>
                                        <div class="d-flex flex-wrap gap-1 align-items-center">
                                            <span class="small nf-text-muted-2 me-1 d-none d-sm-inline">Raio: <strong>{{ $raioGeofence ?? 50 }} m</strong></span>
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-map-locate title="Minha localização GPS">
                                                <i class="fa-solid fa-crosshairs" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-map-fit title="Enquadrar cobertura">
                                                <i class="fa-solid fa-users-viewfinder" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-map-wheel aria-pressed="false" title="Ativar zoom com roda do mouse">
                                                <i class="fa-solid fa-computer-mouse" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-map-fullscreen aria-pressed="false">
                                                <i class="fa-solid fa-expand me-1" aria-hidden="true"></i><span>Tela cheia</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div id="nf-dash-radar-map" class="nf-fr-map" role="application" aria-label="Mapa em tempo real de ruas, avenidas, vielas, becos, bairros e comunidades do Brasil"></div>
                                    <div class="nf-map-hud" data-nf-map-hud hidden aria-live="polite"></div>

                                    <div class="nf-fr-empty-hint" data-nf-fr-empty-hint hidden>
                                        <span class="small">
                                            <i class="fa-solid fa-satellite-dish me-1" aria-hidden="true"></i>
                                            Nenhum técnico ou ordem com GPS ativo agora. Pesquise qualquer rua/comunidade acima ou ative o rastreamento no celular.
                                        </span>
                                        <div class="d-flex flex-wrap gap-1">
                                            <x-ui.button :href="route('field.app')" variant="soft-primary" size="sm" icon="fa-solid fa-mobile-screen-button">
                                                Ativar GPS no Celular
                                            </x-ui.button>
                                            @if ($usuario->hasPermission('technicians.create') && Route::has('technicians.create'))
                                                <x-ui.button :href="route('technicians.create')" variant="ghost" size="sm" icon="fa-solid fa-user-plus">
                                                    Novo Técnico
                                                </x-ui.button>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <div class="nf-radar-stats">
                                <div class="nf-radar-stat">
                                    <i class="fa-solid fa-users-gear" aria-hidden="true"></i>
                                    <strong class="nf-mono">{{ $painel['equipe']['total'] }}</strong>
                                    <span>Na escala</span>
                                </div>
                                <div class="nf-radar-stat">
                                    <i class="fa-solid fa-user-check" aria-hidden="true"></i>
                                    <strong class="nf-mono">{{ $painel['equipe']['disponiveis'] }}</strong>
                                    <span>Disponíveis</span>
                                </div>
                                <div class="nf-radar-stat">
                                    <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                                    <strong class="nf-mono">{{ $painel['equipe']['em_campo'] }}</strong>
                                    <span>Em campo</span>
                                </div>
                                @if ($painel['agenda'] !== [])
                                    <div class="nf-radar-stat">
                                        <i class="fa-regular fa-calendar-check" aria-hidden="true"></i>
                                        <strong class="nf-mono">{{ $painel['agenda']['hoje']->count() }}</strong>
                                        <span>Hoje</span>
                                    </div>
                                @endif
                            </div>

                            @if ($temGps)
                                <div class="nf-fr-agents" data-nf-radar-agents aria-live="polite"></div>

                                <div class="nf-card-cta">
                                    <x-ui.button :href="route('gps.index')" variant="soft-primary" size="sm" icon="fa-solid fa-map-location-dot">
                                        Abrir Mapa GPS ao vivo
                                    </x-ui.button>
                                </div>
                            @endif
                        </div>
                    </x-ui.card>
                @endif
            </div>
        </section>
    @endif

    {{-- Agenda, Pontualidade e Estoque --}}
    @if ($painel['agenda'] !== [] || $painel['ordens'] !== [] || $painel['estoque'] !== [])
        <section class="nf-dashboard-section" aria-labelledby="nf-dashboard-operacao">
            <div class="nf-dashboard-section-head">
                <h2 class="nf-dashboard-section-title" id="nf-dashboard-operacao">Agenda, execução e estoque</h2>
                <p class="nf-dashboard-section-note">Compromissos do dia, pontualidade e reposição do almoxarifado</p>
            </div>

            <div class="row g-3">
                @if ($painel['agenda'] !== [])
                    <div class="col-12 col-xl-4">
                        <x-ui.card title="Agenda de hoje" :subtitle="$usuario->technician
                            ? 'As janelas marcadas para você hoje.'
                            : 'Compromissos gravados na agenda desta empresa.'">
                            @if ($painel['agenda']['hoje']->isEmpty())
                                <x-ui.state tone="empty" title="Dia sem compromissos">
                                    <p class="mb-2">Nenhuma janela começando hoje. O calendário mostra a semana inteira.</p>
                                    <x-ui.button variant="ghost" size="sm" :href="route('agenda.index')"
                                        icon="fa-solid fa-calendar-days">Abrir a agenda</x-ui.button>
                                </x-ui.state>
                            @else
                                <ul class="nf-timeline mb-0">
                                    @foreach ($painel['agenda']['hoje'] as $compromisso)
                                        <li>
                                            <span class="nf-timeline-time nf-mono">{{ Formatters::time($compromisso->starts_at) }}</span>
                                            <div class="nf-timeline-body">
                                                <p class="mb-0">
                                                    <a href="{{ route('agenda.show', $compromisso) }}">{{ $compromisso->title }}</a>
                                                </p>
                                                <p class="mb-0 nf-timeline-text">
                                                    {{ $compromisso->technician?->name ?? 'Sem técnico' }}
                                                    @if ($compromisso->client)
                                                        · {{ $compromisso->client->name }}
                                                    @endif
                                                    @if ($compromisso->location)
                                                        · {{ $compromisso->location }}
                                                    @endif
                                                </p>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            <x-slot:tools>
                                <a class="nf-text-muted-2 small" href="{{ route('agenda.index') }}">
                                    {{ $painel['agenda']['proximos'] }} em 7 dias
                                </a>
                            </x-slot:tools>
                        </x-ui.card>
                    </div>
                @endif

                @if ($painel['ordens'] !== [])
                    <div class="col-12 col-xl-4">
                        <x-ui.card title="Ordens por estado" subtitle="Contagem real por status, do total registrado.">
                            @if ($painel['ordens']['distribuicao'] === [])
                                <x-ui.state tone="empty" title="Sem ordens registradas">
                                    A distribuição aparece quando houver a primeira ordem desta empresa.
                                </x-ui.state>
                            @else
                                <ul class="nf-bar-list mb-0">
                                    @foreach ($painel['ordens']['distribuicao'] as $linha)
                                        <li>
                                            <div class="nf-bar-head">
                                                <span>{{ $linha['label'] }}</span>
                                                <span class="nf-mono">{{ $linha['total'] }}</span>
                                            </div>
                                            <div class="nf-bar-track" role="img"
                                                aria-label="{{ $linha['label'] }}: {{ $linha['total'] }} ordens ({{ $linha['porcentagem'] }}% do total)">
                                                <div class="nf-bar-fill tone-{{ $linha['tone'] }}"
                                                    style="--nf-bar-width: {{ $linha['porcentagem'] }}%"></div>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if ($painel['ordens']['pontualidade'] !== null)
                                <x-slot:footer>
                                    <div class="nf-pontualidade">
                                        <x-ui.gauge :percentual="$painel['ordens']['pontualidade']['percentual']"
                                            :tom="$painel['ordens']['pontualidade']['tom']">
                                            {{ $painel['ordens']['pontualidade']['percentual'] }}%
                                        </x-ui.gauge>

                                        <div>
                                            <p class="nf-pontualidade-rotulo mb-1">Entregas no prazo</p>
                                            <p class="nf-pontualidade-texto mb-0">
                                                {{ $painel['ordens']['pontualidade']['no_prazo'] }} de
                                                {{ $painel['ordens']['pontualidade']['total'] }} ordens concluídas
                                                nos últimos 30 dias terminaram dentro do prazo que a própria ficha previu.
                                            </p>
                                        </div>
                                    </div>
                                </x-slot:footer>
                            @endif
                        </x-ui.card>
                    </div>
                @endif

                @if ($painel['estoque'] !== [])
                    <div class="col-12 col-xl-4">
                        <x-ui.card title="Estoque para repor" subtitle="Saldo central derivado das movimentações, contra o ponto de reposição.">
                            @if ($painel['estoque']['reposicao']->isEmpty())
                                <x-ui.state tone="empty" title="Nenhum item abaixo do ponto">
                                    Todo o estoque central está acima do mínimo configurado.
                                </x-ui.state>
                            @else
                                <div class="table-responsive">
                                    <table class="table nf-table nf-table-wrap align-middle mb-0">
                                        <caption class="visually-hidden">Produtos com saldo central abaixo do ponto de reposição</caption>
                                        <thead>
                                            <tr>
                                                <th scope="col">SKU</th>
                                                <th scope="col">Produto</th>
                                                <th scope="col" class="text-end">Saldo / ponto</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($painel['estoque']['reposicao'] as $produto)
                                                <tr>
                                                    <td class="nf-mono">{{ $produto->sku }}</td>
                                                    <td>{{ $produto->name }}</td>
                                                    <td class="nf-mono text-end">
                                                        <span class="nf-status-canceled">{{ Formatters::decimal($produto->central_balance, 2) }}</span> <span class="nf-text-muted-2">/ {{ Formatters::decimal($produto->reorder_point, 2) }}</span>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </x-ui.card>
                    </div>

                    <div class="col-12">
                        <x-ui.card title="Últimas movimentações" subtitle="O que entrou e saiu, com o efeito de cada linha no saldo que ela mexe.">
                            @if ($painel['estoque']['movimentacoes']->isEmpty())
                                <x-ui.state tone="empty" title="Nenhuma movimentação registrada">
                                    O livro-caixa do estoque está vazio nesta empresa.
                                </x-ui.state>
                            @else
                                <ul class="nf-fact-list mb-0">
                                    @foreach ($painel['estoque']['movimentacoes'] as $movimento)
                                        @php
                                            $central = $movimento->efeitoCentral();
                                            $carga = $movimento->efeitoTecnico() ?? 0.0;
                                            $efeito = abs($central) >= abs($carga) ? $central : $carga;
                                            $unidade = Formatters::unidade($movimento->product?->unit);
                                        @endphp
                                        <li>
                                            <span>
                                                @if ($movimento->product)
                                                    @can('products.view')
                                                        <a href="{{ route('products.show', $movimento->product) }}">{{ $movimento->product->name }}</a>
                                                    @else
                                                        {{ $movimento->product->name }}
                                                    @endcan
                                                @else
                                                    <span class="nf-text-muted-2">Produto removido do cadastro</span>
                                                @endif
                                                <span class="nf-text-muted-2">
                                                    · {{ StatusCatalog::label('movement', $movimento->type) }}
                                                    · {{ $movimento->technician?->name ?? 'central' }}
                                                </span>
                                            </span>
                                            <strong class="nf-mono {{ $efeito < 0 ? 'nf-status-canceled' : 'nf-status-done' }}">
                                                {{ ($efeito < 0 ? '−' : '+') . Formatters::decimal(abs($efeito)) }}
                                                <span class="nf-text-muted-2">{{ $unidade }}</span>
                                                <span class="nf-text-muted-2">{{ Formatters::time($movimento->recorded_at) }}</span>
                                            </strong>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            <x-slot:tools>
                                <a class="nf-text-muted-2 small" href="{{ route('movements.index') }}">Ver o livro-caixa</a>
                            </x-slot:tools>
                        </x-ui.card>
                    </div>
                @endif
            </div>
        </section>
    @endif

    @if ($painel['equipe'] !== [] || $painel['notificacoes'] !== [] || $painel['base'] !== [])
        <section class="nf-dashboard-section" aria-labelledby="nf-dashboard-contexto">
            <div class="nf-dashboard-section-head">
                <h2 class="nf-dashboard-section-title" id="nf-dashboard-contexto">Pessoas e contexto</h2>
                <p class="nf-dashboard-section-note">Quem opera e o que a casa registra</p>
            </div>

            <div class="row g-3">
                @if ($painel['equipe'] !== [])
                    <div class="col-12 col-xl-4">
                        <x-ui.card title="Equipe" subtitle="Técnicos ativos e ordens em aberto de cada um.">
                            @if ($painel['equipe']['lista']->isEmpty())
                                <x-ui.state tone="empty" title="Nenhum técnico cadastrado">
                                    Cadastre a equipe para ver a carga de trabalho por aqui.
                                </x-ui.state>
                            @else
                                <ul class="nf-fact-list mb-0">
                                    @foreach ($painel['equipe']['lista'] as $tecnico)
                                        <li>
                                            <span>
                                                {{ $tecnico->name }}
                                                <span class="{{ StatusCatalog::badge('technician', $tecnico->status) }}">
                                                    {{ StatusCatalog::label('technician', $tecnico->status) }}
                                                </span>
                                            </span>
                                            <strong class="nf-mono">{{ $tecnico->service_orders_count }} em aberto</strong>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </x-ui.card>
                    </div>
                @endif

                @if ($painel['notificacoes'] !== [])
                    <div class="col-12 col-xl-4">
                        <x-ui.card title="Notificações" subtitle="Avisos gravados para esta conta.">
                            @if ($painel['notificacoes']['lista']->isEmpty())
                                <x-ui.state tone="empty" title="Nada novo">
                                    Nenhuma notificação para {{ $usuario->name }} nesta empresa.
                                </x-ui.state>
                            @else
                                <ul class="nf-timeline mb-0">
                                    @foreach ($painel['notificacoes']['lista'] as $notificacao)
                                        <li>
                                            <span class="nf-timeline-time nf-mono" aria-hidden="true">
                                                <i class="{{ $notificacao->read_at ? 'fa-regular fa-circle-check' : 'fa-solid fa-circle' }}"></i>
                                            </span>
                                            <div class="nf-timeline-body">
                                                <p class="mb-0">{{ $notificacao->title }}</p>
                                                <p class="mb-0 nf-timeline-text">
                                                    {{ Formatters::dateTime($notificacao->created_at) }}
                                                    @if (! $notificacao->read_at)
                                                        · <span class="nf-status nf-status-waiting">sem leitura</span>
                                                    @endif
                                                </p>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </x-ui.card>
                    </div>
                @endif

                @if ($painel['base'] !== [])
                    <div class="col-12 col-xl-4">
                        <x-ui.card title="Base consultada" subtitle="Contagens reais no MySQL desta empresa.">
                            <ul class="nf-fact-list mb-0">
                                @foreach ($painel['base'] as $linha)
                                    <li>
                                        <span>{{ $linha['label'] }}</span>
                                        <strong class="nf-mono">{{ $linha['value'] }}</strong>
                                    </li>
                                @endforeach
                            </ul>

                            <x-slot:footer>
                                <p class="mb-0 nf-text-muted-2">
                                    Só aparece o módulo que o seu papel pode ver: um indicador sem
                                    permissão não é ocultado no HTML, a consulta dele não chega a rodar.
                                </p>
                            </x-slot:footer>
                        </x-ui.card>
                    </div>
                @endif
            </div>
        </section>
    @endif

    <section class="nf-dashboard-section" aria-labelledby="nf-dashboard-sessao">
        <div class="nf-dashboard-section-head">
            <h2 class="nf-dashboard-section-title" id="nf-dashboard-sessao">Sua sessão</h2>
            <p class="nf-dashboard-section-note">A conta e a empresa que o contexto resolveu no login</p>
        </div>

        <x-ui.card title="Quem está operando" subtitle="Sessão, empresa e plano que o contexto resolveu no login.">
            <div class="d-flex flex-wrap gap-3 align-items-start">
                <span class="nf-avatar nf-avatar-lg" aria-hidden="true">{{ $usuario->initials() }}</span>

                <div class="flex-grow-1 nf-session">
                    <dl class="nf-dl mb-0">
                        <div>
                            <dt>Nome</dt>
                            <dd>{{ $usuario->name }}</dd>
                        </div>
                        <div>
                            <dt>E-mail</dt>
                            <dd class="nf-mono">{{ $usuario->email }}</dd>
                        </div>
                        <div>
                            <dt>Papel</dt>
                            <dd>
                                @forelse ($usuario->roles as $papel)
                                    <span class="badge text-bg-primary">{{ $papel->name }}</span>
                                @empty
                                    <span class="badge text-bg-secondary">Sem papel atribuído</span>
                                @endforelse
                            </dd>
                        </div>
                        <div>
                            <dt>Empresa</dt>
                            <dd>{{ $usuario->company?->name ?? 'Sem empresa vinculada' }}</dd>
                        </div>
                        @if ($usuario->company?->plan)
                            <div>
                                <dt>Plano</dt>
                                <dd>{{ $usuario->company->plan->name }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt>Último acesso</dt>
                            <dd class="nf-mono">
                                @if ($usuario->last_login_at)
                                    {{ Formatters::dateTime($usuario->last_login_at) }}
                                    <span class="nf-text-muted-2">{{ $usuario->last_login_at->diffForHumans() }}</span>
                                @else
                                    <span class="nf-text-muted-2">Primeiro acesso desta conta.</span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>

            <x-slot:tools>
                <span class="nf-status nf-status-done">Conta ativa</span>
            </x-slot:tools>
        </x-ui.card>
    </section>

    {{-- Faixa Executiva de Resumo Inferior (demais KPIs do banco em ordem fiel) --}}
    @if ($kpisBase !== [])
        <section class="nf-dashboard-section" aria-labelledby="nf-dashboard-resumo-final">
            <div class="nf-dashboard-section-head">
                <h2 class="nf-dashboard-section-title" id="nf-dashboard-resumo-final">Indicadores complementares</h2>
                <p class="nf-dashboard-section-note">Carteira, estoque, caixa e alertas consolidados</p>
            </div>

            <div class="nf-kpi-grid is-bottom-strip">
                @foreach ($kpisBase as $kpi)
                    <div class="card nf-kpi tone-{{ $kpi['tone'] }}">
                        <div class="card-body">
                            <div class="d-flex gap-3 align-items-start">
                                <span class="nf-icon-tile tone-{{ $kpi['tone'] }}" aria-hidden="true">
                                    <i class="{{ $kpi['icon'] }}"></i>
                                </span>

                                <div class="flex-grow-1 nf-kpi-body">
                                    <p class="nf-kpi-label mb-1">{{ $kpi['label'] }}</p>
                                    <p class="nf-kpi-value mb-0 {{ str_starts_with((string) $kpi['value'], 'R$ ') ? 'nf-kpi-value-money' : '' }}">{{ $kpi['value'] }}</p>

                                    @if (isset($kpi['delta']))
                                        <p class="nf-kpi-delta is-{{ $kpi['delta']['direction'] }} mb-0 mt-2">
                                            <i class="fa-solid {{ $kpi['delta']['direction'] === 'down' ? 'fa-arrow-down' : ($kpi['delta']['direction'] === 'up' ? 'fa-arrow-up' : 'fa-minus') }}" aria-hidden="true"></i>
                                            <span>{{ $kpi['delta']['text'] }}</span>
                                        </p>
                                    @elseif (! empty($kpi['hint']))
                                        <p class="nf-kpi-hint mb-0 mt-2">{{ $kpi['hint'] }}</p>
                                    @endif

                                    @if (isset($kpi['spark']))
                                        <x-ui.sparkline :serie="$kpi['spark']" />
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.app>
