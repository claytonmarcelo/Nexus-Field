@php
    $kpisRotas = [
        ['label' => 'Rotas ativas', 'value' => $resumo['total'], 'hint' => 'Lidas diretamente do roteador', 'icon' => 'fa-solid fa-diagram-project', 'tone' => 'done'],
        ['label' => 'Com permissão RBAC', 'value' => $resumo['protegidas_permissao'], 'hint' => 'Guardas permission:* explícitas', 'icon' => 'fa-solid fa-key', 'tone' => 'open'],
        ['label' => 'Bloqueio de plano', 'value' => $resumo['protegidas_plano'], 'hint' => 'Restritas por assinatura ativa', 'icon' => 'fa-solid fa-layer-group', 'tone' => 'progress'],
        ['label' => 'Exclusivas raiz', 'value' => $resumo['exclusivas_raiz'], 'hint' => 'Acesso restrito ao administrador raiz', 'icon' => 'fa-solid fa-user-lock', 'tone' => 'waiting'],
    ];
@endphp

<x-layouts.app
    title="Mapa de rotas do sistema"
    subtitle="Visão consolidada de todas as rotas ativas, permissões RBAC e bloqueios por plano comercial."
    :trilha="['Plataforma' => route('platform.plans.index'), 'Mapa de rotas' => null]"
    modulo="governanca"
>
    <x-ui.kpi-strip :items="$kpisRotas" variant="governance" />

    <div class="nf-list-head">
        <p class="nf-list-head-titulo">
            {{ $rotas->count() }} {{ $rotas->count() === 1 ? 'rota exibida' : 'rotas exibidas' }}
            @if ($busca !== '' || $grupoAtual !== '')
                · filtro ativo
            @endif
        </p>

        <div class="nf-list-acoes">
            <x-ui.button variant="ghost" size="sm" :href="route('roles.index')" icon="fa-solid fa-key">
                Gerenciar papéis
            </x-ui.button>
            <x-ui.button variant="ghost" size="sm" :href="route('users.index')" icon="fa-solid fa-user-shield">
                Gerenciar usuários
            </x-ui.button>
        </div>
    </div>

    <x-ui.card title="Filtrar rotas" subtitle="Busque por URI, nome da rota, permissão ou recurso do plano.">
        <form method="GET" action="{{ route('platform.routes.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <label for="filtro-q" class="form-label">Busca</label>
                <input id="filtro-q" type="search" name="q" value="{{ $busca }}" class="form-control"
                    placeholder="Ex.: ordens, financial.view, gps, plataforma...">
            </div>

            <div class="col-12 col-md-4">
                <label for="filtro-grupo" class="form-label">Grupo / Perfil</label>
                <select id="filtro-grupo" name="grupo" class="form-select">
                    <option value="">Todos os grupos ({{ $resumo['total'] }})</option>
                    @foreach ($grupos as $grupo)
                        <option value="{{ $grupo }}" @selected($grupoAtual === $grupo)>{{ $grupo }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-3 d-flex gap-2">
                <x-ui.button type="submit" variant="primary" size="sm" icon="fa-solid fa-magnifying-glass">
                    Filtrar
                </x-ui.button>
                @if ($busca !== '' || $grupoAtual !== '')
                    <x-ui.button variant="ghost" size="sm" :href="route('platform.routes.index')">
                        Limpar
                    </x-ui.button>
                @endif
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="Rotas registradas ({{ $rotas->count() }})"
        subtitle="Fonte da verdade lida diretamente do roteador Laravel em execução." class="mt-3">
        @if ($rotas->isEmpty())
            <x-ui.state tone="no-results" title="Nenhuma rota encontrada"
                text="Ajuste o termo de busca ou o grupo selecionado para listar as rotas do sistema." />
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Método</th>
                            <th>URI</th>
                            <th>Nome</th>
                            <th>Grupo</th>
                            <th>Permissão / Guarda</th>
                            <th>Plano</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rotas as $rota)
                            <tr>
                                <td class="nf-mono small">{{ implode(' | ', $rota['methods']) }}</td>
                                <td class="nf-mono small">{{ $rota['uri'] }}</td>
                                <td class="nf-mono small nf-text-muted-2">{{ $rota['name'] }}</td>
                                <td>{{ $rota['grupo'] }}</td>
                                <td class="small">
                                    @if ($rota['root'])
                                        <span class="nf-status nf-status-waiting">raiz</span>
                                    @endif
                                    @foreach ($rota['permissoes'] as $perm)
                                        <span class="nf-status nf-status-open nf-mono">{{ $perm }}</span>
                                    @endforeach
                                    @if (! $rota['root'] && $rota['permissoes'] === [])
                                        <span class="nf-text-muted-2">{{ $rota['auth'] ? 'autenticada' : 'pública' }}</span>
                                    @endif
                                </td>
                                <td class="small">
                                    @if ($rota['recurso'])
                                        <span class="nf-status nf-status-progress nf-mono">{{ $rota['recurso'] }}</span>
                                    @elseif ($rota['subscribed'])
                                        <span class="nf-text-muted-2">assinatura ativa</span>
                                    @else
                                        <span class="nf-text-muted-2">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</x-layouts.app>
