@use('App\Support\Formatters')
@use('App\Support\StatusCatalog')

@php
    $paradasJson = json_encode($paradas ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $alertasPendentesJson = json_encode($alertasPendentes ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $alertaConfigJson = json_encode($alertaConfig ?? ['limite_bateria' => 30, 'tolerancia_metros' => 250, 'toque' => 'sirene'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $garantia = $garantiaMensal ?? ['mes' => now()->format('Y-m'), 'mes_label' => now()->format('m/Y'), 'total' => 0, 'pendentes' => 0, 'justificados' => 0, 'registros' => []];
@endphp

<x-layouts.app
    title="Aplicativo de Campo"
    subtitle="Instale o NEXUS-FIELD no celular, use o mesmo login e transmita sua rota GPS em tempo real para a empresa."
    :trilha="['Operação' => null, 'Aplicativo de Campo' => null]"
>
    @php
        $nfCampoMarca = \App\Support\SiteContent::get('brand_name');
        $nfCampoLogo = \App\Support\SiteContent::get('logo_url') ?: asset('img/logo-nexus-480.png');
        $nfCampoRoleBadge = \App\Support\Navigation::roleBadge($usuario);
    @endphp

    <div class="nf-field-app-hero">
        <div class="nf-field-app-brand">
            <img class="nf-field-app-logo" src="{{ $nfCampoLogo }}" alt="{{ $nfCampoMarca }}" decoding="async">
            <div class="nf-field-app-brand-copy">
                <strong>{{ $nfCampoMarca }} Campo</strong>
                <span>{{ $tecnico?->name ?? $usuario->name }}</span>
            </div>
        </div>
        <span class="nf-status nf-status-done">{{ $nfCampoRoleBadge }}</span>
    </div>

    <div class="row g-4"
        data-nf-field-app
        data-nf-company-id="{{ $companyId ?? '' }}"
        data-nf-token="{{ csrf_token() }}"
        data-nf-tech-name="{{ $tecnico?->name ?? $usuario->name }}"
        data-nf-location-url="{{ $rotaCompartilhamento }}"
        data-nf-sync-url="{{ $rotaSincronizar ?? route('gps.sync') }}"
        data-nf-message-url="{{ $rotaMensagem ?? route('field.messages.store') }}"
        data-nf-alerts-base="{{ $rotaAlertaBase ?? url('campo/alertas') }}"
        data-nf-pending-alerts="{{ $alertasPendentesJson }}"
        data-nf-alert-config="{{ $alertaConfigJson }}"
        data-nf-evidence-base="{{ $rotaEvidenciaBase ?? url('campo/ordens') }}"
        data-nf-live-url="{{ $rotaAoVivo ?? route('gps.live') }}"
        data-nf-geofence-radius="{{ $raioGeofence ?? 50 }}"
        data-nf-stops="{{ $paradasJson }}"
    >
        <div class="col-12 col-xl-5">
            <x-ui.card title="Instalar no celular (App PWA)"
                subtitle="Acesso direto pela tela inicial do Android ou iPhone com o mesmo e‑mail e senha do sistema.">
                <p class="small nf-text-muted-2 mb-3">
                    Ao instalar o aplicativo no celular cadastrado, o técnico abre suas ordens de serviço, registra
                    comprovações fotográficas exclusivas pela câmera e compartilha o trajeto em tempo real com buffer offline automático.
                </p>

                <div class="d-grid gap-2 mb-3">
                    <x-ui.button type="button" variant="primary" icon="fa-solid fa-download" id="nf-pwa-install-btn" hidden>
                        Baixar e instalar aplicativo no celular
                    </x-ui.button>
                </div>

                <div class="small nf-text-muted-2" id="nf-pwa-install-guide">
                    <p class="fw-semibold mb-1">Como instalar no celular:</p>
                    <ul class="mb-0 ps-3">
                        <li><strong>Android (Chrome/Edge):</strong> toque no menu do navegador (⋮) e selecione <em>Instalar aplicativo</em> ou <em>Adicionar à tela inicial</em>.</li>
                        <li><strong>iPhone (Safari):</strong> toque no botão <em>Compartilhar</em> e escolha <em>Adicionar à Tela de Início</em>.</li>
                    </ul>
                </div>
            </x-ui.card>

            <x-ui.card title="Rastreamento GPS &amp; Buffer Offline"
                subtitle="Envia automaticamente coordenadas, bateria e desvios; armazena localmente se ficar sem sinal."
                class="mt-4">
                @if ($tecnico === null)
                    <x-ui.state tone="no-results" title="Conta sem ficha de técnico vinculada"
                        text="Para transmitir localização GPS em tempo real pelo celular, vincule esta conta a um técnico em Cadastros › Técnicos." />
                @else
                    <div id="nf-field-tracker">
                        <div class="mb-3">
                            <label for="nf-field-ordem" class="form-label">Ordem de serviço em deslocamento (opcional)</label>
                            <select id="nf-field-ordem" class="form-select">
                                <option value="">Deslocamento geral / sem ordem selecionada</option>
                                @foreach ($ordens as $ordem)
                                    <option value="{{ $ordem->id }}">
                                        {{ $ordem->number }} — {{ $ordem->client?->name ?? $ordem->title }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="d-grid gap-2 mb-3">
                            <x-ui.button type="button" variant="primary" icon="fa-solid fa-satellite-dish"
                                id="nf-field-gps-toggle" aria-pressed="false">
                                Ativar rastreamento GPS ao vivo
                            </x-ui.button>
                        </div>

                        <ul class="nf-fact-list mb-0">
                            <li>
                                <span>Status do GPS</span>
                                <strong class="nf-mono small" id="nf-field-gps-state">Inativo</strong>
                            </li>
                            <li>
                                <span>Raio de geofencing (Haversine)</span>
                                <strong class="nf-mono small">{{ $raioGeofence ?? 50 }} m</strong>
                            </li>
                            <li>
                                <span>Bateria do aparelho</span>
                                <strong class="nf-mono small" id="nf-field-battery">Lendo…</strong>
                            </li>
                            <li>
                                <span>Buffer offline</span>
                                <strong class="nf-mono small" id="nf-field-offline-queue">Sincronizado</strong>
                            </li>
                            <li>
                                <span>Pontos enviados hoje</span>
                                <strong class="nf-mono" id="nf-field-gps-count">{{ $pontosHoje }}</strong>
                            </li>
                            <li>
                                <span>Última atualização</span>
                                <strong class="nf-mono small" id="nf-field-gps-last">
                                    {{ $tecnico->last_location_at ? Formatters::dateTime($tecnico->last_location_at) : '—' }}
                                </strong>
                            </li>
                        </ul>
                    </div>
                @endif
            </x-ui.card>
        </div>

        <div class="col-12 col-xl-7">
            @if ($tecnico !== null)
                <x-ui.card title="Sequência de rota &amp; comprovação (Geofence {{ $raioGeofence ?? 50 }} m)"
                    subtitle="A próxima parada só libera após finalizar a anterior com 2 fotos pela câmera integrada (galeria bloqueada)."
                    class="mb-4">
                    <div class="d-grid gap-2" id="nf-field-stops-list"></div>
                </x-ui.card>
            @endif

            <x-ui.card title="Ordens em aberto para atendimento ({{ $ordens->count() }})"
                subtitle="Toque na ordem para ver endereço, itens e registrar chegada (check‑in) ou saída.">
                @if ($ordens->isEmpty())
                    <x-ui.state tone="empty" title="Nenhuma ordem atribuída no momento"
                        text="Assim que o escritório atribuir uma ordem de serviço para sua equipe, ela aparecerá aqui pronta para atendimento em campo." />
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Ordem</th>
                                    <th>Cliente / Serviço</th>
                                    <th>Status</th>
                                    <th>Agendamento</th>
                                    <th class="text-end">Ação</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ordens as $ordem)
                                    <tr>
                                        <td class="nf-mono small fw-semibold">{{ $ordem->number }}</td>
                                        <td>
                                            <div class="fw-semibold">{{ $ordem->client?->name ?? 'Cliente' }}</div>
                                            <div class="small nf-text-muted-2">{{ $ordem->title }}</div>
                                        </td>
                                        <td>
                                            <span class="{{ StatusCatalog::badge('order', $ordem->status) }}">
                                                {{ StatusCatalog::label('order', $ordem->status) }}
                                            </span>
                                        </td>
                                        <td class="nf-mono small">
                                            {{ $ordem->scheduled_starts_at ? Formatters::dateTime($ordem->scheduled_starts_at) : '—' }}
                                        </td>
                                        <td class="text-end">
                                            <x-ui.button variant="soft-primary" size="sm" :href="route('orders.show', $ordem)"
                                                icon="fa-solid fa-arrow-right">
                                                Abrir
                                            </x-ui.button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <x-slot:tools>
                    <a class="nf-text-muted-2" href="{{ route('gps.index') }}">Ver mapa ao vivo</a>
                </x-slot:tools>
            </x-ui.card>

            <x-ui.card title="Comunicação com a Central &amp; Ocorrências"
                subtitle="Envie relatos e receba alertas de verificação da empresa. Se estiver sem sinal, salvamos localmente e enviamos ao reconectar."
                class="mt-4">
                <form id="nf-field-msg-form" class="mb-3">
                    <div class="row g-2 mb-2">
                        <div class="col-12 col-sm-5">
                            <label class="form-label small" for="nf-field-msg-order">Ordem relacionada (opcional)</label>
                            <select class="form-select form-select-sm" id="nf-field-msg-order">
                                <option value="">Geral / sem ordem específica</option>
                                @foreach ($ordens as $ordem)
                                    <option value="{{ $ordem->id }}">{{ $ordem->number }} — {{ $ordem->client?->name ?? $ordem->title }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-sm-7">
                            <label class="form-label small" for="nf-field-msg-text">Mensagem / relato operacional *</label>
                            <input type="text" class="form-control form-control-sm" id="nf-field-msg-text" maxlength="1000" required
                                placeholder="Ex.: Cheguei no cliente, portão fechado, aguardando liberação.">
                        </div>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span class="small nf-text-muted-2" id="nf-field-msg-feedback" role="status" aria-live="polite">
                            As coordenadas GPS e a bateria são anexadas automaticamente.
                        </span>
                        <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3">
                            <i class="fa-solid fa-paper-plane me-1" aria-hidden="true"></i>Enviar para a Central
                        </button>
                    </div>
                </form>

                <div id="nf-field-msg-list" class="d-grid gap-2">
                    @forelse ($mensagensRecentes ?? collect() as $msg)
                        <article class="nf-fr-stop">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                <strong class="small">{{ $msg->title }}</strong>
                                <span class="nf-status {{ $msg->type === 'central_alert' ? 'nf-status-canceled' : 'nf-status-done' }}">
                                    {{ $msg->type === 'central_alert' ? 'Alerta da Central' : 'Salvo' }}
                                </span>
                            </div>
                            <p class="small mb-1">{{ $msg->body }}</p>
                            <small class="nf-text-muted-2 nf-mono">{{ Formatters::dateTime($msg->created_at) }}</small>
                        </article>
                    @empty
                        <p class="small nf-text-muted-2 mb-0">Nenhuma mensagem registrada ainda.</p>
                    @endforelse
                </div>
            </x-ui.card>

            <x-ui.card title="Monitoramento Rigoroso &amp; Garantia Mensal ({{ $garantia['mes_label'] }})"
                subtitle="Avisos de saída de rota com bateria ≤ {{ $alertaConfig['limite_bateria'] ?? 30 }}% ficam gravados o mês inteiro como garantia sua e da empresa."
                class="mt-4" id="monitoramento-mensal">
                <div class="nf-fr-alert-rules mb-3">
                    <span class="nf-gps-state-pill is-offline">Bateria ≤ {{ $alertaConfig['limite_bateria'] ?? 30 }}%</span>
                    <span class="nf-fr-rule-pill">Fora de rota &gt; {{ $alertaConfig['tolerancia_metros'] ?? 250 }} m</span>
                    <span class="nf-fr-rule-pill">Registros no mês: <strong id="nf-field-alert-total">{{ $garantia['total'] }}</strong></span>
                </div>

                <div class="row g-2 align-items-end mb-3">
                    <div class="col-12 col-sm-7">
                        <label class="form-label small fw-semibold" for="nf-field-alert-mode">Preferência de aviso neste aparelho</label>
                        <select class="form-select form-select-sm" id="nf-field-alert-mode">
                            <option value="sound_vibrate">Som + Vibração (padrão)</option>
                            <option value="custom_vibrate">Toque personalizado da empresa + Vibração</option>
                            <option value="vibrate_only">Somente vibração</option>
                            <option value="visual_only">Somente modal visual</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-5 d-grid">
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" id="nf-field-alert-test">
                            <i class="fa-solid fa-bell me-1" aria-hidden="true"></i>Testar som e vibração
                        </button>
                    </div>
                </div>
                <p class="small nf-text-muted-2 mb-3" id="nf-field-alert-test-status" role="status" aria-live="polite">
                    Toque em “Testar som e vibração” no início do turno para autorizar o áudio neste celular.
                </p>

                <div id="nf-field-monthly-alerts" class="d-grid gap-2">
                    @forelse ($garantia['registros'] as $item)
                        <article class="nf-fr-alert-item{{ $item['status'] === 'pending' ? ' is-pending' : '' }}" data-nf-alert-id="{{ $item['id'] }}">
                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-1">
                                <div>
                                    <span class="nf-mono small fw-bold">{{ $item['protocol'] }}</span>
                                    <span class="small nf-text-muted-2 ms-1">{{ $item['triggered_at'] ? Formatters::dateTime($item['triggered_at']) : '' }}</span>
                                </div>
                                <span class="nf-status {{ $item['status'] === 'justified' ? 'nf-status-done' : 'nf-status-canceled' }}">
                                    {{ $item['status_label'] }}
                                </span>
                            </div>
                            <p class="small mb-1">{{ $item['custom_message'] }}</p>
                            <div class="small nf-text-muted-2 d-flex flex-wrap gap-2 mb-1">
                                <span><i class="fa-solid fa-battery-quarter me-1" aria-hidden="true"></i>Bateria: <strong>{{ $item['battery_level'] }}%</strong></span>
                                <span><i class="fa-solid fa-route me-1" aria-hidden="true"></i>Desvio: <strong>{{ number_format((float) $item['distance_meters'], 0, ',', '.') }} m</strong></span>
                                @if (! empty($item['alert_channel_labels']))
                                    <span>Canais: {{ implode(', ', $item['alert_channel_labels']) }}</span>
                                @endif
                            </div>
                            @if ($item['status'] === 'justified' && ! empty($item['justification']))
                                <div class="nf-fr-justification-box small">
                                    <strong>Motivo informado:</strong> {{ $item['justification'] }}
                                    @if (! empty($item['charger_confirmed']))
                                        <span class="d-block text-success mt-1"><i class="fa-solid fa-bolt me-1" aria-hidden="true"></i>Carregador confirmado</span>
                                    @endif
                                </div>
                            @elseif ($item['status'] === 'pending')
                                <div class="d-flex justify-content-end mt-2">
                                    <button type="button" class="btn btn-sm btn-danger rounded-pill"
                                        data-nf-open-route-alert="{{ $item['id'] }}"
                                        data-nf-route-alert-json="{{ json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
                                        <i class="fa-solid fa-comment-dots me-1" aria-hidden="true"></i>Responder justificativa
                                    </button>
                                </div>
                            @endif
                        </article>
                    @empty
                        <p class="small nf-text-muted-2 mb-0">Nenhum alerta de saída de rota com bateria baixa registrado neste mês.</p>
                    @endforelse
                </div>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
