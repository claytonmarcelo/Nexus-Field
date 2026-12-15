@use('App\Support\Formatters')

<x-layouts.app
    title="Checkout da Assinatura"
    subtitle="Conclua o pagamento para liberar automaticamente os módulos do plano escolhido."
    :trilha="['Assinatura' => route('billing.index'), 'Pagamento' => null]"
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
                <dt>Método</dt>
                <dd class="text-uppercase">{{ $pagamento->method }}</dd>
            </div>
            <div>
                <dt>Status</dt>
                <dd>
                    <span class="nf-status nf-status-{{ $pagamento->status === 'approved' ? 'done' : ($pagamento->status === 'pending' ? 'waiting' : 'canceled') }}">
                        {{ $pagamento->status === 'approved' ? 'Aprovado' : ($pagamento->status === 'pending' ? 'Aguardando pagamento' : 'Recusado') }}
                    </span>
                </dd>
            </div>
        </dl>

        @if ($pagamento->status === 'approved')
            <div class="d-flex flex-wrap gap-2">
                <x-ui.button :href="route('dashboard')" variant="primary" icon="fa-solid fa-gauge-high">
                    Ir para o Dashboard
                </x-ui.button>
                <x-ui.button :href="route('billing.index')" variant="ghost">
                    Voltar para Assinatura
                </x-ui.button>
            </div>
        @else
            <p class="nf-text-muted-2 mb-3">
                Assim que o pagamento for confirmado pelo gateway (webhook assinado), a sua assinatura é
                ativada automaticamente e os módulos do plano passam a aparecer no menu lateral.
            </p>

            <div class="d-flex flex-wrap gap-2">
                @if ($permiteSandbox)
                    <form method="POST" action="{{ route('billing.sandbox.confirm', $pagamento) }}" data-nf-guard>
                        @csrf
                        <x-ui.button type="submit" variant="primary" icon="fa-solid fa-circle-check">
                            Confirmar pagamento (Sandbox)
                        </x-ui.button>
                    </form>
                @endif

                <x-ui.button :href="route('billing.index')" variant="ghost">
                    Trocar plano
                </x-ui.button>
            </div>
        @endif
    </x-ui.card>
</x-layouts.app>
