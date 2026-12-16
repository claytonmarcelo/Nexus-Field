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
            placeholder="Seu nome"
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
            hint="Mínimo de 10 caracteres, com letras e números."
        />

        <x-ui.input
            label="Confirmar senha"
            icon="lock"
            name="password_confirmation"
            type="password"
            required
            autocomplete="new-password"
        />

        <x-ui.button type="submit" variant="primary" size="lg" wide>
            Criar conta
        </x-ui.button>
    </form>

    <p class="nf-cadastro-dica">
        O cadastro da empresa vem depois, em <strong>Cadastros › Empresas</strong>, dentro do painel.
    </p>

    <p class="nf-auth-back">
        <a href="{{ ($preview ?? false) ? route('platform.cms.preview', 'login') : route('login') }}">Já tem uma conta? Entrar</a>
    </p>
</x-auth-shell>
