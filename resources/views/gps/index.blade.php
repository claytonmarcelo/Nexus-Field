@php
    $dados = json_encode($tecnicos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $resumo = $resumoAlertas ?? ['total_ativos' => count($tecnicos), 'online_agora' => 0, 'com_alerta' => 0, 'desligados_lista' => []];
    $kpisGps = [
        ['label' => 'Equipe monitorada', 'value' => $resumo['total_ativos'], 'hint' => 'Todos os técnicos ativos da empresa', 'icon' => 'fa-solid fa-helmet-safety', 'tone' => 'open'],
        ['label' => 'Online agora', 'value' => $resumo['online_agora'], 'hint' => 'Com sinal GPS nos últimos 30 min', 'icon' => 'fa-solid fa-signal', 'tone' => 'done'],
        ['label' => 'Desligados / alerta', 'value' => $resumo['com_alerta'], 'hint' => 'Celular desligado ou sem sinal recente', 'icon' => 'fa-solid fa-triangle-exclamation', 'tone' => $resumo['com_alerta'] > 0 ? 'canceled' : 'progress'],
        ['label' => 'Pontos registrados', 'value' => $totalRotas, 'hint' => 'Coordenadas gravadas (geofence '.$raioGeofence.' m)', 'icon' => 'fa-solid fa-map-pin', 'tone' => 'waiting', 'href' => route('field.app')],
    ];
@endphp

<x-layouts.app
    title="Mapa GPS"
    subtitle="Monitoramento em tempo real de todos os funcionários em campo, com inspeção anti-furto e alerta de celulares desligados."
    :trilha="['Operação' => null, 'Mapa GPS' => null]"
    modulo="operacao"
>
    <x-ui.kpi-strip :items="$kpisGps" variant="operational" />

    <div class="nf-gps" data-nf-gps
        data-nf-gps-dados="{{ $dados }}"
        data-nf-gps-url="{{ $rotaCompartilhamento }}"
        data-nf-gps-live="{{ $rotaAoVivo }}"
        data-nf-gps-msg-url="{{ $rotaMensagem ?? route('field.messages.store') }}"
        data-nf-gps-token="{{ csrf_token() }}"
    >
        {{-- Painel de Alerta Administrativo (Prevenção Anti-Furto) --}}
        <section class="nf-gps-alert-panel mb-3" id="nf-gps-alert-panel" @if(empty($resumo['desligados_lista'])) hidden @endif aria-live="polite">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="nf-gps-alert-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>
                    <div>
                        <strong class="d-block">Alerta de Prevenção: Celulares desligados ou sem sinal recente (<span id="nf-gps-alert-count">{{ $resumo['com_alerta'] }}</span>)</strong>
                        <small class="nf-text-muted-2">Ligue diretamente para confirmar o local do colaborador e prevenir furtos ou extravios.</small>
                    </div>
                </div>
            </div>
            <div class="nf-gps-alert-grid" id="nf-gps-alert-grid">
                @foreach ($resumo['desligados_lista'] as $alerta)
                    <div class="nf-gps-alert-card">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            @if (! empty($alerta['avatar']))
                                <img class="nf-fr-avatar" src="{{ $alerta['avatar'] }}" alt="{{ $alerta['nome'] }}">
                            @else
                                <span class="nf-fr-avatar nf-fr-avatar--fallback" aria-hidden="true">{{ mb_strtoupper(mb_substr($alerta['nome'], 0, 2)) }}</span>
                            @endif
                            <div class="min-w-0">
                                <strong class="d-block text-truncate">{{ $alerta['nome'] }}</strong>
                                <span class="small text-danger d-block">{{ $alerta['alerta_motivo'] }}</span>
                                <span class="small nf-text-muted-2 d-block">
                                    {{ $alerta['aparelho'] ?: 'Aparelho N/D' }}
                                    @if (isset($alerta['bateria']) && $alerta['bateria'] !== null)
                                        · Bateria {{ $alerta['bateria'] }}%
                                    @endif
                                </span>
                            </div>
                        </div>
                        <div class="d-flex gap-1 flex-wrap mt-2">
                            @if (! empty($alerta['telefone_digitos']))
                                <a class="btn btn-sm btn-danger rounded-pill flex-fill" href="tel:{{ $alerta['telefone_digitos'] }}">
                                    <i class="fa-solid fa-phone me-1" aria-hidden="true"></i>Ligar {{ $alerta['telefone'] }}
                                </a>
                            @else
                                <span class="small nf-text-muted-2 align-self-center">Sem telefone cadastrado</span>
                            @endif
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-gps-foco="{{ $alerta['id'] }}">
                                Ver dados
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="row g-3">
            <div class="col-xl-8">
                <x-ui.card title="Mapa em tempo real (Todos os funcionários)" subtitle="Atualização automática a cada 15 segundos com trilha completa e desvios.">
                    <x-slot:tools>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Camada do mapa">
                            <button type="button" class="btn btn-primary" data-nf-gps-layer="satellite" aria-pressed="true">Satélite</button>
                            <button type="button" class="btn btn-outline-secondary" data-nf-gps-layer="street" aria-pressed="false">Ruas</button>
                        </div>
                    </x-slot:tools>

                    @if ($tecnicos === [])
                        <x-ui.state tone="empty" title="Nenhuma equipe cadastrada"
                            text="Cadastre os funcionários em Técnicos para monitorar posição, bateria e rotas aqui." />
                    @else
                        <div id="nf-gps-mapa" class="nf-gps-mapa" role="img"
                            aria-label="Mapa das rotas dos técnicos de campo"></div>
                        <p class="nf-gps-legenda mb-0">
                            <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                            Posição em tempo real
                            <i class="fa-solid fa-route" aria-hidden="true"></i>
                            Rota / desvios percorridos
                            <span id="nf-gps-total-pontos">{{ $totalRotas }} {{ $totalRotas === 1 ? 'ponto registrado' : 'pontos registrados' }}</span>
                        </p>
                    @endif
                </x-ui.card>

                {{-- Painel Técnico de Inspeção do Funcionário Selecionado --}}
                <x-ui.card title="Inspeção imediata do funcionário" subtitle="Clique no nome de qualquer colaborador ao lado ou no mapa para ver posição, telefone e enviar solicitação." class="mt-3" id="nf-gps-inspector-card">
                    <div id="nf-gps-inspector">
                        <p class="small nf-text-muted-2 mb-0">Selecione um funcionário na lista para exibir dados completos, ligar diretamente para o celular ou enviar uma mensagem de verificação.</p>
                    </div>
                </x-ui.card>
            </div>

            <div class="col-xl-4">
                <x-ui.card title="Equipe de campo ({{ count($tecnicos) }})">
                    <div class="mb-3 d-grid gap-2">
                        <x-ui.button :href="route('field.app')" variant="soft-primary" size="sm" icon="fa-solid fa-mobile-screen-button">
                            Abrir Aplicativo de Campo (PWA)
                        </x-ui.button>
                    </div>

                    @if ($comPartilhar)
                        <div class="nf-gps-compartilhar">
                            <x-ui.button type="button" variant="ghost" size="sm" icon="fa-solid fa-location-dot"
                                data-nf-gps-compartilhar>
                                Compartilhar minha localização
                            </x-ui.button>
                            <p class="nf-gps-aviso mb-0">
                                O navegador pede permissão antes de qualquer leitura. Você pode parar o
                                compartilhamento a qualquer momento.
                            </p>
                        </div>
                    @endif

                    <ul class="nf-gps-lista" id="nf-gps-lista">
                        @foreach ($tecnicos as $tecnico)
                            <li>
                                <div class="nf-gps-pessoa-wrap{{ ! empty($tecnico['celular_desligado']) ? ' is-alert' : '' }}">
                                    <button type="button" class="nf-gps-pessoa d-flex align-items-center gap-2 text-start" data-nf-gps-foco="{{ $tecnico['id'] }}">
                                        @if (! empty($tecnico['avatar']))
                                            <img class="nf-fr-avatar" src="{{ $tecnico['avatar'] }}" alt="{{ $tecnico['nome'] }}">
                                        @else
                                            <span class="nf-fr-avatar nf-fr-avatar--fallback" aria-hidden="true">{{ mb_strtoupper(mb_substr($tecnico['nome'], 0, 2)) }}</span>
                                        @endif
                                        <span class="min-w-0 flex-grow-1">
                                            <span class="d-flex justify-content-between align-items-center gap-1">
                                                <span class="nf-gps-pessoa-nome text-truncate">{{ $tecnico['nome'] }}</span>
                                                <span class="nf-gps-state-pill {{ ! empty($tecnico['celular_desligado']) ? 'is-offline' : 'is-online' }}">
                                                    {{ ! empty($tecnico['celular_desligado']) ? 'Alerta' : 'Online' }}
                                                </span>
                                            </span>
                                            <span class="nf-gps-pessoa-meta d-block text-truncate">
                                                {{ $tecnico['aparelho'] ?? $tecnico['funcao'] }}
                                                @if (! empty($tecnico['telefone']))
                                                    · {{ $tecnico['telefone'] }}
                                                @endif
                                            </span>
                                            <span class="nf-gps-pessoa-meta d-block">
                                                {{ count($tecnico['rota']) }} {{ count($tecnico['rota']) === 1 ? 'ponto' : 'pontos' }}
                                                @if (isset($tecnico['bateria']) && $tecnico['bateria'] !== null)
                                                    · <i class="fa-solid fa-battery-three-quarters" aria-hidden="true"></i> {{ $tecnico['bateria'] }}%
                                                @endif
                                                @if (! empty($tecnico['alerta_motivo']))
                                                    · <span class="text-danger">{{ $tecnico['alerta_motivo'] }}</span>
                                                @endif
                                            </span>
                                        </span>
                                    </button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            </div>
        </div>

        <p class="nf-gps-nota" aria-live="polite" data-nf-gps-status hidden></p>
    </div>
</x-layouts.app>
