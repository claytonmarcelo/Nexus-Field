<x-auth-shell
    title="Acesso restrito"
    subtitle="Faça login para continuar usando o NEXUS-FIELD."
    :back="route('welcome')"
    label="Voltar para a página inicial"
>
    <p class="nf-auth-subtitle">
        Sua sessão pode ter sido encerrada por segurança ou você tentou abrir uma área que exige autenticação.
    </p>

    <x-ui.button :href="route('login')" variant="primary" size="lg" wide icon="fa-solid fa-key">
        Entrar na conta
    </x-ui.button>
</x-auth-shell>
