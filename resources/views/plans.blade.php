@use('App\Support\Formatters')

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <x-site-head
        :title="'Planos — '.config('app.name', 'NEXUS-FIELD')"
        description="Compare limites de usuários, técnicos, clientes e ordens de serviço por plano no NEXUS-FIELD."
        :leve="true"
    />
</head>
<body>
    <x-skip-links />

    <div class="nf-public">
        <x-public-header />

        <main id="conteudo">
            <section class="nf-section">
                <div class="container">
                    <header class="nf-section-head">
                        <p class="nf-label">Planos e capacidade</p>
                        <h1 class="nf-display nf-section-title">Capacidade alinhada à sua operação</h1>
                        <p class="nf-section-text">
                            Cada plano define os limites reais de usuários, técnicos, clientes e ordens
                            mensais da empresa. Todos mantêm isolamento por empresa, permissões por papel
                            e auditoria.
                        </p>
                    </header>

                    @if ($planos->isEmpty())
                        <x-ui.state
                            tone="empty"
                            title="Nenhum plano ativo cadastrado"
                            text="Os planos são gerenciados diretamente na base da plataforma."
                        />
                    @else
                        <div class="row g-4 align-items-stretch">
                            @foreach ($planos as $indice => $plano)
                                @php
                                    $ehAtual = $planoAtualId !== null && (int) $planoAtualId === (int) $plano->id;
                                    $ehDestaque = ! $ehAtual && $planos->count() >= 3 && $indice === 1;
                                    $preco = (float) $plano->price_monthly;
                                @endphp

                                <div class="col-12 col-md-6 {{ $planos->count() === 1 ? 'col-xl-6' : 'col-xl-4' }}">
                                    <article class="card h-100 nf-plan-card{{ $ehDestaque || $ehAtual ? ' nf-plan-card-featured' : '' }}">
                                        <div class="card-body d-flex flex-column">
                                            <div class="nf-plan-head">
                                                <h2 class="h4 mb-1">{{ $plano->name }}</h2>

                                                @if ($ehAtual)
                                                    <span class="nf-status nf-status-done">Plano atual</span>
                                                @elseif ($ehDestaque)
                                                    <span class="nf-status nf-status-open">Recomendado</span>
                                                @endif
                                            </div>

                                            @if ($plano->description)
                                                <p class="nf-text-muted-2 mb-3">{{ $plano->description }}</p>
                                            @endif

                                            <p class="nf-plan-price">
                                                @if ($preco <= 0)
                                                    <strong>Gratuito</strong>
                                                    <span>ambiente inicial</span>
                                                @else
                                                    <strong>{{ Formatters::money($preco) }}</strong>
                                                    <span>/ mês</span>
                                                @endif
                                            </p>

                                            <ul class="nf-fact-list mb-3">
                                                <li>
                                                    <span>Usuários</span>
                                                    <strong class="nf-mono">{{ $plano->max_users ?? 'Ilimitado' }}</strong>
                                                </li>
                                                <li>
                                                    <span>Técnicos</span>
                                                    <strong class="nf-mono">{{ $plano->max_technicians ?? 'Ilimitado' }}</strong>
                                                </li>
                                                <li>
                                                    <span>Clientes</span>
                                                    <strong class="nf-mono">{{ $plano->max_clients ? number_format($plano->max_clients, 0, ',', '.') : 'Ilimitado' }}</strong>
                                                </li>
                                                <li>
                                                    <span>Ordens por mês</span>
                                                    <strong class="nf-mono">{{ $plano->max_service_orders_per_month ? number_format($plano->max_service_orders_per_month, 0, ',', '.') : 'Ilimitado' }}</strong>
                                                </li>
                                            </ul>

                                            @if (is_array($plano->features) && $plano->features !== [])
                                                <ul class="nf-plan-features mb-4">
                                                    @foreach ($plano->features as $recurso)
                                                        <li>
                                                            <i class="fa-solid fa-check" aria-hidden="true"></i>
                                                            <span>{{ $rotulosRecursos[$recurso] ?? ucfirst((string) $recurso) }}</span>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @endif

                                            <div class="mt-auto">
                                                @auth
                                                    @if ($ehAtual)
                                                        <x-ui.button :href="route('dashboard')" variant="secondary" size="sm" wide icon="fa-solid fa-gauge-high">
                                                            Voltar ao painel
                                                        </x-ui.button>
                                                    @elseif (Route::has('settings.index'))
                                                        <x-ui.button :href="route('settings.index')" variant="primary" size="sm" wide icon="fa-solid fa-sliders">
                                                            Ver contrato atual
                                                        </x-ui.button>
                                                    @endif
                                                @else
                                                    <x-ui.button :href="route('register')" variant="{{ $ehDestaque ? 'primary' : 'secondary' }}" size="sm" wide icon="fa-solid fa-user-plus">
                                                        Criar conta
                                                    </x-ui.button>
                                                @endauth
                                            </div>
                                        </div>
                                    </article>
                                </div>
                            @endforeach
                        </div>

                        @if ($planos->count() > 1)
                            <div class="card mt-4">
                                <div class="card-header">
                                    <h2 class="card-title h5 mb-0">Comparativo técnico</h2>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table nf-table align-middle mb-0">
                                            <thead>
                                                <tr>
                                                    <th scope="col">Capacidade</th>
                                                    @foreach ($planos as $plano)
                                                        <th scope="col" class="text-end">{{ $plano->name }}</th>
                                                    @endforeach
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>Valor mensal</td>
                                                    @foreach ($planos as $plano)
                                                        <td class="text-end nf-mono">
                                                            {{ (float) $plano->price_monthly <= 0 ? 'Gratuito' : Formatters::money((float) $plano->price_monthly) }}
                                                        </td>
                                                    @endforeach
                                                </tr>
                                                <tr>
                                                    <td>Usuários</td>
                                                    @foreach ($planos as $plano)
                                                        <td class="text-end nf-mono">{{ $plano->max_users ?? 'Ilimitado' }}</td>
                                                    @endforeach
                                                </tr>
                                                <tr>
                                                    <td>Técnicos</td>
                                                    @foreach ($planos as $plano)
                                                        <td class="text-end nf-mono">{{ $plano->max_technicians ?? 'Ilimitado' }}</td>
                                                    @endforeach
                                                </tr>
                                                <tr>
                                                    <td>Clientes</td>
                                                    @foreach ($planos as $plano)
                                                        <td class="text-end nf-mono">{{ $plano->max_clients ? number_format($plano->max_clients, 0, ',', '.') : 'Ilimitado' }}</td>
                                                    @endforeach
                                                </tr>
                                                <tr>
                                                    <td>Ordens por mês</td>
                                                    @foreach ($planos as $plano)
                                                        <td class="text-end nf-mono">{{ $plano->max_service_orders_per_month ? number_format($plano->max_service_orders_per_month, 0, ',', '.') : 'Ilimitado' }}</td>
                                                    @endforeach
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endif
                </div>
            </section>
        </main>

        <x-public-footer />
    </div>

    <x-flash-messages />
</body>
</html>
