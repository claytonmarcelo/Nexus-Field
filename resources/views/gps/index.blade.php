@php
    $dados = json_encode($tecnicos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $kpisGps = [
        ['label' => 'Técnicos no mapa', 'value' => count($tecnicos), 'hint' => 'Equipes com rota ou sinal recente', 'icon' => 'fa-solid fa-helmet-safety', 'tone' => 'open'],
        ['label' => 'Pontos registrados', 'value' => $totalRotas, 'hint' => 'Coordenadas gravadas no percurso', 'icon' => 'fa-solid fa-map-pin', 'tone' => 'progress'],
        ['label' => 'Atualização ao vivo', 'value' => '15 s', 'hint' => 'Consulta automática em tempo real', 'icon' => 'fa-solid fa-satellite-dish', 'tone' => 'done'],
        ['label' => 'Aplicativo de Campo', 'value' => 'PWA', 'hint' => 'Check-in mobile com GPS integrado', 'icon' => 'fa-solid fa-mobile-screen-button', 'tone' => 'waiting', 'href' => route('field.app')],
    ];
@endphp

<x-layouts.app
    title="Mapa GPS"
    subtitle="Quem está em campo e por onde passou: a posição e a rota lidas do banco desta empresa."
    :trilha="['Operação' => null, 'Mapa GPS' => null]"
    modulo="operacao"
>
    <x-ui.kpi-strip :items="$kpisGps" variant="operational" />
    <div class="nf-gps" data-nf-gps
        data-nf-gps-dados="{{ $dados }}"
        data-nf-gps-url="{{ $rotaCompartilhamento }}"
        data-nf-gps-live="{{ $rotaAoVivo }}"
        data-nf-gps-token="{{ csrf_token() }}"
    >
        <div class="row g-3">
            <div class="col-xl-8">
                <x-ui.card title="Rotas em campo">
                    @if ($tecnicos === [])
                        <x-ui.state tone="empty" title="Nenhuma equipe no mapa"
                            text="Assim que um técnico de campo registrar a chegada numa ordem, a rota dele aparece aqui." />
                    @else
                        <div id="nf-gps-mapa" class="nf-gps-mapa" role="img"
                            aria-label="Mapa das rotas dos técnicos de campo"></div>
                        <p class="nf-gps-legenda mb-0">
                            <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                            Posição informada
                            <i class="fa-solid fa-route" aria-hidden="true"></i>
                            Rota percorrida
                            <span>{{ $totalRotas }} {{ $totalRotas === 1 ? 'ponto registrado' : 'pontos registrados' }}</span>
                        </p>
                    @endif
                </x-ui.card>
            </div>

            <div class="col-xl-4">
                <x-ui.card title="Equipe de campo">
                    <div class="mb-3">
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

                    <ul class="nf-gps-lista">
                        @foreach ($tecnicos as $tecnico)
                            <li>
                                <button type="button" class="nf-gps-pessoa d-flex align-items-center gap-2 text-start" data-nf-gps-foco="{{ $tecnico['id'] }}">
                                    @if (! empty($tecnico['avatar']))
                                        <img class="nf-fr-avatar" src="{{ $tecnico['avatar'] }}" alt="{{ $tecnico['nome'] }}">
                                    @else
                                        <span class="nf-fr-avatar nf-fr-avatar--fallback" aria-hidden="true">{{ mb_strtoupper(mb_substr($tecnico['nome'], 0, 2)) }}</span>
                                    @endif
                                    <span class="min-w-0 flex-grow-1">
                                        <span class="nf-gps-pessoa-nome d-block">{{ $tecnico['nome'] }}</span>
                                        <span class="nf-gps-pessoa-meta d-block">
                                            {{ $tecnico['aparelho'] ?? $tecnico['funcao'] }}
                                            @if (! empty($tecnico['telefone']))
                                                · {{ $tecnico['telefone'] }}
                                            @endif
                                            · {{ count($tecnico['rota']) }} {{ count($tecnico['rota']) === 1 ? 'ponto' : 'pontos' }}
                                            @if (isset($tecnico['bateria']) && $tecnico['bateria'] !== null)
                                                · <i class="fa-solid fa-battery-three-quarters" aria-hidden="true"></i> {{ $tecnico['bateria'] }}%
                                            @endif
                                        </span>
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            </div>
        </div>

        <p class="nf-gps-nota" aria-live="polite" data-nf-gps-status hidden></p>
    </div>
</x-layouts.app>
