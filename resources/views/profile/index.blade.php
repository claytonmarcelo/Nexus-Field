@use('App\Support\Formatters')
@use('App\Support\StatusCatalog')

@php
    $raiz = $conta->isRoot();
    $temBandeja = $conta->hasPermission('notifications.view');
@endphp

<x-layouts.app
    title="Meu perfil"
    subtitle="A sua conta por dentro: como você se apresenta, qual é a sua chave e com o que ela se abre."
    :trilha="['Minha conta' => route('profile.show'), 'Perfil' => null]"
    modulo="governanca"
>
    <div class="nf-list-head">
        <p class="nf-list-head-titulo">
            <span class="{{ StatusCatalog::badge('user', $conta->status) }}">
                {{ StatusCatalog::label('user', $conta->status) }}
            </span>
            @if ($raiz)
                <span class="nf-status nf-status-open ms-2">conta raiz</span>
            @endif
            @if ($conta->technician)
                <span class="nf-status nf-status-done ms-2">conduz campo</span>
            @endif
        </p>

        <div class="nf-list-acoes">
            <x-ui.button variant="ghost" size="sm" :href="route('dashboard')" icon="fa-solid fa-gauge-high">
                Voltar ao painel
            </x-ui.button>
        </div>
    </div>

    <div class="row g-4" data-nf-profile-page>
        <div class="col-12 col-xl-7">
            <x-ui.card title="Como você se apresenta" subtitle="Nome e telefone: o que o time e o cliente leem de você.">
                <form method="POST" action="{{ route('profile.update') }}" data-nf-guard novalidate>
                    @csrf
                    @method('PUT')

                    <div class="nf-form-grade">
                        <x-ui.input label="Nome" name="name" id="perfil-nome" :value="$conta->name" required
                            placeholder="Como você quer aparecer" autocomplete="name" />

                        <x-ui.input label="Telefone" name="phone" id="perfil-telefone" :value="$conta->phone" inputmode="tel"
                            placeholder="(11) 4000-0000" autocomplete="tel"
                            hint="O número que a empresa liga para você. Fica vazio se você apagar." />
                    </div>

                    <div class="nf-form-acoes">
                        <x-ui.button type="submit" variant="primary" icon="fa-solid fa-floppy-disk" data-loading="false">
                            Salvar dados
                        </x-ui.button>

                        <p class="nf-text-muted-2 mb-0 small">
                            O que mudar aqui sai carimbado na auditoria, com o antes e o depois.
                        </p>
                    </div>
                </form>
            </x-ui.card>

            <x-ui.card title="Chave de acesso" subtitle="O e-mail é o que se digita no login: mexer nele exige a senha atual."
                class="mt-4">
                @if ($raiz)
                    <x-ui.state tone="denied" title="A raiz não troca de chave"
                        text="Esta é a identidade administrativa do sistema. O e-mail dela é a última porta, e a guarda que impede a troca mora no modelo, não na tela: nem o administrador consegue por aqui." />
                @else
                    <form method="POST" action="{{ route('profile.email') }}" data-nf-guard novalidate>
                        @csrf
                        @method('PUT')

                        <div class="nf-form-grade">
                            <x-ui.input label="E-mail atual" name="email" id="perfil-email" type="email" :value="$conta->email" required
                                autocomplete="username" hint="É ele que abre a porta a partir da troca." />

                            <x-ui.input label="Senha atual" name="senha_atual" id="perfil-email-senha" type="password" required
                                autocomplete="current-password" hint="Prova de que quem está aqui é você." />
                        </div>

                        <div class="nf-form-acoes">
                            <x-ui.button type="submit" variant="soft-primary" icon="fa-solid fa-key">
                                Trocar minha chave
                            </x-ui.button>
                        </div>
                    </form>
                @endif
            </x-ui.card>

            <x-ui.card title="Senha" subtitle="Renovar a senha fecha as outras sessões da conta na mesma hora."
                class="mt-4">
                <form method="POST" action="{{ route('profile.password') }}" data-nf-guard novalidate>
                    @csrf
                    @method('PUT')

                    <div class="nf-form-grade">
                        <x-ui.input label="Senha atual" name="senha_atual" id="perfil-password-senha" type="password" required
                            autocomplete="current-password" />

                        <x-ui.input label="Senha nova" name="password" id="perfil-password-nova" type="password" required
                            autocomplete="new-password" hint="Mínimo de 10 caracteres, com letras e números." />

                        <x-ui.input label="Repita a senha nova" name="password_confirmation" id="perfil-password-confirm" type="password" required
                            autocomplete="new-password" />
                    </div>

                    <div class="nf-form-acoes">
                        <x-ui.button type="submit" variant="primary" icon="fa-solid fa-shield-halved">
                            Renovar senha
                        </x-ui.button>

                        <p class="nf-text-muted-2 mb-0 small">
                            A senha não aparece em log, na auditoria nem em tela: o que fica registrado é o ato.
                        </p>
                    </div>
                </form>
            </x-ui.card>

            <x-ui.card title="Autenticação em dois fatores (2FA)"
                subtitle="Proteja sua conta com código temporário (TOTP) compatível com Google Authenticator, Authy e 1Password."
                class="mt-4">
                @if (($raiz || $conta->isAdministrator()) && ! $conta->hasTwoFactorEnabled())
                    <x-ui.state tone="denied" title="Recomendado para contas administrativas"
                        text="Sua conta possui privilégios administrativos. Ative o 2FA abaixo para proteger o acesso mesmo em caso de vazamento de senha." />
                @endif

                @if ($conta->hasTwoFactorEnabled())
                    <p class="mb-3">
                        <span class="nf-status nf-status-done">2FA ativo</span>
                        <span class="nf-text-muted-2 small ms-2">
                            Confirmado em {{ Formatters::dateTime($conta->two_factor_confirmed_at) }}.
                        </span>
                    </p>

                    <form method="POST" action="{{ route('profile.two-factor.disable') }}" data-nf-guard novalidate>
                        @csrf
                        @method('DELETE')

                        <div class="nf-form-grade">
                            <x-ui.input label="Senha atual para desativar" name="senha_atual" id="perfil-2fa-disable-senha" type="password" required
                                autocomplete="current-password" />
                        </div>

                        <div class="nf-form-acoes">
                            <x-ui.button type="submit" variant="ghost" size="sm" icon="fa-solid fa-shield-halved">
                                Desativar 2FA
                            </x-ui.button>
                        </div>
                    </form>
                @else
                    @php
                        $segredoPendente = $twoFactorPendingSecret ?? session('two_factor_setup_secret');
                        $codigosPendentes = ! empty($twoFactorPendingRecoveryCodes)
                            ? $twoFactorPendingRecoveryCodes
                            : (is_array(session('two_factor_recovery_codes')) ? session('two_factor_recovery_codes') : []);
                    @endphp

                    @if ($segredoPendente)
                        <div class="mb-3 p-3 rounded border">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                                <p class="fw-semibold mb-0">1. Cadastre esta chave no seu aplicativo autenticador:</p>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-copy-target="#nf-2fa-secret">
                                    <i class="fa-regular fa-copy me-1" aria-hidden="true"></i>Copiar chave
                                </button>
                            </div>
                            <p class="nf-mono small mb-2 user-select-all" id="nf-2fa-secret">{{ $segredoPendente }}</p>

                            @if ($codigosPendentes !== [])
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 mb-1">
                                    <p class="fw-semibold mb-0">Códigos de recuperação (guarde em local seguro):</p>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-copy-target="#nf-2fa-recovery">
                                        <i class="fa-regular fa-copy me-1" aria-hidden="true"></i>Copiar códigos
                                    </button>
                                </div>
                                <p class="nf-mono small mb-0 user-select-all" id="nf-2fa-recovery">{{ implode(' · ', $codigosPendentes) }}</p>
                            @endif
                        </div>

                        <form method="POST" action="{{ route('profile.two-factor.confirm') }}" data-nf-guard novalidate>
                            @csrf
                            <div class="nf-form-grade">
                                <x-ui.input label="2. Código de 6 dígitos gerado pelo aplicativo" name="code" id="perfil-2fa-code" type="text"
                                    required inputmode="numeric" autocomplete="one-time-code" placeholder="000000" />
                            </div>

                            <div class="nf-form-acoes">
                                <x-ui.button type="submit" variant="primary" size="sm" icon="fa-solid fa-check">
                                    Confirmar e ativar 2FA
                                </x-ui.button>
                            </div>
                        </form>

                        <form method="POST" action="{{ route('profile.two-factor.cancel') }}" class="mt-2" data-nf-guard novalidate>
                            @csrf
                            <x-ui.button type="submit" variant="ghost" size="sm" icon="fa-solid fa-xmark">
                                Cancelar configuração
                            </x-ui.button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('profile.two-factor.enable') }}" data-nf-guard novalidate>
                            @csrf
                            <div class="nf-form-grade">
                                <x-ui.input label="Confirme sua senha atual" name="senha_atual" id="perfil-2fa-enable-senha" type="password" required
                                    autocomplete="current-password" />
                            </div>

                            <div class="nf-form-acoes">
                                <x-ui.button type="submit" variant="primary" size="sm" icon="fa-solid fa-shield-halved">
                                    Gerar chave 2FA (TOTP)
                                </x-ui.button>
                            </div>
                        </form>
                    @endif
                @endif
            </x-ui.card>
        </div>

        <div class="col-12 col-xl-5">
            <x-ui.card title="Quem você é nesta casa" subtitle="O que a empresa sabe da sua conta, lido do banco.">
                <dl class="nf-dl mb-0">
                    <div>
                        <dt>Empresa</dt>
                        <dd>
                            @can('settings.view')
                                <a href="{{ route('settings.index') }}">{{ $conta->company?->name ?? 'Sem empresa vinculada' }}</a>
                            @else
                                {{ $conta->company?->name ?? 'Sem empresa vinculada' }}
                            @endcan
                        </dd>
                    </div>
                    <div>
                        <dt>Plano</dt>
                        <dd>
                            @if (Route::has('billing.index'))
                                <a href="{{ route('billing.index') }}">{{ $conta->company?->plan?->name ?? Formatters::TIME_NULL }}</a>
                            @else
                                {{ $conta->company?->plan?->name ?? Formatters::TIME_NULL }}
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>2FA</dt>
                        <dd>
                            @if ($conta->hasTwoFactorEnabled())
                                <span class="nf-status nf-status-done">Ativo</span>
                            @else
                                <span class="nf-status nf-status-waiting">Inativo</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>Papéis</dt>
                        <dd>{{ $conta->roles->pluck('name')->join(', ') ?: 'nenhum concedido' }}</dd>
                    </div>
                    <div>
                        <dt>Chave de acesso</dt>
                        <dd class="nf-mono">{{ $conta->email }}</dd>
                    </div>
                    <div>
                        <dt>Telefone</dt>
                        <dd class="nf-mono">{{ $conta->phone ?: Formatters::TIME_NULL }}</dd>
                    </div>
                    <div>
                        <dt>Último acesso</dt>
                        <dd class="nf-mono">
                            {{ $conta->last_login_at ? Formatters::dateTime($conta->last_login_at) : 'esta é a primeira vez' }}
                        </dd>
                    </div>
                    <div>
                        <dt>Conta aberta em</dt>
                        <dd class="nf-mono">{{ Formatters::date($conta->created_at) }}</dd>
                    </div>
                </dl>
            </x-ui.card>

            <x-ui.card title="Aparência" subtitle="A chave global mora no cabeçalho; aqui ela aparece de novo, grande."
                class="mt-4">
                <p class="nf-text-muted-2">
                    Dia claro ou noite bonita: a escolha é sua, fica guardada neste navegador e vale para todas as
                    telas da casa — painel, fichas, calendário e relatórios.
                </p>

                <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                    <x-ui.theme-toggle />
                    <span class="nf-mono small nf-text-muted-2" data-nf-theme-label>clique para virar a chave</span>
                </div>

                <div class="d-flex flex-wrap gap-2" role="group" aria-label="Selecionar tema da interface">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-theme-set="light" aria-pressed="false">
                        <i class="fa-solid fa-sun me-1" aria-hidden="true"></i>Claro
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-theme-set="dark" aria-pressed="false">
                        <i class="fa-solid fa-moon me-1" aria-hidden="true"></i>Escuro
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-theme-set="system" aria-pressed="false">
                        <i class="fa-solid fa-desktop me-1" aria-hidden="true"></i>Sistema
                    </button>
                </div>
            </x-ui.card>

            @if ($conta->technician)
                <x-ui.card title="Suas próximas janelas" subtitle="A mesma agenda que o calendário mostra, na sua mão."
                    class="mt-4">
                    @if ($janelas->isEmpty())
                        <x-ui.state tone="empty" title="Escala livre"
                            text="Nenhuma janela marcada para você a partir de agora. O calendário é o lugar de ver o que já passou." />
                    @else
                        <ul class="nf-itens mb-0">
                            @foreach ($janelas as $janela)
                                <li class="nf-item-linha nf-item-linha-lado">
                                    <div>
                                        <p class="mb-0 fw-semibold">
                                            @can('agenda.view')
                                                <a href="{{ route('agenda.show', $janela) }}">{{ $janela->title }}</a>
                                            @else
                                                {{ $janela->title }}
                                            @endcan
                                        </p>
                                        <p class="mb-0 nf-text-muted-2 small">
                                            {{ $janela->client?->name ?? 'Sem cliente preso' }}
                                            @if ($janela->serviceOrder && $conta->hasPermission('orders.view'))
                                                ·
                                                <a href="{{ route('orders.show', $janela->serviceOrder) }}">
                                                    {{ $janela->serviceOrder->number }}
                                                </a>
                                            @endif
                                        </p>
                                    </div>
                                    <span class="nf-mono">{{ Formatters::dateTime($janela->starts_at) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>
            @endif

            @if ($conta->client || $conta->technician)
                <x-ui.card title="Onde mais esta conta existe" subtitle="Vínculos de ficha: cada um tem sua própria tela."
                    class="mt-4">
                    <ul class="nf-fact-list mb-0">
                        @if ($conta->technician)
                            <li>
                                <span>Ficha de técnico</span>
                                <strong>
                                    @can('technicians.view')
                                        <a href="{{ route('technicians.show', $conta->technician) }}">{{ $conta->technician->name }}</a>
                                    @else
                                        {{ $conta->technician->name }}
                                    @endcan
                                </strong>
                            </li>
                        @endif

                        @if ($conta->client)
                            <li>
                                <span>Carteira de cliente</span>
                                <strong>
                                    @can('clients.view')
                                        <a href="{{ route('clients.show', $conta->client) }}">{{ $conta->client->name }}</a>
                                    @else
                                        {{ $conta->client->name }}
                                    @endcan
                                </strong>
                            </li>
                        @endif
                    </ul>
                </x-ui.card>
            @endif

            @if ($temBandeja)
                @php
                    $totalNaoLidas = isset($notificacoesNaoLidas)
                        ? (int) $notificacoesNaoLidas
                        : \App\Models\Notification::query()->where('user_id', $conta->id)->unread()->count();
                @endphp
                <x-ui.card title="Sino" subtitle="O que já foi dito a você, e o que ainda espera leitura." class="mt-4">
                    <p class="nf-text-muted-2 mb-3">
                        <strong class="nf-mono">{{ $totalNaoLidas }}</strong>
                        aviso(s) pendente(s) na sua bandeja.
                    </p>

                    @if (isset($ultimosAvisos) && $ultimosAvisos->isNotEmpty())
                        <ul class="nf-itens mb-3">
                            @foreach ($ultimosAvisos as $aviso)
                                <li class="nf-item-linha">
                                    <p class="mb-0 fw-semibold small">{{ $aviso->title }}</p>
                                    <small class="nf-text-muted-2 nf-mono">{{ Formatters::dateTime($aviso->created_at) }}</small>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <x-ui.button variant="ghost" size="sm" :href="route('notifications.index')" icon="fa-regular fa-bell">
                            Abrir o centro de notificações
                        </x-ui.button>

                        @if ($totalNaoLidas > 0)
                            <form method="POST" action="{{ route('notifications.mark-all') }}" class="m-0" data-nf-guard>
                                @csrf
                                @method('PATCH')
                                <x-ui.button type="submit" variant="soft-primary" size="sm" icon="fa-solid fa-check-double">
                                    Marcar todas como lidas
                                </x-ui.button>
                            </form>
                        @endif
                    </div>

                    <div class="pt-3 border-top">
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" data-nf-bell-sound-toggle aria-pressed="true">
                                <i class="fa-solid fa-volume-high me-1" aria-hidden="true"></i>Som de aviso: Ativo
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-bell-sound-test>
                                <i class="fa-solid fa-bell me-1" aria-hidden="true"></i>Testar sino
                            </button>
                        </div>
                        <p class="small nf-text-muted-2 mb-0" data-nf-bell-sound-status role="status" aria-live="polite">
                            Avisos sonoros ativados neste navegador.
                        </p>
                    </div>
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.app>
