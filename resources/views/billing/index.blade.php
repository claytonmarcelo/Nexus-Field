@use('App\Support\Formatters')
@use('App\Support\StatusCatalog')

<x-layouts.app
    title="Assinatura e Planos"
    subtitle="Escolha o plano ideal para liberar os módulos operacionais da sua empresa."
    :trilha="['Assinatura' => null]"
>
    @unless ($acessoLiberado)
        <x-ui.card>
            <x-ui.state
                tone="denied"
                title="Acesso restrito até a confirmação do pagamento"
                text="Sua conta foi criada com sucesso, mas os módulos operacionais (ordens, chamados, agenda, GPS, estoque, financeiro e relatórios) permanecem bloqueados até você contratar e confirmar o pagamento de um plano abaixo."
            />
        </x-ui.card>
    @else
        <x-ui.card title="Situação da sua assinatura" subtitle="Acesso liberado estritamente conforme os módulos do plano contratado.">
            <dl class="nf-dl mb-0">
                <div>
                    <dt>Empresa</dt>
                    <dd>{{ $empresa?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Plano ativo</dt>
                    <dd>{{ $empresa?->plan?->name ?? 'Sem plano vinculado' }}</dd>
                </div>
                <div>
                    <dt>Status</dt>
                    <dd>
                        <span class="{{ StatusCatalog::badge('subscription', (string) ($empresa?->subscription_status ?? 'pending_payment')) }}">
                            {{ StatusCatalog::label('subscription', (string) ($empresa?->subscription_status ?? 'pending_payment')) }}
                        </span>
                    </dd>
                </div>
                <div>
                    <dt>Validade</dt>
                    <dd class="nf-mono">{{ $empresa?->expires_at ? Formatters::date($empresa->expires_at) : 'Sem termo' }}</dd>
                </div>
            </dl>
        </x-ui.card>
    @endunless

    <section class="nf-dashboard-section" aria-labelledby="nf-billing-planos">
        <div class="nf-dashboard-section-head">
            <h2 class="nf-dashboard-section-title" id="nf-billing-planos">Planos disponíveis</h2>
            <p class="nf-dashboard-section-note">Compare os módulos incluídos (✓) e os recursos exclusivos de planos superiores (✕)</p>
        </div>

        <x-pricing-table
            :planos="$planos"
            :plano-atual-id="$empresa?->plan_id"
            modo="checkout"
        />
    </section>

    <x-ui.card title="Histórico de pagamentos" subtitle="Pedidos de assinatura e confirmações registradas nesta empresa.">
        @if ($pagamentos->isEmpty())
            <x-ui.state
                tone="empty"
                title="Nenhum pagamento registrado"
                text="Selecione um plano acima para gerar seu primeiro checkout."
            />
        @else
            <div class="table-responsive">
                <table class="table nf-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Referência</th>
                            <th scope="col">Plano</th>
                            <th scope="col">Valor</th>
                            <th scope="col">Status</th>
                            <th scope="col">Data</th>
                            <th scope="col" class="text-end">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pagamentos as $pagamento)
                            <tr>
                                <td class="nf-mono">{{ $pagamento->external_reference }}</td>
                                <td>{{ $pagamento->plan?->name ?? '—' }}</td>
                                <td class="nf-mono">{{ Formatters::money((float) $pagamento->amount) }}</td>
                                <td>
                                    <span class="nf-status nf-status-{{ $pagamento->status === 'approved' ? 'done' : ($pagamento->status === 'pending' ? 'waiting' : 'canceled') }}">
                                        {{ $pagamento->status === 'approved' ? 'Aprovado' : ($pagamento->status === 'pending' ? 'Pendente' : 'Recusado') }}
                                    </span>
                                </td>
                                <td class="nf-mono">{{ Formatters::dateTime($pagamento->paid_at ?? $pagamento->created_at) }}</td>
                                <td class="text-end">
                                    <x-ui.button :href="route('billing.payment', $pagamento)" size="sm" variant="ghost">
                                        Detalhes
                                    </x-ui.button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</x-layouts.app>
