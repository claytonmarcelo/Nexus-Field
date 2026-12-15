@use('App\Support\Formatters')
@use('App\Support\StatusCatalog')

<x-layouts.app
    title="Assinaturas da Plataforma"
    subtitle="Indicadores de receita recorrente (MRR), gestão de empresas assinantes, suspensão e webhooks."
    :trilha="['Plataforma' => route('platform.plans.index'), 'Assinaturas' => null]"
>
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card nf-kpi tone-done h-100">
                <div class="card-body">
                    <div class="d-flex gap-3 align-items-start">
                        <span class="nf-icon-tile tone-done" aria-hidden="true">
                            <i class="fa-solid fa-chart-line"></i>
                        </span>
                        <div class="flex-grow-1 nf-kpi-body">
                            <p class="nf-kpi-label mb-1">Receita recorrente mensal (MRR)</p>
                            <p class="nf-kpi-value nf-kpi-value-money mb-0">{{ Formatters::money($resumo['mrr']) }}</p>
                            <p class="nf-kpi-hint mb-0 mt-2">Assinaturas ativas e em carência</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card nf-kpi tone-open h-100">
                <div class="card-body">
                    <div class="d-flex gap-3 align-items-start">
                        <span class="nf-icon-tile tone-open" aria-hidden="true">
                            <i class="fa-solid fa-sack-dollar"></i>
                        </span>
                        <div class="flex-grow-1 nf-kpi-body">
                            <p class="nf-kpi-label mb-1">Receita (30 dias)</p>
                            <p class="nf-kpi-value nf-kpi-value-money mb-0">{{ Formatters::money($resumo['receita_30d']) }}</p>
                            <p class="nf-kpi-hint mb-0 mt-2">{{ $resumo['pagamentos_30d'] }} pagamento(s) aprovado(s)</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card nf-kpi tone-waiting h-100">
                <div class="card-body">
                    <div class="d-flex gap-3 align-items-start">
                        <span class="nf-icon-tile tone-waiting" aria-hidden="true">
                            <i class="fa-solid fa-building-circle-check"></i>
                        </span>
                        <div class="flex-grow-1 nf-kpi-body">
                            <p class="nf-kpi-label mb-1">Assinaturas ativas</p>
                            <p class="nf-kpi-value mb-0">{{ $resumo['ativas'] }}</p>
                            <p class="nf-kpi-hint mb-0 mt-2">{{ $resumo['pendentes'] }} aguardando · {{ $resumo['risco'] }} em risco</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card nf-kpi tone-{{ $resumo['webhooks_falha'] > 0 ? 'canceled' : 'progress' }} h-100">
                <div class="card-body">
                    <div class="d-flex gap-3 align-items-start">
                        <span class="nf-icon-tile tone-{{ $resumo['webhooks_falha'] > 0 ? 'canceled' : 'progress' }}" aria-hidden="true">
                            <i class="fa-solid fa-bolt"></i>
                        </span>
                        <div class="flex-grow-1 nf-kpi-body">
                            <p class="nf-kpi-label mb-1">Webhooks recentes</p>
                            <p class="nf-kpi-value mb-0">{{ $resumo['webhooks_total'] }}</p>
                            <p class="nf-kpi-hint mb-0 mt-2">{{ $resumo['webhooks_falha'] }} com falha ou pendente</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <x-ui.card title="Empresas e controle de assinatura" subtitle="Filtre por status, altere plano, estenda validade ou suspenda contas com registro obrigatório em auditoria.">
        <form method="GET" action="{{ route('platform.subscriptions.index') }}" class="row g-2 align-items-end mb-3">
            <div class="col-12 col-md-5">
                <label class="form-label small" for="q-empresa">Buscar empresa</label>
                <input id="q-empresa" type="search" name="q" value="{{ $busca }}" class="form-control form-control-sm" placeholder="Nome, slug ou e-mail">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small" for="status-filtro">Status da assinatura</label>
                <select id="status-filtro" name="status" class="form-select form-select-sm">
                    <option value="">Todos os status</option>
                    @foreach (['pending_payment', 'active', 'trial', 'past_due', 'expired', 'canceled'] as $st)
                        <option value="{{ $st }}" @selected($statusFiltro === $st)>
                            {{ StatusCatalog::label('subscription', $st) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <x-ui.button type="submit" size="sm" variant="primary" icon="fa-solid fa-magnifying-glass">Filtrar</x-ui.button>
                @if ($busca !== '' || $statusFiltro !== '')
                    <x-ui.button :href="route('platform.subscriptions.index')" size="sm" variant="ghost">Limpar</x-ui.button>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="table nf-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Empresa</th>
                        <th scope="col">Usuários</th>
                        <th scope="col">Plano / Status</th>
                        <th scope="col" class="text-end">Ajuste administrativo</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($empresas as $empresa)
                        <tr>
                            <td>
                                <strong>{{ $empresa->name }}</strong>
                                <div class="small nf-text-muted-2 nf-mono">{{ $empresa->slug }}</div>
                                @if ($empresa->status === 'suspended')
                                    <span class="nf-status nf-status-canceled mt-1">Suspensa</span>
                                @endif
                            </td>
                            <td class="nf-mono">{{ $empresa->users_count }}</td>
                            <td>
                                <div>{{ $empresa->plan?->name ?? 'Sem plano' }}</div>
                                <span class="{{ StatusCatalog::badge('subscription', (string) $empresa->subscription_status) }}">
                                    {{ StatusCatalog::label('subscription', (string) $empresa->subscription_status) }}
                                </span>
                                @if ($empresa->expires_at)
                                    <div class="small nf-text-muted-2 nf-mono mt-1">Vence {{ Formatters::date($empresa->expires_at) }}</div>
                                @endif
                            </td>
                            <td class="text-end">
                                <form method="POST" action="{{ route('platform.subscriptions.update', $empresa) }}" class="d-inline-flex flex-wrap gap-2 justify-content-end align-items-center">
                                    @csrf
                                    @method('PUT')
                                    <select name="plan_id" class="form-select form-select-sm" style="width: auto" aria-label="Plano de {{ $empresa->name }}">
                                        <option value="">Sem plano</option>
                                        @foreach ($planos as $plano)
                                            <option value="{{ $plano->id }}" @selected((int) $empresa->plan_id === (int) $plano->id)>
                                                {{ $plano->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <select name="subscription_status" class="form-select form-select-sm" style="width: auto" aria-label="Status de {{ $empresa->name }}">
                                        @foreach (['pending_payment', 'trial', 'active', 'past_due', 'expired', 'canceled'] as $st)
                                            <option value="{{ $st }}" @selected($empresa->subscription_status === $st)>
                                                {{ StatusCatalog::label('subscription', $st) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <select name="company_status" class="form-select form-select-sm" style="width: auto" aria-label="Situação de {{ $empresa->name }}">
                                        <option value="active" @selected($empresa->status === 'active')>Empresa ativa</option>
                                        <option value="suspended" @selected($empresa->status === 'suspended')>Suspensa</option>
                                    </select>
                                    <select name="extend_days" class="form-select form-select-sm" style="width: auto" aria-label="Estender validade">
                                        <option value="0">Manter prazo</option>
                                        <option value="30">+30 dias</option>
                                        <option value="90">+90 dias</option>
                                        <option value="365">+1 ano</option>
                                    </select>
                                    <input type="text" name="reason" class="form-control form-control-sm" style="width: 11rem" placeholder="Motivo (auditoria)">
                                    <x-ui.button type="submit" size="sm" variant="secondary">Salvar</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center nf-text-muted-2 py-4">Nenhuma empresa encontrada para este filtro.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <div class="row g-3 mt-1">
        <div class="col-12 col-xl-6">
            <x-ui.card title="Pagamentos recentes">
                @if ($pagamentos->isEmpty())
                    <x-ui.state tone="empty" title="Nenhum pagamento registrado ainda" />
                @else
                    <div class="table-responsive">
                        <table class="table nf-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">Referência</th>
                                    <th scope="col">Empresa / Plano</th>
                                    <th scope="col">Valor</th>
                                    <th scope="col">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pagamentos as $pagamento)
                                    <tr>
                                        <td class="nf-mono small">{{ $pagamento->external_reference }}</td>
                                        <td>
                                            <div>{{ $pagamento->company?->name ?? '—' }}</div>
                                            <div class="small nf-text-muted-2">{{ $pagamento->plan?->name ?? '—' }}</div>
                                        </td>
                                        <td class="nf-mono">{{ Formatters::money((float) $pagamento->amount) }}</td>
                                        <td>
                                            <span class="{{ StatusCatalog::badge('billing_payment', (string) $pagamento->status) }}">
                                                {{ StatusCatalog::label('billing_payment', (string) $pagamento->status) }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>
        </div>

        <div class="col-12 col-xl-6">
            <x-ui.card title="Notificações de pagamento (Webhooks)" subtitle="Eventos recebidos do provedor com proteção contra duplicidade e opção de reprocessamento manual.">
                @if ($webhooks->isEmpty())
                    <x-ui.state tone="empty" title="Nenhuma notificação de pagamento recebida ainda" />
                @else
                    <div class="table-responsive">
                        <table class="table nf-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">Evento</th>
                                    <th scope="col">Provedor</th>
                                    <th scope="col">Situação</th>
                                    <th scope="col" class="text-end">Ação</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($webhooks as $evento)
                                    <tr>
                                        <td>
                                            <div class="nf-mono small">{{ $evento->event_id }}</div>
                                            <div class="small nf-text-muted-2">{{ Formatters::dateTime($evento->created_at) }}</div>
                                        </td>
                                        <td class="small">{{ StatusCatalog::label('gateway', (string) $evento->gateway) }}</td>
                                        <td>
                                            <span class="{{ StatusCatalog::badge('webhook', (string) $evento->status) }}">
                                                {{ StatusCatalog::label('webhook', (string) $evento->status) }}
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <form method="POST" action="{{ route('platform.webhooks.reprocess', $evento) }}">
                                                @csrf
                                                <x-ui.button type="submit" size="sm" variant="ghost" icon="fa-solid fa-rotate-right">
                                                    Reprocessar evento
                                                </x-ui.button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
