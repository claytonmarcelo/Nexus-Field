<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <x-site-head
        :title="\App\Support\SiteContent::get('brand_name').' — Gestão de operações em campo'"
        description="Ordens, chamados, agenda técnica, check-in com GPS, estoque e financeiro em uma única plataforma."
        :leve="true"
    />
</head>
<body id="topo">
    <x-skip-links />

    <div class="nf-public">
        <x-public-header />

        <main id="conteudo">
            <section class="nf-hero">
                <div class="container">
                    <div class="row align-items-center gx-4 gy-5">
                        <div class="col-12 col-lg-7">
                            <p class="nf-label">{{ \App\Support\SiteContent::get('hero_label') }}</p>
                            <h1 class="nf-display nf-hero-title">{{ \App\Support\SiteContent::get('hero_title') }}</h1>
                            <p class="nf-hero-text">{{ \App\Support\SiteContent::get('hero_text') }}</p>
                            <p class="nf-hero-text">{{ \App\Support\SiteContent::get('hero_text_2') }}</p>
                            <div class="d-flex flex-wrap gap-2 mt-4">
                                <a class="btn btn-primary btn-lg" href="{{ route('register') }}">
                                    {{ \App\Support\SiteContent::get('hero_cta_primary') }}
                                </a>
                                <a class="btn btn-outline-secondary btn-lg" href="#planos">
                                    {{ \App\Support\SiteContent::get('hero_cta_secondary') }}
                                </a>
                            </div>
                        </div>

                        <div class="col-12 col-lg-5">
                            <div class="nf-brand-stage">
                                <img
                                    class="nf-brand-stage-logo"
                                    src="{{ \App\Support\SiteContent::get('logo_url') ?: asset('img/logo-nexus-480.png') }}"
                                    width="480"
                                    height="422"
                                    alt="{{ \App\Support\SiteContent::get('brand_name') }}"
                                    fetchpriority="high"
                                    decoding="async"
                                />
                                <span class="nf-brand-stage-nivel" aria-hidden="true"></span>
                            </div>

                            <div class="nf-hero-capabilities">
                                <div class="nf-hero-cap-head">
                                    <span class="nf-footer-status-dot" aria-hidden="true"></span>
                                    <span>Módulos integrados na mesma base</span>
                                </div>
                                <div class="nf-hero-cap-grid">
                                    <div class="nf-hero-cap-item">
                                        <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
                                        <div>
                                            <strong>Ordens &amp; Chamados</strong>
                                            <span>Abertura, fila e SLA</span>
                                        </div>
                                    </div>
                                    <div class="nf-hero-cap-item">
                                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                                        <div>
                                            <strong>Agenda &amp; Mapa GPS</strong>
                                            <span>Check-in com raio e rota</span>
                                        </div>
                                    </div>
                                    <div class="nf-hero-cap-item">
                                        <i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i>
                                        <div>
                                            <strong>Estoque &amp; Financeiro</strong>
                                            <span>Saldo, baixa e recebíveis</span>
                                        </div>
                                    </div>
                                    <div class="nf-hero-cap-item">
                                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                                        <div>
                                            <strong>Multi-empresa &amp; 2FA</strong>
                                            <span>Isolamento e auditoria</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if (\App\Support\SiteContent::get('show_steps') === '1')
                        <div class="nf-flow-panel nf-hero-ciclo" id="fluxo">
                            <p class="nf-label">Fluxo ponta a ponta</p>
                            <ol class="nf-flow">
                                @foreach (\App\Support\SiteContent::lines('steps_text') as $passo)
                                    <li>{{ $passo[0] }}</li>
                                @endforeach
                            </ol>
                        </div>
                    @endif

                    @if (\App\Support\SiteContent::get('show_stats') === '1')
                        <div class="row g-3 mt-4">
                            @foreach (\App\Support\SiteContent::lines('stats_text') as $stat)
                                <div class="col-6 col-lg-3">
                                    <article class="card h-100 nf-welcome-scope-card">
                                        <div class="card-body">
                                            <strong class="d-block mb-1">{{ $stat[0] }}</strong>
                                            @isset($stat[1])
                                                <p class="nf-text-muted-2 small mb-0">{{ $stat[1] }}</p>
                                            @endisset
                                        </div>
                                    </article>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>

            @if (\App\Support\SiteContent::get('show_features') === '1')
                @php
                    $iconesModulos = [
                        'fa-solid fa-clipboard-list',
                        'fa-solid fa-headset',
                        'fa-solid fa-calendar-days',
                        'fa-solid fa-location-dot',
                        'fa-solid fa-boxes-stacked',
                        'fa-solid fa-chart-line',
                    ];
                @endphp
                <section class="nf-section nf-section-alt" id="modulos">
                    <div class="container">
                        <header class="nf-section-head">
                            <p class="nf-label">{{ \App\Support\SiteContent::get('presentation_eyebrow') }}</p>
                            <h2 class="nf-display nf-section-title">{{ \App\Support\SiteContent::get('presentation_title') }}</h2>
                            <p class="nf-section-text">{{ \App\Support\SiteContent::get('presentation_subtitle') }} {{ \App\Support\SiteContent::get('presentation_mission') }}</p>
                        </header>

                        <div class="row g-4">
                            @foreach (\App\Support\SiteContent::lines('features_text') as $idx => $feature)
                                @php([$titulo, $texto] = [$feature[0], $feature[1] ?? ''])
                                <div class="col-12 col-md-6 col-xl-4">
                                    <article class="card h-100 nf-welcome-module-card">
                                        <div class="card-body">
                                            <span class="nf-welcome-icon mb-3" aria-hidden="true">
                                                <i class="{{ $iconesModulos[$idx % count($iconesModulos)] }}"></i>
                                            </span>
                                            <h3 class="card-title h5">{{ $titulo }}</h3>
                                            <p class="card-text nf-text-muted-2 mb-0">{{ $texto }}</p>
                                        </div>
                                    </article>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            @if (\App\Support\SiteContent::get('show_pricing') === '1' && isset($planos) && $planos->isNotEmpty())
                <section class="nf-section" id="planos">
                    <div class="container">
                        <header class="nf-section-head">
                            <p class="nf-label">Planos e capacidade</p>
                            <h2 class="nf-display nf-section-title">Escolha o nível certo para a sua equipe</h2>
                            <p class="nf-section-text">
                                Compare limites e recursos. A liberação é automática após a confirmação do pagamento.
                            </p>
                        </header>

                        <x-pricing-table :planos="$planos" modo="vitrine" />
                    </div>
                </section>
            @endif

            @if (\App\Support\SiteContent::get('show_presentation') === '1')
                <section class="nf-section nf-section-alt" id="governanca">
                    <div class="container">
                        <header class="nf-section-head">
                            <p class="nf-label">Governança e proteção</p>
                            <h2 class="nf-display nf-section-title">Regras que acompanham a operação</h2>
                        </header>

                        <div class="row g-4 align-items-stretch">
                            @foreach (\App\Support\SiteContent::lines('presentation_pillars') as $pilar)
                                <div class="col-12 col-lg-6">
                                    <article class="card h-100">
                                        <div class="card-body">
                                            <h3 class="h5 fw-bold mb-2">{{ $pilar[0] }}</h3>
                                            <p class="card-text nf-text-muted-2 mb-0">{{ $pilar[1] ?? '' }}</p>
                                        </div>
                                    </article>
                                </div>
                            @endforeach

                            @foreach (\App\Support\SiteContent::lines('presentation_modules') as $modulo)
                                <div class="col-12 col-lg-4">
                                    <article class="card h-100">
                                        <div class="card-body">
                                            <p class="nf-label mb-2">{{ $modulo[0] }}</p>
                                            <p class="card-text nf-text-muted-2 mb-0">{{ $modulo[1] ?? '' }}</p>
                                        </div>
                                    </article>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            @if (\App\Support\SiteContent::get('show_cta') === '1')
                <section class="nf-section">
                    <div class="container">
                        <div class="nf-welcome-cta text-center">
                            <h2 class="nf-display mb-2">Organize sua operação de campo em uma única base</h2>
                            <p class="nf-section-text mx-auto mb-4">Crie seu acesso, escolha o plano alinhado ao porte da sua equipe e comece a registrar atendimentos, estoque e financeiro com histórico real.</p>
                            <div class="d-flex flex-wrap justify-content-center gap-2">
                                <a class="btn btn-primary btn-lg" href="{{ route('register') }}">{{ \App\Support\SiteContent::get('hero_cta_primary') }}</a>
                                @if (Route::has('login'))
                                    <a class="btn btn-outline-secondary btn-lg" href="{{ route('login') }}">Já tenho conta</a>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>
            @endif
        </main>

        <x-public-footer />
        <a class="nf-back-top" href="#topo" aria-label="Voltar ao topo" title="Voltar ao topo">
            <i class="fa-solid fa-chevron-up" aria-hidden="true"></i>
        </a>
    </div>

    <x-ui.loading-screen />
    <x-flash-messages />
</body>
</html>
