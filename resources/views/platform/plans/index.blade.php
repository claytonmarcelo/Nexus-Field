@use('App\Support\Formatters')

@php
    $kpisPlanos = [
        ['label' => 'Planos cadastrados', 'value' => $planos->count(), 'hint' => 'Catálogo comercial da plataforma', 'icon' => 'fa-solid fa-tags', 'tone' => 'open'],
        ['label' => 'Planos ativos', 'value' => $planos->where('is_active', true)->count(), 'hint' => 'Disponíveis na vitrine e checkout', 'icon' => 'fa-solid fa-circle-check', 'tone' => 'done'],
        ['label' => 'Empresas vinculadas', 'value' => (int) $planos->sum('companies_count'), 'hint' => 'Total distribuído entre os planos', 'icon' => 'fa-solid fa-building', 'tone' => 'progress'],
        ['label' => 'Maior mensalidade', 'value' => Formatters::money((float) ($planos->max('price_monthly') ?? 0)), 'hint' => 'Teto comercial vigente', 'icon' => 'fa-solid fa-arrow-trend-up', 'tone' => 'waiting'],
    ];
@endphp

<x-layouts.app
    title="Planos da Plataforma"
    subtitle="Gerencie preços, níveis, cores dentro da paleta NEXUS-FIELD, limites e módulos liberados por plano."
    :trilha="['Plataforma' => route('platform.plans.index'), 'Planos' => null]"
    modulo="financeiro"
>
    <x-ui.kpi-strip :items="$kpisPlanos" variant="financial" />
    <div class="mb-3 d-flex flex-wrap gap-2">
        <x-ui.button :href="route('platform.plans.create')" variant="primary" size="sm" icon="fa-solid fa-plus">
            Novo plano
        </x-ui.button>
        <x-ui.button :href="route('platform.subscriptions.index')" variant="ghost" size="sm" icon="fa-solid fa-building-circle-check">
            Gerenciar assinaturas
        </x-ui.button>
    </div>

    <x-ui.card title="Planos cadastrados" subtitle="Cada alteração reflete imediatamente na vitrine, em /planos e nas travas de acesso do backend.">
        <div class="table-responsive">
            <table class="table nf-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Ordem</th>
                        <th scope="col">Plano</th>
                        <th scope="col">Valor mensal</th>
                        <th scope="col">Nível</th>
                        <th scope="col">Limites</th>
                        <th scope="col">Empresas</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Ação</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($planos as $plano)
                        <tr>
                            <td class="nf-mono">{{ $plano->sort_order }}</td>
                            <td>
                                <strong>{{ $plano->name }}</strong>
                                <div class="small nf-text-muted-2">{{ $plano->slug }}</div>
                            </td>
                            <td class="nf-mono">{{ Formatters::money((float) $plano->price_monthly) }}</td>
                            <td class="nf-mono">{{ $plano->stars }}★</td>
                            <td class="small nf-mono">
                                {{ $plano->max_users }} usr · {{ $plano->max_technicians }} téc · {{ $plano->max_service_orders_per_month }} OS
                            </td>
                            <td class="nf-mono">{{ $plano->companies_count }}</td>
                            <td>
                                <span class="nf-status nf-status-{{ $plano->is_active ? 'done' : 'draft' }}">
                                    {{ $plano->is_active ? 'Ativo' : 'Inativo' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <x-ui.button :href="route('platform.plans.edit', $plano)" size="sm" variant="secondary" icon="fa-solid fa-pen">
                                    Editar
                                </x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <section class="nf-dashboard-section mt-4" aria-labelledby="nf-admin-preview-planos">
        <div class="nf-dashboard-section-head">
            <h2 class="nf-dashboard-section-title" id="nf-admin-preview-planos">Pré-visualização pública</h2>
            <p class="nf-dashboard-section-note">Como os planos ativos aparecem para os clientes</p>
        </div>

        <x-pricing-table :planos="$planos->where('is_active', true)->where('price_monthly', '>', 0)" modo="vitrine" />
    </section>
</x-layouts.app>
