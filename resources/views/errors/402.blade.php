<x-auth-shell
    title="Assinatura necessária"
    subtitle="Escolha e ative um plano para liberar os módulos operacionais."
    :back="auth()->check() ? route('billing.index') : route('welcome')"
    label="Ir para assinatura"
>
    <p class="nf-auth-subtitle">
        A sua conta está com navegação limitada até a confirmação do pagamento do plano escolhido.
    </p>

    <x-ui.button :href="auth()->check() ? route('billing.index') : route('plans.index')" variant="primary" size="lg" wide icon="fa-solid fa-crown">
        Ver planos e assinatura
    </x-ui.button>
</x-auth-shell>
