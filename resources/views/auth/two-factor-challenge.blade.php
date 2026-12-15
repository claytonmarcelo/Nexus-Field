<x-auth-shell
    title="Verificação em duas etapas"
    subtitle="Digite o código de 6 dígitos do seu aplicativo autenticador ou um código de recuperação."
    :back="route('login')"
    label="Voltar para o login"
>
    <form method="POST" action="{{ route('two-factor.verify') }}" data-nf-guard novalidate>
        @csrf

        <x-ui.input
            label="Código de verificação"
            name="code"
            type="text"
            :required="true"
            autocomplete="one-time-code"
            placeholder="000000 ou XXXX-XXXX"
            autofocus
        />

        <div class="d-grid mt-3">
            <x-ui.button type="submit" variant="primary" icon="fa-solid fa-shield-halved" data-loading="false">
                Confirmar e acessar
            </x-ui.button>
        </div>
    </form>
</x-auth-shell>
