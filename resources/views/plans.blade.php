<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <x-site-head
        :title="'Planos — '.\App\Support\SiteContent::get('brand_name')"
        description="Compare limites de usuários, técnicos, clientes e módulos liberados por plano no NEXUS-FIELD."
        :leve="true"
    />
</head>
<body id="topo">
    <x-skip-links />

    <div class="nf-public">
        <x-public-header />

        <main id="conteudo">
            <section class="nf-section">
                <div class="container">
                    <header class="nf-section-head">
                        <p class="nf-label">{{ \App\Support\SiteContent::get('plans_label') }}</p>
                        <h1 class="nf-display nf-section-title">{{ \App\Support\SiteContent::get('plans_title') }}</h1>
                        <p class="nf-section-text">{{ \App\Support\SiteContent::get('plans_text') }}</p>
                    </header>

                    @if ($planos->isEmpty())
                        <x-ui.state
                            tone="empty"
                            title="Nenhum plano ativo cadastrado"
                            text="Os planos são gerenciados diretamente no painel administrativo."
                        />
                    @else
                        <x-pricing-table
                            :planos="$planos"
                            :plano-atual-id="$planoAtualId"
                            modo="publico"
                        />
                    @endif
                </div>
            </section>

            <section class="nf-section nf-section-alt" style="--nf-primary:{{ \App\Support\SiteContent::get('plans_theme_color') }}">
                <div class="container">
                    <header class="nf-section-head">
                        <p class="nf-label">{{ \App\Support\SiteContent::get('plans_annual_label') }}</p>
                        <h2 class="nf-display nf-section-title">Comparativo rápido</h2>
                    </header>

                    <div class="nf-plans-compare mb-5">
                        @foreach (\App\Support\SiteContent::lines('plans_comparison_text') as $linha)
                            <article class="card h-100">
                                <div class="card-body">
                                    <strong class="d-block mb-1">{{ $linha[0] }}</strong>
                                    @isset($linha[1])
                                        <p class="nf-text-muted-2 small mb-0">{{ $linha[1] }}</p>
                                    @endisset
                                </div>
                            </article>
                        @endforeach
                    </div>

                    <header class="nf-section-head">
                        <p class="nf-label">Dúvidas comuns</p>
                        <h2 class="nf-display nf-section-title">Perguntas frequentes</h2>
                    </header>

                    <div class="row g-3">
                        @foreach (\App\Support\SiteContent::lines('plans_faq_text') as $faq)
                            <div class="col-12 col-lg-6">
                                <article class="card h-100">
                                    <div class="card-body">
                                        <h3 class="h6 fw-bold mb-2">{{ $faq[0] }}</h3>
                                        <p class="nf-text-muted-2 small mb-0">{{ $faq[1] ?? '' }}</p>
                                    </div>
                                </article>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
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
