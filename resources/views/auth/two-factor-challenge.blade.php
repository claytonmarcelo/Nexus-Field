<x-layouts.guest title="Verificação em duas etapas" subtitle="Digite o código de 6 dígitos do seu aplicativo autenticador ou um código de recuperação.">
    <form method="POST" action="{{ route('two-factor.verify') }}" class="nf-auth-form" novalidate>
        @csrf

        <div class="mb-3">
            <label for="code" class="form-label">Código de verificação</label>
            <input
                id="code"
                type="text"
                name="code"
                value="{{ old('code') }}"
                class="form-control @error('code') is-invalid @enderror"
                placeholder="000000 ou XXXX-XXXX"
                autocomplete="one-time-code"
                autofocus
                required
            >
            @error('code')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100">
            Confirmar e acessar
        </button>

        <div class="text-center mt-3">
            <a href="{{ route('login') }}" class="nf-auth-link">Voltar para o login</a>
        </div>
    </form>
</x-layouts.guest>
