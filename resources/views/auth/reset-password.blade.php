<x-auth-shell
    title="Definir nova senha"
    subtitle="Escolha uma senha forte. O link usado aqui vale uma única vez."
    :back="route('login')"
    label="Voltar para a entrada"
>
    <form method="POST" action="{{ route('password.update') }}" data-nf-guard novalidate>
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <x-ui.input
            label="E-mail"
            icon="envelope"
            name="email"
            type="email"
            :value="$email"
            :required="true"
            autocomplete="username"
            inputmode="email"
        />

        <x-ui.input
            label="Nova senha"
            icon="lock"
            name="password"
            type="password"
            :required="true"
            autocomplete="new-password"
            hint="Mínimo de 10 caracteres, com letras e números."
        />

        <x-ui.input
            label="Confirmar nova senha"
            icon="lock"
            name="password_confirmation"
            type="password"
            :required="true"
            autocomplete="new-password"
        />

        <x-ui.button type="submit" variant="primary" size="lg" wide icon="fa-solid fa-shield-halved">
            Redefinir senha
        </x-ui.button>
    </form>

    <hr class="nf-auth-divider">

    <p class="nf-auth-back mt-0">
        <a href="{{ route('login') }}">Voltar para o login</a>
    </p>
</x-auth-shell>
