<x-auth-shell
    :title="\App\Support\SiteContent::get('register_title')"
    :subtitle="\App\Support\SiteContent::get('register_subtitle')"
    :back="($preview ?? false) ? route('platform.cms.preview', 'login') : route('login')"
    label="Voltar para a entrada"
>
    <form method="POST" action="{{ route('register.store') }}" data-nf-guard novalidate @if ($preview ?? false) onsubmit="return false" @endif>
        @csrf

        <x-ui.input
            label="Nome completo"
            icon="user"
            name="name"
            required
            autocomplete="name"
            placeholder="Seu nome completo"
        />

        <x-ui.input
            label="E-mail de acesso"
            icon="envelope"
            name="email"
            type="email"
            required
            autocomplete="username"
            inputmode="email"
            placeholder="seu@email.com"
        />

        <x-ui.input
            label="Senha"
            icon="lock"
            name="password"
            type="password"
            required
            autocomplete="new-password"
            placeholder="Crie uma senha forte"
            hint="Mínimo de 10 caracteres, com letras e números."
        />

        <x-ui.input
            label="Confirmar senha"
            icon="lock"
            name="password_confirmation"
            type="password"
            required
            autocomplete="new-password"
            placeholder="Repita sua senha"
        />

        <x-ui.button type="submit" variant="primary" size="lg" wide>
            Criar minha conta
        </x-ui.button>
    </form>

    <p class="nf-cadastro-dica text-center">
        Após criar o acesso, você escolhe o plano desejado em <strong>Assinatura</strong> para liberar os módulos operacionais.
    </p>

    <hr class="nf-auth-divider">

    <p class="nf-auth-back mt-0">
        Já tem conta?
        <a href="{{ ($preview ?? false) ? route('platform.cms.preview', 'login') : route('login') }}">Fazer login</a>
    </p>
</x-auth-shell>
