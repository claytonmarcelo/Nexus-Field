<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <x-site-head
        :title="'Planos — '.config('app.name', 'NEXUS-FIELD')"
        description="Compare limites de usuários, técnicos, clientes e módulos liberados por plano no NEXUS-FIELD."
        :leve="true"
    />
</head>
<body>
    <x-skip-links />

    <div class="nf-public">
        <x-public-header />

        <main id="conteudo">
            <section class="nf-section">
                <div class="container">
                    <header class="nf-section-head">
                        <p class="nf-label">Planos e capacidade</p>
                        <h1 class="nf-display nf-section-title">Capacidade alinhada à sua operação</h1>
                        <p class="nf-section-text">
                            Escolha o plano que corresponde ao porte da sua equipe. Os módulos contratados
                            são liberados automaticamente após a confirmação do pagamento.
                        </p>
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
        </main>

        <x-public-footer />
    </div>

    <x-flash-messages />
</body>
</html>
