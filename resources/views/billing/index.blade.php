@use('App\Support\Formatters')
@use('App\Support\StatusCatalog')

<x-layouts.app
    title="Assinatura e Planos"
    subtitle="Escolha o plano ideal para liberar os módulos operacionais da sua empresa."
    :trilha="['Assinatura' => null]"
    modulo="financeiro"
>
    @php
        $kpisAssinatura = [
            ['label' => 'Plano atual', 'value' => $empresa?->plan?->name ?? 'Pendente', 'hint' => $empresa?->name ?? 'Empresa', 'icon' => 'fa-solid fa-crown', 'tone' => $acessoLiberado ? 'done' : 'waiting'],
            ['label' => 'Status', 'value' => StatusCatalog::label('subscription', (string) ($empresa?->subscription_status ?? 'pending_payment')), 'hint' => 'Validado no servidor', 'icon' => 'fa-solid fa-shield-halved', 'tone' => $acessoLiberado ? 'done' : 'canceled'],
            ['label' => 'Validade', 'value' => $empresa?->expires_at ? Formatters::date($empresa->expires_at) : 'Sem termo', 'hint' => 'Renovação via gateway', 'icon' => 'fa-regular fa-calendar', 'tone' => 'open'],
            ['label' => 'Pagamentos', 'value' => $pagamentos->count(), 'hint' => 'Registros desta empresa', 'icon' => 'fa-solid fa-receipt', 'tone' => 'progress'],
        ];
    @endphp

    <x-ui.kpi-strip :items="$kpisAssinatura" variant="financial" />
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

            @if ($uso !== [])
                <div class="mt-4 pt-3 border-top">
                    <p class="nf-kpi-label mb-2">Uso em relação aos limites do plano</p>
                    <ul class="nf-bar-list mb-0">
                        @foreach ($uso as $medidor)
                            @php
                                $limite = $medidor['limite'];
                                $pct = ($limite !== null && $limite > 0) ? min(100, (int) round(($medidor['atual'] / $limite) * 100)) : 0;
                                $tom = $pct >= 90 ? 'canceled' : ($pct >= 75 ? 'waiting' : 'done');
                            @endphp
                            <li>
                                <div class="nf-bar-head">
                                    <span>{{ $medidor['label'] }}</span>
                                    <span class="nf-mono">{{ $medidor['atual'] }} / {{ $limite ?? '∞' }}</span>
                                </div>
                                <div class="nf-bar-track" role="img" aria-label="{{ $medidor['label'] }}: {{ $medidor['atual'] }} de {{ $limite ?? 'ilimitado' }}">
                                    <div class="nf-bar-fill tone-{{ $tom }}" style="--nf-bar-width: {{ $pct }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($empresa?->subscription_status === 'active' && ! auth()->user()->isRoot())
                <x-slot:footer>
                    <form method="POST" action="{{ route('billing.cancel') }}"
                        data-nf-confirm
                        data-confirm-titulo="Cancelar assinatura?"
                        data-confirm-texto="Ao cancelar, os módulos operacionais serão bloqueados até a contratação de um novo plano."
                        data-confirm-rotulo="Cancelar assinatura"
                        data-confirm-perigo="true">
                        @csrf
                        <x-ui.button type="submit" size="sm" variant="danger" icon="fa-solid fa-ban">
                            Cancelar assinatura
                        </x-ui.button>
                    </form>
                </x-slot:footer>
            @endif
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

    <x-ui.card title="Histórico de pagamentos" subtitle="Pedidos de assinatura e confirmações registradas nesta empresa." class="mt-4">
        @if ($pagamentos->isEmpty())
            <x-ui.state
                tone="empty"
                title="Nenhum pagamento registrado"
                text="Escolha um plano acima para iniciar o pagamento da sua assinatura."
            />
        @else
            <div class="table-responsive">
                <table class="table nf-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Referência</th>
                            <th scope="col">Plano</th>
                            <th scope="col">Valor</th>
                            <th scope="col">Situação</th>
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
                                    <span class="{{ StatusCatalog::badge('billing_payment', (string) $pagamento->status) }}">
                                        {{ StatusCatalog::label('billing_payment', (string) $pagamento->status) }}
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
