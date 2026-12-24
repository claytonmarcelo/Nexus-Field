@php
    $dados = json_encode($tecnicos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $resumo = $resumoAlertas ?? ['total_ativos' => count($tecnicos), 'online_agora' => 0, 'com_alerta' => 0, 'desligados_lista' => []];
    $garantia = $garantiaMensal ?? ['mes' => now()->format('Y-m'), 'mes_label' => now()->format('m/Y'), 'meses_disponiveis' => [], 'total' => 0, 'pendentes' => 0, 'justificados' => 0, 'taxa_resposta' => 100, 'registros' => []];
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
        data-nf-gps-monthly-url="{{ $rotaAlertasMensais ?? route('gps.monthly-alerts') }}"
        data-nf-geo-search-url="{{ $rotaGeoBuscar ?? route('gps.geo.search') }}"
        data-nf-geo-reverse-url="{{ $rotaGeoReverso ?? route('gps.geo.reverse') }}"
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
                <x-ui.card title="Mapa em tempo real — Brasil (Ruas, Vielas, Becos &amp; Comunidades)" subtitle="Clique em qualquer ponto ou pesquise um endereço real (RJ, estados vizinhos e todo o Brasil). Atualização automática a cada 15 segundos.">
                    <div class="nf-map-fullscreen-host"
                        data-nf-gps-map-host
                        data-nf-geo-search-url="{{ $rotaGeoBuscar ?? route('gps.geo.search') }}"
                        data-nf-geo-reverse-url="{{ $rotaGeoReverso ?? route('gps.geo.reverse') }}"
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
                            <div class="btn-group btn-group-sm nf-map-layer-group" role="group" aria-label="Camada do mapa">
                                <button type="button" class="btn btn-primary" data-nf-map-layer="hybrid" aria-pressed="true">Híbrido</button>
                                <button type="button" class="btn btn-outline-secondary" data-nf-map-layer="streets" aria-pressed="false">Ruas &amp; Vielas</button>
                                <button type="button" class="btn btn-outline-secondary" data-nf-map-layer="satellite" aria-pressed="false">Satélite</button>
                                <button type="button" class="btn btn-outline-secondary" data-nf-map-layer="clean" aria-pressed="false">Mapa Limpo</button>
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-map-locate title="Minha localização GPS">
                                    <i class="fa-solid fa-crosshairs me-1" aria-hidden="true"></i><span>Minha posição</span>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-map-fit title="Enquadrar equipe">
                                    <i class="fa-solid fa-users-viewfinder me-1" aria-hidden="true"></i><span>Equipe</span>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-map-wheel aria-pressed="false" title="Ativar zoom com roda do mouse">
                                    <i class="fa-solid fa-computer-mouse" aria-hidden="true"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-map-fullscreen aria-pressed="false">
                                    <i class="fa-solid fa-expand me-1" aria-hidden="true"></i><span>Tela cheia</span>
                                </button>
                            </div>
                        </div>

                        <div id="nf-gps-mapa" class="nf-gps-mapa" role="application"
                            aria-label="Mapa em tempo real das rotas dos técnicos e vias detalhadas do Brasil"></div>
                        <div class="nf-map-hud" data-nf-map-hud hidden aria-live="polite"></div>
                    </div>

                    <p class="nf-gps-legenda mb-0 mt-2">
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                        Posição em tempo real
                        <i class="fa-solid fa-route" aria-hidden="true"></i>
                        Rota / desvios percorridos
                        <i class="fa-solid fa-hand-pointer" aria-hidden="true"></i>
                        Clique no mapa para inspecionar rua, viela, beco ou comunidade
                        <span id="nf-gps-total-pontos">{{ $totalRotas }} {{ $totalRotas === 1 ? 'ponto registrado' : 'pontos registrados' }}</span>
                    </p>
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
                        @forelse ($tecnicos as $tecnico)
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
                        @empty
                            <li class="py-2">
                                <x-ui.state tone="empty" title="Nenhuma equipe cadastrada"
                                    text="Cadastre os funcionários em Técnicos para monitorar posição, bateria e rotas ao lado do mapa em tempo real." />
                            </li>
                        @endforelse
                    </ul>
                </x-ui.card>
            </div>
        </div>

        <section class="mt-4" id="garantia-mensal" aria-labelledby="nf-gps-garantia-title">
            <x-ui.card title="Garantia Mensal de Monitoramento (Fora de Rota + Bateria ≤ {{ $limiteBateriaAlerta ?? 30 }}%)"
                subtitle="Registro auditável mantido o mês inteiro comprovando avisos enviados (modal, som/toque, vibração) e justificativas dos funcionários externos.">
                <x-slot:tools>
                    <div class="d-flex align-items-center gap-2">
                        <label class="visually-hidden" for="nf-gps-mes-select">Mês de referência</label>
                        <select class="form-select form-select-sm" id="nf-gps-mes-select">
                            @foreach ($garantia['meses_disponiveis'] as $opcaoMes)
                                <option value="{{ $opcaoMes['valor'] }}" @selected($opcaoMes['valor'] === $garantia['mes'])>
                                    {{ $opcaoMes['rotulo'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </x-slot:tools>

                <div class="nf-fr-monthly-summary mb-3">
                    <div class="nf-fr-summary-tile">
                        <span class="small nf-text-muted-2">Avisos no mês</span>
                        <strong id="nf-gm-total">{{ $garantia['total'] }}</strong>
                    </div>
                    <div class="nf-fr-summary-tile is-danger">
                        <span class="small nf-text-muted-2">Aguardando justificativa</span>
                        <strong id="nf-gm-pendentes">{{ $garantia['pendentes'] }}</strong>
                    </div>
                    <div class="nf-fr-summary-tile is-success">
                        <span class="small nf-text-muted-2">Justificados</span>
                        <strong id="nf-gm-justificados">{{ $garantia['justificados'] }}</strong>
                    </div>
                    <div class="nf-fr-summary-tile">
                        <span class="small nf-text-muted-2">Taxa de ciência / resposta</span>
                        <strong id="nf-gm-taxa">{{ $garantia['taxa_resposta'] }}%</strong>
                    </div>
                </div>

                <div class="table-responsive" id="nf-gm-table-wrap">
                    <table class="table table-sm align-middle mb-0 nf-table nf-table-cards" id="nf-gm-table">
                        <thead>
                            <tr>
                                <th>Protocolo / Data</th>
                                <th>Funcionário</th>
                                <th>Bateria / Desvio</th>
                                <th>Aviso enviado &amp; Canais</th>
                                <th>Justificativa / Recarga</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="nf-gm-tbody">
                            @forelse ($garantia['registros'] as $alerta)
                                <tr>
                                    <td>
                                        <span class="nf-mono fw-bold d-block">{{ $alerta['protocol'] }}</span>
                                        <small class="nf-text-muted-2 nf-mono">{{ $alerta['triggered_at'] ? \App\Support\Formatters::dateTime($alerta['triggered_at']) : '—' }}</small>
                                    </td>
                                    <td>
                                        <strong class="d-block">{{ $alerta['technician_name'] }}</strong>
                                        @if (! empty($alerta['technician_phone_digits']))
                                            <a class="small text-primary text-decoration-none" href="tel:{{ $alerta['technician_phone_digits'] }}">
                                                <i class="fa-solid fa-phone me-1" aria-hidden="true"></i>{{ $alerta['technician_phone'] }}
                                            </a>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="nf-fr-battery is-low">{{ $alerta['battery_level'] }}%</span>
                                        <div class="small nf-mono nf-text-muted-2 mt-1">{{ number_format((float) $alerta['distance_meters'], 0, ',', '.') }} m</div>
                                    </td>
                                    <td>
                                        <div class="small mb-1">{{ $alerta['custom_message'] }}</div>
                                        <div class="d-flex flex-wrap gap-1">
                                            @if (! empty($alerta['modal_displayed_at']))
                                                <span class="nf-fr-channel-chip is-confirmed">Modal exibido</span>
                                            @else
                                                <span class="nf-fr-channel-chip">Aguardando abertura</span>
                                            @endif
                                            @foreach ($alerta['alert_channel_labels'] ?? [] as $canal)
                                                <span class="nf-fr-channel-chip">{{ $canal }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td>
                                        @if (! empty($alerta['justification']))
                                            <div class="small">{{ $alerta['justification'] }}</div>
                                            <small class="{{ ! empty($alerta['charger_confirmed']) ? 'text-success' : 'nf-text-muted-2' }}">
                                                {{ ! empty($alerta['charger_confirmed']) ? 'Carregador confirmado' : 'Recarga não confirmada' }}
                                            </small>
                                        @else
                                            <span class="small nf-text-muted-2">Aguardando resposta</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="nf-status {{ $alerta['status'] === 'justified' ? 'nf-status-done' : 'nf-status-canceled' }}">
                                            {{ $alerta['status_label'] }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center nf-text-muted-2 py-3">
                                        Nenhum aviso de saída de rota com bateria baixa registrado em {{ $garantia['mes_label'] }}.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
        </section>

        <p class="nf-gps-nota" aria-live="polite" data-nf-gps-status hidden></p>
    </div>
</x-layouts.app>
