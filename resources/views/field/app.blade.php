@use('App\Support\Formatters')
@use('App\Support\StatusCatalog')

<x-layouts.app
    title="Aplicativo de Campo"
    subtitle="Instale o NEXUS-FIELD no celular, use o mesmo login e transmita sua rota GPS em tempo real para a empresa."
    :trilha="['Operação' => null, 'Aplicativo de Campo' => null]"
>
    <div class="row g-3">
        <div class="col-12 col-xl-5">
            <x-ui.card title="Instalar no celular (App PWA)"
                subtitle="Acesso direto pela tela inicial do Android ou iPhone com o mesmo e‑mail e senha do sistema.">
                <p class="small nf-text-muted-2 mb-3">
                    Ao instalar o aplicativo no celular cadastrado, o técnico abre suas ordens de serviço, registra
                    chegada/saída e compartilha o trajeto em tempo real sem depender de loja de aplicativos.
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

            <x-ui.card title="Rastreamento GPS em tempo real"
                subtitle="Envia automaticamente sua localização e grava o percurso até o local do atendimento."
                class="mt-3">
                @if ($tecnico === null)
                    <x-ui.state tone="no-results" title="Conta sem ficha de técnico vinculada"
                        text="Para transmitir localização GPS em tempo real pelo celular, vincule esta conta a um técnico em Cadastros › Técnicos." />
                @else
                    <div id="nf-field-tracker"
                        data-url="{{ $rotaCompartilhamento }}"
                        data-token="{{ csrf_token() }}">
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
        </div>
    </div>

    <script>
        (function () {
            let deferredPrompt = null;
            const installBtn = document.getElementById('nf-pwa-install-btn');

            window.addEventListener('beforeinstallprompt', function (event) {
                event.preventDefault();
                deferredPrompt = event;
                if (installBtn) {
                    installBtn.hidden = false;
                }
            });

            if (installBtn) {
                installBtn.addEventListener('click', async function () {
                    if (!deferredPrompt) return;
                    deferredPrompt.prompt();
                    await deferredPrompt.userChoice;
                    deferredPrompt = null;
                    installBtn.hidden = true;
                });
            }

            const tracker = document.getElementById('nf-field-tracker');
            const toggleBtn = document.getElementById('nf-field-gps-toggle');
            const stateEl = document.getElementById('nf-field-gps-state');
            const countEl = document.getElementById('nf-field-gps-count');
            const lastEl = document.getElementById('nf-field-gps-last');
            const ordemEl = document.getElementById('nf-field-ordem');

            if (!tracker || !toggleBtn || !navigator.geolocation) return;

            let watchId = null;
            let lastSent = 0;

            async function sendPosition(coords) {
                const now = Date.now();
                if (now - lastSent < 15000) return;
                lastSent = now;

                try {
                    const body = {
                        latitude: Number(coords.latitude.toFixed(7)),
                        longitude: Number(coords.longitude.toFixed(7)),
                        accuracy: coords.accuracy ? Math.round(coords.accuracy) : null,
                        speed: coords.speed && coords.speed >= 0 ? Number(coords.speed.toFixed(2)) : null,
                        service_order_id: ordemEl && ordemEl.value ? Number(ordemEl.value) : null,
                    };

                    const res = await fetch(tracker.dataset.url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': tracker.dataset.token,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify(body),
                    });

                    if (!res.ok) throw new Error('Falha no envio');

                    if (stateEl) stateEl.textContent = 'Ativo · ±' + (body.accuracy ?? 0) + 'm';
                    if (lastEl) lastEl.textContent = new Date().toLocaleTimeString('pt-BR');
                    if (countEl) countEl.textContent = String((parseInt(countEl.textContent || '0', 10) || 0) + 1);
                } catch {
                    if (stateEl) stateEl.textContent = 'Aguardando sinal...';
                }
            }

            toggleBtn.addEventListener('click', function () {
                if (watchId !== null) {
                    navigator.geolocation.clearWatch(watchId);
                    watchId = null;
                    toggleBtn.setAttribute('aria-pressed', 'false');
                    toggleBtn.textContent = 'Ativar rastreamento GPS ao vivo';
                    if (stateEl) stateEl.textContent = 'Pausado';
                    return;
                }

                if (stateEl) stateEl.textContent = 'Obtendo localização...';
                toggleBtn.setAttribute('aria-pressed', 'true');
                toggleBtn.textContent = 'Pausar rastreamento GPS';

                watchId = navigator.geolocation.watchPosition(
                    (pos) => sendPosition(pos.coords),
                    () => { if (stateEl) stateEl.textContent = 'Permissão de GPS negada'; },
                    { enableHighAccuracy: true, maximumAge: 10000, timeout: 15000 }
                );
            });
        })();
    </script>
</x-layouts.app>
