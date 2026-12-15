@use('App\Support\Formatters')
@use('App\Support\StatusCatalog')

<x-layouts.app
    title="Assinaturas da Plataforma"
    subtitle="Controle global das empresas cadastradas, planos contratados e pagamentos recentes."
    :trilha="['Plataforma' => route('platform.plans.index'), 'Assinaturas' => null]"
>
    <x-ui.card title="Empresas e status de assinatura">
        <div class="table-responsive">
            <table class="table nf-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Empresa</th>
                        <th scope="col">Usuários</th>
                        <th scope="col">Plano / Status</th>
                        <th scope="col" class="text-end">Ajuste manual</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($empresas as $empresa)
                        <tr>
                            <td>
                                <strong>{{ $empresa->name }}</strong>
                                <div class="small nf-text-muted-2 nf-mono">{{ $empresa->slug }}</div>
                            </td>
                            <td class="nf-mono">{{ $empresa->users_count }}</td>
                            <td>
                                <div>{{ $empresa->plan?->name ?? 'Sem plano' }}</div>
                                <span class="{{ StatusCatalog::badge('subscription', (string) $empresa->subscription_status) }}">
                                    {{ StatusCatalog::label('subscription', (string) $empresa->subscription_status) }}
                                </span>
                            </td>
                            <td class="text-end">
                                <form method="POST" action="{{ route('platform.subscriptions.update', $empresa) }}" class="d-inline-flex flex-wrap gap-2 justify-content-end align-items-center">
                                    @csrf
                                    @method('PUT')
                                    <select name="plan_id" class="form-select form-select-sm" style="width: auto" aria-label="Plano de {{ $empresa->name }}">
                                        <option value="">Sem plano</option>
                                        @foreach ($planos as $plano)
                                            <option value="{{ $plano->id }}" @selected((int) $empresa->plan_id === (int) $plano->id)>
                                                {{ $plano->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <select name="subscription_status" class="form-select form-select-sm" style="width: auto" aria-label="Status de {{ $empresa->name }}">
                                        @foreach (['pending_payment', 'trial', 'active', 'past_due', 'expired', 'canceled'] as $st)
                                            <option value="{{ $st }}" @selected($empresa->subscription_status === $st)>
                                                {{ StatusCatalog::label('subscription', $st) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <x-ui.button type="submit" size="sm" variant="secondary">Salvar</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <x-ui.card title="Pagamentos recentes" class="mt-4">
        @if ($pagamentos->isEmpty())
            <x-ui.state tone="empty" title="Nenhum pagamento registrado ainda" />
        @else
            <div class="table-responsive">
                <table class="table nf-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Referência</th>
                            <th scope="col">Empresa</th>
                            <th scope="col">Plano</th>
                            <th scope="col">Valor</th>
                            <th scope="col">Status</th>
                            <th scope="col">Data</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pagamentos as $pagamento)
                            <tr>
                                <td class="nf-mono">{{ $pagamento->external_reference }}</td>
                                <td>{{ $pagamento->company?->name ?? '—' }}</td>
                                <td>{{ $pagamento->plan?->name ?? '—' }}</td>
                                <td class="nf-mono">{{ Formatters::money((float) $pagamento->amount) }}</td>
                                <td>{{ $pagamento->status }}</td>
                                <td class="nf-mono">{{ Formatters::dateTime($pagamento->paid_at ?? $pagamento->created_at) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</x-layouts.app>
