<x-auth-shell
    :title="\App\Support\SiteContent::get('forgot_title')"
    :subtitle="\App\Support\SiteContent::get('forgot_subtitle')"
    :back="($preview ?? false) ? route('platform.cms.preview', 'login') : route('login')"
    label="Voltar para a entrada"
>
    <form method="POST" action="{{ route('password.email') }}" data-nf-guard novalidate @if ($preview ?? false) onsubmit="return false" @endif>
        @csrf

        <x-ui.input
            label="E-mail de acesso"
            icon="envelope"
            name="email"
            type="email"
            :required="true"
            autocomplete="username"
            inputmode="email"
            placeholder="seu@email.com"
        />

        <x-ui.button type="submit" variant="primary" size="lg" wide>
            Enviar link de recuperação
        </x-ui.button>
    </form>

    <p class="nf-auth-back">
        <a href="{{ ($preview ?? false) ? route('platform.cms.preview', 'login') : route('login') }}">Lembrou a senha? Entrar</a>
    </p>
</x-auth-shell>
