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
    @else
        <form method="POST" action="{{ route('platform.cms.section.update', $aba) }}" enctype="multipart/form-data" data-nf-guard novalidate>
            @csrf
            @method('PUT')
            <x-ui.card :title="$abas[$aba]" subtitle="Salvar publica imediatamente no site público e nas telas de acesso. Uploads até 512 KB ficam no banco (disco de produção é efêmero).">
                <div class="row g-3">
                    @foreach ($campos as $campo)
                        <div class="col-12 col-md-6">
                            @if (in_array($campo, $toggles, true))
                                <div class="form-check form-switch mt-4">
                                    <input class="form-check-input" type="checkbox" name="{{ $campo }}" value="1" id="cms-{{ $campo }}" @checked(old($campo, $site[$campo] ?? '1') === '1')>
                                    <label class="form-check-label" for="cms-{{ $campo }}">{{ $rotulos[$campo] ?? $campo }}</label>
                                </div>
                            @elseif (isset($opcoes[$campo]))
                                <label class="form-label" for="cms-{{ $campo }}">{{ $rotulos[$campo] ?? $campo }}</label>
                                <select class="form-select" name="{{ $campo }}" id="cms-{{ $campo }}">
                                    @foreach ($opcoes[$campo] as $valor => $texto)<option value="{{ $valor }}" @selected(old($campo, $site[$campo] ?? '') === $valor)>{{ $texto }}</option>@endforeach
                                </select>
                            @elseif (in_array($campo, $longos, true))
                                <x-ui.textarea :label="$rotulos[$campo] ?? $campo" :name="$campo" :value="old($campo, $site[$campo] ?? '')" rows="3" />
                            @else
                                <x-ui.input :label="$rotulos[$campo] ?? $campo" :name="$campo"
                                    :type="in_array($campo, ['primary_color','plans_theme_color'], true) ? 'color' : 'text'"
                                    :value="old($campo, $site[$campo] ?? '')" />
                            @endif
                        </div>
                    @endforeach
                    @foreach ($uploads as $nome => $rotulo)
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="cms-{{ $nome }}">{{ $rotulo }} (máx. 512 KB)</label>
                            <input class="form-control" type="file" name="{{ $nome }}" id="cms-{{ $nome }}" accept="image/png,image/jpeg,image/webp,image/svg+xml">
                        </div>
                    @endforeach
                </div>
                @if ($aba === 'precos' && $planosCms->isNotEmpty())
                    <hr><h3 class="h5">Planos editáveis (valores existentes)</h3>
                    @foreach ($planosCms as $plano)
                        <div class="row g-2 align-items-end mb-2">
                            <div class="col-md-3"><label class="form-label">Nome</label><input class="form-control" name="planos[{{ $plano->id }}][name]" value="{{ old('planos.'.$plano->id.'.name', $plano->name) }}"></div>
                            <div class="col-md-4"><label class="form-label">Descrição</label><input class="form-control" name="planos[{{ $plano->id }}][description]" value="{{ old('planos.'.$plano->id.'.description', $plano->description) }}"></div>
                            <div class="col-md-2"><label class="form-label">Preço mensal (R$)</label><input class="form-control" type="number" step="0.01" min="0" name="planos[{{ $plano->id }}][price_monthly]" value="{{ old('planos.'.$plano->id.'.price_monthly', $plano->price_monthly) }}"></div>
                            <div class="col-md-1"><label class="form-label">Ordem</label><input class="form-control" type="number" name="planos[{{ $plano->id }}][sort_order]" value="{{ $plano->sort_order }}"></div>
                            <div class="col-md-2"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="planos[{{ $plano->id }}][is_active]" value="1" @checked($plano->is_active)><label class="form-check-label">Ativo</label></div></div>
                        </div>
                    @endforeach
                @endif
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <x-ui.button type="submit" variant="primary" icon="fa-solid fa-floppy-disk" data-loading="false">Salvar e publicar</x-ui.button>
                    @if ($aba === 'precos')
                        <x-ui.button variant="soft-primary" size="sm" :href="route('platform.plans.index')" icon="fa-solid fa-tags">Planos comerciais (valores)</x-ui.button>
                    @endif
                </div>
            </x-ui.card>
        </form>
        <form method="POST" action="{{ route('platform.cms.restore', $aba) }}" class="mt-2" onsubmit="return confirm('Restaurar os padrões desta aba?')">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-secondary">Restaurar padrões desta aba</button>
        </form>

        @if ($aba === 'acesso')
            <x-ui.card title="Preview embutido" class="mt-3" subtitle="Pré-visualização nesta página, sem sair do CMS. Formulários do preview são só para visualização.">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    @foreach (['login'=>'Visualizar tela de Login','cadastro'=>'Visualizar Cadastro','recuperar'=>'Visualizar Recuperar Senha'] as $tela => $rotulo)
                        <button type="button" class="btn btn-sm {{ $tela === 'login' ? 'btn-primary' : 'btn-outline-secondary' }}"
                            data-nf-preview-tela="{{ $tela }}" data-nf-preview-url="{{ route('platform.cms.preview', $tela) }}">{{ $rotulo }}</button>
                    @endforeach
                </div>
                <iframe id="nf-cms-preview" title="Pré-visualização da tela de acesso" src="{{ route('platform.cms.preview', 'login') }}"
                    style="width:100%;height:720px;border:1px solid var(--nf-line,#dee2e6);border-radius:.5rem" loading="lazy"></iframe>
                <script>
                    (function(){const f=document.getElementById('nf-cms-preview');document.querySelectorAll('[data-nf-preview-tela]').forEach(b=>b.addEventListener('click',()=>{if(f)f.src=b.dataset.nfPreviewUrl;document.querySelectorAll('[data-nf-preview-tela]').forEach(o=>{o.classList.toggle('btn-primary',o===b);o.classList.toggle('btn-outline-secondary',o!==b);});}));})();
                </script>
            </x-ui.card>
        @endif
        @if ($aba === 'rodape')
            <x-ui.card title="Preview OG/SEO" class="mt-3" subtitle="Como o site aparece ao compartilhar o link.">
                <strong>{{ $site['og_title'] }}</strong>
                <p class="mb-1">{{ $site['og_description'] }}</p>
                @if ($site['og_image'])<img src="{{ $site['og_image'] }}" alt="Imagem OG" style="max-width:480px;width:100%;border-radius:.5rem">@endif
            </x-ui.card>
        @endif
    @endif
</x-layouts.app>
