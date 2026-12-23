<x-layouts.app
    title="CMS & Site Público"
    subtitle="Controle visual do Preloader com 9 animações, telas de acesso, vitrine, preços e identidade da plataforma."
    :trilha="['Administração & Sistema' => route('platform.cms.index'), $abas[$aba] => null]"
    modulo="governanca"
>
    <div class="nf-cms-head">
        <div><p class="nf-cms-eyebrow mb-0">Administração · CMS &amp; Identidade</p>
        <h2 class="nf-cms-title">Gerenciador do Site e Telas de Acesso</h2>
        <p class="nf-cms-sub mb-0">Personalize boas-vindas, apresentação, planos de preços, rodapé e as telas login, cadastro e recuperação com preview ao vivo.</p></div>
        <div class="nf-cms-actions"><span class="nf-cms-sync">Sincronizado com o banco</span>
        <form method="POST" action="{{ route('platform.cms.restore', $aba) }}" onsubmit="return confirm('Restaurar o padrão desta aba?')">@csrf<button class="btn btn-link" type="submit">Restaurar padrão</button></form>
        <button class="btn btn-primary rounded-pill px-4" type="submit" form="nf-cms-form">Salvar alterações</button></div>
    </div>
    <ul class="nav nav-pills nf-cms-tabs mb-3" role="tablist">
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
        <form id="nf-cms-form" method="POST" action="{{ route('platform.cms.preloader.update') }}" data-nf-guard novalidate>
            @csrf
            @method('PUT')

            <div class="row g-3 nf-cms-preloader-grid">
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
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-nf-stage-tone="dark" aria-pressed="true">Fundo Escuro</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-nf-stage-tone="light" aria-pressed="false">Fundo Claro</button>
                        </div>

                        <div id="nf-cms-stage-box" class="nf-preloader-preview-box">
                            <x-ui.preloader-variant
                                id="nf-cms-stage"
                                :variant="old('variant', $preloader['variant'])"
                                mode="full"
                                tone="dark"
                                :label="old('label', $preloader['label'])"
                                :showBrand="(bool) old('show_brand', $preloader['show_brand'])" :speed="old('speed', $preloader['speed'] ?? 100)"
                            />
                        </div>
                        <p id="nf-cms-enabled-status" class="small text-muted mt-2 mb-0" role="status"></p>

                        <div class="mt-3">
                            <x-ui.input label="Mensagem personalizada" name="label" id="nf-cms-label"
                                :value="old('label', $preloader['label'])" required
                                placeholder="Carregando ambiente operacional…" />

                            <div class="form-check form-switch mb-2">
                                <input type="hidden" name="show_brand" value="0">
                                <input class="form-check-input" type="checkbox" name="show_brand" value="1"
                                    id="nf-cms-show-brand" @checked(old('show_brand', $preloader['show_brand']))>
                                <label class="form-check-label" for="nf-cms-show-brand">Exibir marca transparente no centro</label>
                            </div>

                            <div class="form-check form-switch mb-3">
                                <input type="hidden" name="enabled" value="0">
                                <input class="form-check-input" type="checkbox" name="enabled" value="1"
                                    id="nf-cms-enabled" @checked(old('enabled', $preloader['enabled']))>
                                <label class="form-check-label" for="nf-cms-enabled">Preloader ativo nas transições</label>
                            </div>

                            <label class="form-label" for="nf-cms-speed">Velocidade da animação</label>
                            <div class="nf-slider mb-3"><input type="range" name="speed" id="nf-cms-speed" min="25" max="200" step="5" value="{{ old('speed', $preloader['speed'] ?? 100) }}"><output id="nf-cms-speed-out">{{ old('speed', $preloader['speed'] ?? 100) }}%</output></div>
                            <div class="d-grid gap-2">
                                <button type="button" class="btn btn-outline-secondary" id="nf-cms-test-fullscreen">
                                    <i class="fa-solid fa-expand" aria-hidden="true"></i>
                                    Testar em tela cheia (2s)
                                </button>
                                <x-ui.button type="submit" variant="primary" icon="fa-solid fa-floppy-disk" data-loading="false">Salvar Preloader no banco</x-ui.button>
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
                const enabledInput = document.getElementById('nf-cms-enabled');
                const enabledStatus = document.getElementById('nf-cms-enabled-status');

                function syncStage() {
                    if (!stage || !input) return;
                    const variant = input.value;
                    stage.className = stage.className.replace(/nf-preloader--(orbital-gold|hex-pulse|gold-bars|prism-orbit|shimmer-bar|morph-rings|coin-flip|radar-sweep|halo-breath)/g, 'nf-preloader--' + variant);
                    const lbl = stage.querySelector('.nf-preloader-label');
                    if (lbl && labelInput) { lbl.textContent = labelInput.value; lbl.hidden = labelInput.value.trim() === ''; }
                    const brand = stage.querySelector('.nf-preloader-brand');
                    if (brand && showBrandInput) brand.hidden = !showBrandInput.checked;
                    const ativo = !enabledInput || enabledInput.checked;
                    stage.style.opacity = ativo ? '1' : '.35';
                    stage.style.filter = ativo ? '' : 'grayscale(1)';
                    if (enabledStatus) enabledStatus.textContent = ativo ? 'Preloader ativo: aparece nas transições de tela.' : 'Preloader desativado: não aparece nas transições (preview apenas ilustrativo).';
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
                        document.querySelectorAll('[data-nf-stage-tone]').forEach((b) => b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'));
                    });
                });

                if (labelInput) labelInput.addEventListener('input', syncStage);
                if (showBrandInput) showBrandInput.addEventListener('change', syncStage);
                if (enabledInput) enabledInput.addEventListener('change', syncStage);
                syncStage();
                const speed=document.getElementById('nf-cms-speed');if(speed)speed.addEventListener('input',()=>{document.getElementById('nf-cms-speed-out').textContent=speed.value+'%';document.querySelectorAll('.nf-preloader').forEach((el)=>el.style.setProperty('--nf-preloader-speed',speed.value/100));});

                const testBtn = document.getElementById('nf-cms-test-fullscreen');
                if (testBtn && stage) {
                    testBtn.addEventListener('click', () => {
                        const prev = document.getElementById('nf-cms-fs-preview');
                        if (prev) prev.remove();
                        const overlay = document.createElement('div');
                        overlay.id = 'nf-cms-fs-preview';
                        overlay.className = 'nf-loading-overlay';
                        overlay.setAttribute('role', 'status');
                        overlay.setAttribute('aria-live', 'polite');
                        overlay.style.cssText = 'position:fixed;inset:0;z-index:9999;display:grid;place-items:center;';
                        const clone = stage.cloneNode(true);
                        clone.removeAttribute('id');
                        clone.style.opacity = '1';
                        clone.style.filter = '';
                        clone.style.width = '100%';
                        clone.style.height = '100%';
                        if (speed) clone.style.setProperty('--nf-preloader-speed', speed.value / 100);
                        overlay.appendChild(clone);
                        document.body.appendChild(overlay);
                        window.setTimeout(() => overlay.remove(), 2000);
                    });
                }
            })();
        </script>
    @else
        <form id="nf-cms-form" method="POST" action="{{ route('platform.cms.section.update', $aba) }}" enctype="multipart/form-data" data-nf-guard novalidate>
            @csrf
            @method('PUT')
            @if ($aba === 'acesso')
                @include('platform.cms.acesso')
            @else
            <x-ui.card :title="$abas[$aba]" subtitle="Salvar publica imediatamente no site público e nas telas de acesso. Uploads até 512 KB ficam no banco (disco de produção é efêmero).">
                <div class="row g-3 nf-cms-fields">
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
            @endif
        </form>

        @if ($aba === 'rodape')
            <x-ui.card title="Preview OG/SEO" class="mt-3" subtitle="Como o site aparece ao compartilhar o link.">
                <strong>{{ $site['og_title'] }}</strong>
                <p class="mb-1">{{ $site['og_description'] }}</p>
                @if ($site['og_image'])<img src="{{ $site['og_image'] }}" alt="Imagem OG" style="max-width:480px;width:100%;border-radius:.5rem">@endif
            </x-ui.card>
        @endif
    @endif
</x-layouts.app>
