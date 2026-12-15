<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <x-site-head
        :title="config('app.name', 'NEXUS-FIELD').' — Gestão de operações em campo'"
        description="Gestão de campo em uma única base: ordens, chamados, agenda, check‑in, estoque e financeiro, com controle por plano e auditoria."
        :leve="true"
    />
</head>
<body>
    <x-skip-links />

    <div class="nf-public">
        <x-public-header />

        <main id="conteudo">
            <section class="nf-hero">
                <div class="container">
                    {{-- `gx-4` e não `g-5`: evita rolagem horizontal no celular. --}}
                    <div class="row align-items-center gx-4 gy-5">
                        <div class="col-12 col-lg-7">
                            <p class="nf-label">Plataforma operacional de campo</p>
                            <h1 class="nf-display nf-hero-title">
                                Gestão de campo sem planilhas paralelas
                            </h1>
                            <p class="nf-hero-text">
                                Centralize ordens de serviço, chamados, agenda técnica, check‑in com GPS,
                                movimentação de estoque e carteira financeira em uma única fonte de verdade.
                            </p>
                            <p class="nf-hero-text">
                                A equipe externa registra cada atendimento em tempo real e a gestão acompanha
                                indicadores, prazos e histórico auditável sem retrabalho.
                            </p>
                        </div>
                        <div class="col-12 col-lg-5">
                            <div class="nf-brand-stage">
                                <img
                                    class="nf-brand-stage-logo"
                                    src="{{ asset('img/logo-nexus-480.png') }}"
                                    width="480"
                                    height="422"
                                    alt="NEXUS-FIELD"
                                />
                                <span class="nf-brand-stage-nivel" aria-hidden="true"></span>
                            </div>
                        </div>
                    </div>

                    <div class="nf-flow-panel nf-hero-ciclo">
                        <p class="nf-label">Fluxo ponta a ponta</p>
                        <ol class="nf-flow">
                            @foreach ([
                                'Chamado aberto com prioridade e SLA',
                                'Ordem emitida e priorizada na fila',
                                'Técnico escalado na janela certa',
                                'Check‑in validado no endereço',
                                'Peças baixadas do estoque',
                                'Fechamento e lançamento financeiro',
                            ] as $passo)
                                <li>{{ $passo }}</li>
                            @endforeach
                        </ol>

                        <p class="nf-text-muted-2 mt-3 mb-0">
                            Cada etapa alimenta automaticamente a seguinte, reduzindo atrasos e divergências entre campo e escritório.
                        </p>
                    </div>
                </div>
            </section>

            <section class="nf-section" id="modulos">
                <div class="container">
                    <header class="nf-section-head">
                        <p class="nf-label">Módulos integrados</p>
                        <h2 class="nf-display nf-section-title">Um sistema, ponta a ponta</h2>
                        <p class="nf-section-text">
                            Operação, estoque, financeiro e governança compartilham a mesma base, com permissões por papel e limites conforme o plano contratado.
                        </p>
                    </header>

                    <div class="row g-4">
                        @foreach ([
                            ['fa-solid fa-clipboard-list', 'Ordens de serviço', 'Abertura, execução e encerramento com transições controladas e histórico completo.'],
                            ['fa-solid fa-headset', 'Chamados', 'Fila organizada por urgência e prazo de resposta, vinculada diretamente à ordem.'],
                            ['fa-solid fa-calendar-days', 'Agenda', 'Distribuição visual de compromissos por técnico sem conflito de janelas.'],
                            ['fa-solid fa-location-crosshairs', 'Check‑in e GPS', 'Registro de chegada e saída no local com verificação de raio e trajeto.'],
                            ['fa-solid fa-boxes-stacked', 'Estoque', 'Controle do saldo central, carga do técnico e consumo direto na ordem.'],
                            ['fa-solid fa-chart-line', 'Financeiro e relatórios', 'Contas a receber, pagamentos parciais e indicadores reais de SLA e caixa.'],
                        ] as [$icone, $titulo, $texto])
                            <div class="col-12 col-md-6 col-xl-4">
                                <article class="card h-100">
                                    <div class="card-body">
                                        <span class="nf-icon-tile mb-3">
                                            <i class="{{ $icone }}" aria-hidden="true"></i>
                                        </span>
                                        <h3 class="card-title">{{ $titulo }}</h3>
                                        <p class="card-text nf-text-muted-2">{{ $texto }}</p>
                                    </div>
                                </article>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            @if (isset($planos) && $planos->isNotEmpty())
                <section class="nf-section nf-section-alt" id="planos">
                    <div class="container">
                        <header class="nf-section-head">
                            <p class="nf-label">Planos e capacidade</p>
                            <h2 class="nf-display nf-section-title">Escolha o nível certo para a sua equipe</h2>
                            <p class="nf-section-text">
                                Os módulos são liberados conforme o plano contratado após a confirmação do pagamento, com transparência total sobre limites e recursos.
                            </p>
                        </header>

                        <x-pricing-table :planos="$planos" modo="vitrine" />
                    </div>
                </section>
            @endif

            <section class="nf-section">
                <div class="container">
                    <header class="nf-section-head">
                        <p class="nf-label">Governança e proteção</p>
                        <h2 class="nf-display nf-section-title">Regras que acompanham a operação</h2>
                    </header>

                    <div class="row g-4 align-items-stretch">
                        <div class="col-12 col-lg-6">
                            <article class="card h-100">
                                <div class="card-body">
                                    <p class="nf-label">Autorização</p>
                                    <h3 class="nf-section-title">Permissão por papel e por plano</h3>
                                    <p class="card-text">
                                        Toda requisição passa por validação dupla no servidor: papel do usuário e módulos incluídos na assinatura ativa.
                                    </p>
                                </div>
                            </article>
                        </div>
                        <div class="col-12 col-lg-6">
                            <article class="card h-100">
                                <div class="card-body">
                                    <p class="nf-label">Isolamento</p>
                                    <h3 class="nf-section-title">Cada empresa no seu contexto</h3>
                                    <p class="card-text">
                                        O escopo da empresa é aplicado automaticamente em todas as consultas, garantindo separação estrita de dados.
                                    </p>
                                </div>
                            </article>
                        </div>
                        <div class="col-12 col-lg-6">
                            <article class="card h-100">
                                <div class="card-body">
                                    <p class="nf-label">Sessão</p>
                                    <h3 class="nf-section-title">Acesso protegido</h3>
                                    <p class="card-text">
                                        Troca de identificador no login, proteção contra força bruta, cabeçalhos de segurança e senhas somente com hash.
                                    </p>
                                </div>
                            </article>
                        </div>
                        <div class="col-12 col-lg-6">
                            <article class="card h-100">
                                <div class="card-body">
                                    <p class="nf-label">Rastreabilidade</p>
                                    <h3 class="nf-section-title">Auditoria e back‑up individual</h3>
                                    <p class="card-text">
                                        Alterações críticas registram autor e instante, com cópias automáticas de configuração e restauração verificada.
                                    </p>
                                </div>
                            </article>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <x-public-footer />
    </div>

    <x-flash-messages />
</body>
</html>
