<x-layouts.app
    title="Status do sistema"
    subtitle="Saúde operacional, conectividade com o banco de dados, postura de segurança e ações de manutenção."
    :trilha="['Plataforma' => route('platform.plans.index'), 'Status do sistema' => null]"
>
    <div class="nf-list-head">
        <p class="nf-list-head-titulo">
            @if ($bancoOk)
                <span class="nf-status nf-status-done">Operacional</span>
                <span class="nf-text-muted-2 small ms-2 nf-mono">Banco respondeu em {{ $latenciaMs }} ms</span>
            @else
                <span class="nf-status nf-status-cancelled">Degradado</span>
                <span class="nf-text-muted-2 small ms-2">Falha na verificação do banco de dados</span>
            @endif
        </p>

        <div class="nf-list-acoes">
            <x-ui.button variant="ghost" size="sm" :href="route('health.readiness')" target="_blank" rel="noopener"
                icon="fa-solid fa-heart-pulse">
                JSON de readiness
            </x-ui.button>

            <form method="POST" action="{{ route('system.cache.clear') }}" class="d-inline">
                @csrf
                <x-ui.button type="submit" variant="soft-primary" size="sm" icon="fa-solid fa-broom" data-loading="false">
                    Limpar cache do sistema
                </x-ui.button>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <x-ui.card title="Resumo operacional" subtitle="Números reais lidos diretamente do banco de dados.">
                <ul class="nf-fact-list mb-0">
                    <li>
                        <span>Empresas ativas</span>
                        <strong class="nf-mono">{{ $metricas['empresas_ativas'] }}</strong>
                    </li>
                    <li>
                        <span>Empresas aguardando pagamento</span>
                        <strong class="nf-mono">{{ $metricas['empresas_pendentes'] }}</strong>
                    </li>
                    <li>
                        <span>Empresas suspensas / inativas</span>
                        <strong class="nf-mono">{{ $metricas['empresas_suspensas'] }}</strong>
                    </li>
                    <li>
                        <span>Usuários ativos</span>
                        <strong class="nf-mono">{{ $metricas['usuarios_ativos'] }}</strong>
                    </li>
                    <li>
                        <span>Contas com 2FA (TOTP) ativo</span>
                        <strong class="nf-mono">{{ $metricas['usuarios_com_2fa'] }}</strong>
                    </li>
                    <li>
                        <span>Planos comerciais ativos</span>
                        <strong class="nf-mono">{{ $metricas['planos_ativos'] }}</strong>
                    </li>
                    <li>
                        <span>Webhooks registrados (com erro)</span>
                        <strong class="nf-mono">{{ $metricas['webhooks_total'] }} ({{ $metricas['webhooks_erro'] }})</strong>
                    </li>
                </ul>
            </x-ui.card>
        </div>

        <div class="col-12 col-xl-6">
            <x-ui.card title="Postura de segurança e runtime" subtitle="Configurações efetivas em execução (sem expor segredos).">
                <ul class="nf-fact-list mb-0">
                    <li>
                        <span>Ambiente / Debug</span>
                        <strong class="nf-mono">{{ $ambiente['app_env'] }} · debug {{ $ambiente['app_debug'] ? 'ligado' : 'desligado' }}</strong>
                    </li>
                    <li>
                        <span>Runtime PHP / Laravel</span>
                        <strong class="nf-mono">PHP {{ $ambiente['php_version'] }} · Laravel {{ $ambiente['laravel_version'] }}</strong>
                    </li>
                    <li>
                        <span>Conexão de banco / TLS</span>
                        <strong class="nf-mono">{{ $ambiente['db_connection'] }} · TLS {{ $ambiente['db_tls'] ? 'ativo' : 'padrão local' }}</strong>
                    </li>
                    <li>
                        <span>Sessão / Cookie Secure</span>
                        <strong class="nf-mono">{{ $ambiente['session_driver'] }} · Secure {{ $ambiente['session_secure'] ? 'sim' : 'não' }}</strong>
                    </li>
                    <li>
                        <span>Cache / Fila</span>
                        <strong class="nf-mono">{{ $ambiente['cache_store'] }} · {{ $ambiente['queue_connection'] }}</strong>
                    </li>
                    <li>
                        <span>Gateway de pagamento</span>
                        <strong class="nf-mono">{{ $ambiente['payment_gateway'] }}</strong>
                    </li>
                </ul>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
