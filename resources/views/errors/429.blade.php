<x-auth-shell
    title="Muitas tentativas em sequência"
    subtitle="Aguarde alguns instantes antes de tentar novamente."
    :back="auth()->check() ? route('dashboard') : route('welcome')"
    label="Voltar"
>
    <p class="nf-auth-subtitle">
        Por proteção contra acessos automatizados, limitamos o número de requisições em um curto intervalo.
        Em poucos segundos você poderá prosseguir normalmente.
    </p>

    <x-ui.button :href="url()->current()" variant="primary" size="lg" wide icon="fa-solid fa-rotate-right">
        Tentar novamente
    </x-ui.button>
</x-auth-shell>
