<x-layouts.app
    title="CMS & Site Público"
    subtitle="Controle visual do Preloader com 9 animações, telas de acesso, vitrine, preços e identidade da plataforma."
    :trilha="['Administração & Sistema' => route('platform.cms.index'), $abas[$aba] => null]"
>
    <ul class="nav nav-pills nf-relatorio-abas mb-3" role="tablist">
        @foreach ($abas as $chave => $rotulo)
            <li class="nav-item" role="presentation">
                <a class="nav-link{{ $aba === $chave ? ' active' : '' }}"
                    href="{{ route('platform.cms.index', ['aba' => $chave]) }}">
                    {{ $rotulo }}
                </a>
            </li>
        @endforeach
    </ul>

    @if ($aba === 'preloader')
        <form method="POST" action="{{ route('platform.cms.preloader.update') }}" data-nf-guard novalidate>
            @csrf
            @method('PUT')

            <div class="row g-3">
                <div class="col-12 col-xl-8">
                    <x-ui.card title="9 animações oficiais do Preloader"
                        subtitle="Clique em uma animação para selecioná‑la. Todas usam a marca transparente oficial do NEXUS-FIELD.">
                        <input type="hidden" name="variant" id="nf-cms-variant" value="{{ old('variant', $preloader['variant']) }}">

                        <div class="row g-3" id="nf-preloader-grid">
                            @foreach ($variantes as $slug => $meta)
                                @php($ativo = old('variant', $preloader['variant']) === $slug)
                                <div class="col-12 col-sm-6 col-lg-4">
                                    <button type="button"
                                        class="nf-preloader-option w-100 text-start{{ $ativo ? ' is-active' : '' }}"
                                        data-nf-pick-variant="{{ $slug }}"
                                        data-nf-pick-name="{{ $meta['nome'] }}">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="fw-semibold small">{{ $meta['nome'] }}</span>
                                            <span class="nf-status nf-status-done nf-preloader-badge" @unless($ativo) hidden @endunless>Ativo</span>
                                        </div>

                                        <x-ui.preloader-variant
                                            :variant="$slug"
                                            mode="compact"
                                            tone="dark"
                                            :label="''"
                                            :showBrand="true"
                                        />

                                        <p class="nf-text-muted-2 small mb-0 mt-2">{{ $meta['descricao'] }}</p>
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    </x-ui.card>
                </div>

                <div class="col-12 col-xl-4">
                    <x-ui.card title="Palco de preview ao vivo" subtitle="Alterne entre fundo Escuro e Claro antes de salvar.">
                        <div class="d-flex gap-2 mb-3">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-nf-stage-tone="dark">Fundo Escuro</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-nf-stage-tone="light">Fundo Claro</button>
                        </div>

                        <div id="nf-cms-stage-box" class="nf-preloader-preview-box">
                            <x-ui.preloader-variant
                                id="nf-cms-stage"
                                :variant="old('variant', $preloader['variant'])"
                                mode="full"
                                tone="dark"
                                :label="old('label', $preloader['label'])"
                                :showBrand="(bool) old('show_brand', $preloader['show_brand'])"
                            />
                        </div>

                        <div class="mt-3">
                            <x-ui.input label="Mensagem personalizada" name="label" id="nf-cms-label"
                                :value="old('label', $preloader['label'])" required
                                placeholder="Carregando ambiente operacional…" />

                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="show_brand" value="1"
                                    id="nf-cms-show-brand" @checked(old('show_brand', $preloader['show_brand']))>
                                <label class="form-check-label" for="nf-cms-show-brand">Exibir marca transparente no centro</label>
                            </div>

                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" name="enabled" value="1"
                                    id="nf-cms-enabled" @checked(old('enabled', $preloader['enabled']))>
                                <label class="form-check-label" for="nf-cms-enabled">Preloader ativo nas transições</label>
                            </div>

                            <div class="d-grid">
                                <x-ui.button type="submit" variant="primary" icon="fa-solid fa-floppy-disk" data-loading="false">
                                    Salvar Preloader no banco
                                </x-ui.button>
                            </div>
                        </div>
                    </x-ui.card>
                </div>
            </div>
        </form>

        <script>
            (function () {
                const input = document.getElementById('nf-cms-variant');
                const stage = document.getElementById('nf-cms-stage');
                const labelInput = document.getElementById('nf-cms-label');
                const showBrandInput = document.getElementById('nf-cms-show-brand');

                function syncStage() {
                    if (!stage || !input) return;
                    const variant = input.value;
                    stage.className = stage.className.replace(/nf-preloader--(orbital-gold|hex-pulse|gold-bars|prism-orbit|shimmer-bar|morph-rings|coin-flip|radar-sweep|halo-breath)/g, 'nf-preloader--' + variant);
                    const lbl = stage.querySelector('.nf-preloader-label');
                    if (lbl && labelInput) lbl.textContent = labelInput.value;
                    const brand = stage.querySelector('.nf-preloader-brand');
                    if (brand && showBrandInput) brand.hidden = !showBrandInput.checked;
                }

                document.querySelectorAll('[data-nf-pick-variant]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const slug = btn.dataset.nfPickVariant;
                        if (input) input.value = slug;
                        document.querySelectorAll('[data-nf-pick-variant]').forEach((other) => {
                            other.classList.toggle('is-active', other === btn);
                            const badge = other.querySelector('.nf-preloader-badge');
                            if (badge) badge.hidden = other !== btn;
                        });
                        syncStage();
                    });
                });

                document.querySelectorAll('[data-nf-stage-tone]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        if (!stage) return;
                        const tone = btn.dataset.nfStageTone;
                        stage.classList.remove('nf-preloader--dark', 'nf-preloader--light');
                        stage.classList.add('nf-preloader--' + tone);
                    });
                });

                if (labelInput) labelInput.addEventListener('input', syncStage);
                if (showBrandInput) showBrandInput.addEventListener('change', syncStage);
            })();
        </script>
    @elseif ($aba === 'aparencia')
        <x-ui.card title="Telas de Acesso & Preview"
            subtitle="Login, Cadastro e Recuperar Senha com fundo limpo (sem linhas ou grades), paleta verde/preto/branco e suporte a Claro/Escuro.">
            <div class="d-flex flex-wrap gap-2">
                <x-ui.button variant="soft-primary" size="sm" :href="route('login')" target="_blank" rel="noopener" icon="fa-solid fa-right-to-bracket">
                    Visualizar tela de Login
                </x-ui.button>
                <x-ui.button variant="ghost" size="sm" :href="route('register')" target="_blank" rel="noopener" icon="fa-solid fa-user-plus">
                    Visualizar Cadastro
                </x-ui.button>
                <x-ui.button variant="ghost" size="sm" :href="route('password.request')" target="_blank" rel="noopener" icon="fa-solid fa-key">
                    Visualizar Recuperar Senha
                </x-ui.button>
            </div>
        </x-ui.card>
    @elseif ($aba === 'boas-vindas')
        <x-ui.card title="Página de Boas‑vindas (Vitrine)"
            subtitle="Vitrine pública otimizada com bundle leve, logo transparente e acesso direto aos planos.">
            <x-ui.button variant="primary" size="sm" :href="route('welcome')" target="_blank" rel="noopener" icon="fa-solid fa-globe">
                Abrir página inicial pública
            </x-ui.button>
        </x-ui.card>
    @elseif ($aba === 'precos')
        <x-ui.card title="Tabela de Preços Comercial"
            subtitle="Edite valores, estrelas, ícones, limites e recursos liberados por plano em tempo real.">
            <div class="d-flex flex-wrap gap-2">
                <x-ui.button variant="primary" size="sm" :href="route('platform.plans.index')" icon="fa-solid fa-tags">
                    Gerenciar planos comerciais
                </x-ui.button>
                <x-ui.button variant="ghost" size="sm" :href="route('plans.index')" target="_blank" rel="noopener" icon="fa-solid fa-eye">
                    Ver tabela pública de preços
                </x-ui.button>
            </div>
        </x-ui.card>
    @else
        <x-ui.card title="Rodapé & Identidade Visual"
            subtitle="Personalize a marca da empresa (upload drag‑and‑drop com limpeza de EXIF), contato e preferências.">
            <x-ui.button variant="primary" size="sm" :href="route('settings.index')" icon="fa-solid fa-sliders">
                Abrir Configurações & Marca
            </x-ui.button>
        </x-ui.card>
    @endif
</x-layouts.app>
