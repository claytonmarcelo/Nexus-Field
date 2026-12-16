<x-auth-shell
     :title="\App\Support\SiteContent::get('login_title')"
     :subtitle="\App\Support\SiteContent::get('login_subtitle')"
    :back="route('welcome')"
    label="Voltar para a apresentação"
>
    {{-- A aplicação nunca devolve credencial pronta: o e‑mail só volta por `old()`
         depois de tentativa falha, e a senha nunca volta. Os valores de
         `autocomplete` dizem ao gerenciador de senhas quais são os campos, sem
         truques; o bfcache é limpo por resources/js/nexusfield/session.js. --}}
    <form method="POST" action="{{ route('login') }}" data-nf-guard data-nf-login novalidate @if ($preview ?? false) onsubmit="return false" @endif>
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

        <x-ui.input
            label="Senha"
            icon="lock"
            name="password"
            type="password"
            :required="true"
            autocomplete="current-password"
        >
            <x-slot:labelAction>
                @if (Route::has('password.request'))
                    <a class="nf-auth-link" href="{{ ($preview ?? false) ? route('platform.cms.preview', 'recuperar') : route('password.request') }}">Esqueceu sua senha?</a>
                @endif
            </x-slot:labelAction>
        </x-ui.input>

        <div class="nf-auth-row">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1" @checked(old('remember'))>
                <label class="form-check-label" for="remember">Lembrar meu e-mail neste dispositivo</label>
            </div>
        </div>

        <x-ui.button type="submit" variant="primary" size="lg" wide>
            Entrar na conta →
        </x-ui.button>
    </form>

    <p class="nf-auth-back">
        <a href="{{ ($preview ?? false) ? route('platform.cms.preview', 'cadastro') : route('register') }}">Não tem uma conta? <strong>Criar conta</strong></a>
    </p>
</x-auth-shell>
