@use('App\Support\Formatters')
@use('App\Support\StatusCatalog')

<x-layouts.app
    title="Pagamento da Assinatura"
    subtitle="Conclua o pagamento para liberar automaticamente os módulos do plano escolhido."
    :trilha="['Assinatura e Planos' => route('billing.index'), 'Pagamento' => null]"
>
    <x-ui.card title="Resumo do pedido {{ $pagamento->external_reference }}">
        <dl class="nf-dl mb-4">
            <div>
                <dt>Plano escolhido</dt>
                <dd>{{ $pagamento->plan?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt>Valor mensal</dt>
                <dd class="nf-mono">{{ Formatters::money((float) $pagamento->amount) }}</dd>
            </div>
            <div>
                <dt>Forma de pagamento</dt>
                <dd>{{ $pagamento->method === 'card' ? 'Cartão de crédito' : 'PIX' }}</dd>
            </div>
            <div>
                <dt>Situação</dt>
                <dd>
                    <span class="{{ StatusCatalog::badge('billing_payment', (string) $pagamento->status) }}">
                        {{ StatusCatalog::label('billing_payment', (string) $pagamento->status) }}
                    </span>
                </dd>
            </div>
        </dl>

        @if ($pagamento->status === 'approved')
            <div class="d-flex flex-wrap gap-2">
                <x-ui.button :href="route('dashboard')" variant="primary" icon="fa-solid fa-gauge-high">
                    Ir para o painel
                </x-ui.button>
                <x-ui.button :href="route('billing.index')" variant="ghost">
                    Voltar para Assinatura e Planos
                </x-ui.button>
            </div>
        @else
            <p class="nf-text-muted-2 mb-3">
                Assim que o pagamento for confirmado pelo provedor, a sua assinatura é ativada
                automaticamente e os módulos do plano passam a aparecer no menu lateral.
            </p>

            <div class="d-flex flex-wrap gap-2">
                @if ($permiteSandbox)
                    <form method="POST" action="{{ route('billing.sandbox.confirm', $pagamento) }}" data-nf-guard>
                        @csrf
                        <x-ui.button type="submit" variant="primary" icon="fa-solid fa-circle-check">
                            Confirmar pagamento (Ambiente de testes)
                        </x-ui.button>
                    </form>
                @endif

                <x-ui.button :href="route('billing.index')" variant="ghost">
                    Escolher outro plano
                </x-ui.button>
            </div>
        @endif
    </x-ui.card>
</x-layouts.app>
