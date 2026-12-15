@use('App\Support\Formatters')

<x-layouts.app
    title="Segurança & Proteção"
    subtitle="Centro de blindagem do NEXUS-FIELD: controles ativos contra invasão, força bruta, vazamento de dados e abuso."
    :trilha="['Plataforma' => route('platform.plans.index'), 'Segurança & Proteção' => null]"
>
    <div class="nf-list-head">
        <p class="nf-list-head-titulo">
            <span class="nf-status nf-status-done">Blindagem ativa</span>
            <span class="nf-status nf-status-open ms-2">AES‑256‑GCM</span>
            <span class="nf-status nf-status-progress ms-2">Auditoria append‑only</span>
        </p>

        <div class="nf-list-acoes">
            <x-ui.button variant="ghost" size="sm" :href="route('platform.routes.index')" icon="fa-solid fa-diagram-project">
                Mapa de rotas
            </x-ui.button>
            <x-ui.button variant="ghost" size="sm" :href="route('platform.status.index')" icon="fa-solid fa-heart-pulse">
                Status do sistema
            </x-ui.button>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <x-ui.card title="Defesas ativas da aplicação" subtitle="Verificadas em tempo real na configuração carregada.">
                <ul class="nf-fact-list mb-0">
                    @foreach ($defesas as $defesa)
                        <li>
                            <span>{{ $defesa['nome'] }}</span>
                            <strong class="nf-mono small">{{ $defesa['estado'] }}</strong>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        </div>

        <div class="col-12 col-xl-6">
            <x-ui.card title="Últimos registros de auditoria" subtitle="Trilha imutável (append‑only) com mascaramento de PII.">
                @if ($auditorias->isEmpty())
                    <x-ui.state tone="empty" title="Nenhum evento recente"
                        text="As ações administrativas, alterações de senha, 2FA e configurações aparecem registradas aqui." />
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Quando</th>
                                    <th>Usuário</th>
                                    <th>Ação</th>
                                    <th>IP</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($auditorias as $ato)
                                    <tr>
                                        <td class="nf-mono small">{{ Formatters::dateTime($ato->created_at) }}</td>
                                        <td>{{ $ato->user_name }}</td>
                                        <td>{{ $ato->action }}</td>
                                        <td class="nf-mono small">{{ $ato->ip_address ?? '—' }}</td>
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
