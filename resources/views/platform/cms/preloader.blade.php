@php
    $varianteAtual = (string) old('variant', $preloader['variant']);
    $labelAtual = (string) old('label', $preloader['label']);
    $showBrandAtual = (bool) old('show_brand', $preloader['show_brand']);
    $enabledAtual = (bool) old('enabled', $preloader['enabled']);
    $speedAtual = (int) old('speed', $preloader['speed'] ?? 100);
    $logoSizeAtual = (int) old('logo_size', $preloader['logo_size'] ?? 48);
    $bgModeAtual = (string) old('bg_mode', $preloader['bg_mode'] ?? 'gradient');
    $bgColor1Atual = (string) old('bg_color_1', $preloader['bg_color_1'] ?? '#05160c');
    $bgColor2Atual = (string) old('bg_color_2', $preloader['bg_color_2'] ?? '#000000');
    $bgAngleAtual = (int) old('bg_angle', $preloader['bg_angle'] ?? 160);
    $textToneAtual = (string) old('text_tone', $preloader['text_tone'] ?? 'light');
    if (! in_array($textToneAtual, ['light', 'dark'], true)) {
        $textToneAtual = 'light';
    }
    $preloaderBgCss = \App\Support\PreloaderCatalog::backgroundCss([
        'bg_mode' => $bgModeAtual,
        'bg_color_1' => $bgColor1Atual,
        'bg_color_2' => $bgColor2Atual,
        'bg_angle' => $bgAngleAtual,
    ]);

    $emblemSizeAtual = (int) old('emblem_size', $site['emblem_size'] ?? 340);
    $authBgModeAtual = (string) old('auth_bg_mode', $site['auth_bg_mode'] ?? 'preset');
    $authBgColor1Atual = (string) old('auth_bg_color_1', $site['auth_bg_color_1'] ?? '#05160c');
    $authBgColor2Atual = (string) old('auth_bg_color_2', $site['auth_bg_color_2'] ?? '#000000');
    $authBgAngleAtual = (int) old('auth_bg_angle', $site['auth_bg_angle'] ?? 160);
    $authToneAtual = (string) old('auth_tone', $site['auth_tone'] ?? 'escuro');
    $authCustomBgCss = \App\Support\SiteContent::authBackgroundCss([
        'auth_bg_mode' => $authBgModeAtual,
        'auth_bg_color_1' => $authBgColor1Atual,
        'auth_bg_color_2' => $authBgColor2Atual,
        'auth_bg_angle' => (string) $authBgAngleAtual,
    ]);
    $logoPadrao = asset('img/logo-nexus-480.png');
    $logoPreview = ($site['logo_url'] ?? '') !== '' ? $site['logo_url'] : $logoPadrao;
    $emblemPreview = match ($site['emblem_source'] ?? 'logo') {
        'imagem' => ($site['emblem_image'] ?? '') !== '' ? $site['emblem_image'] : $logoPreview,
        'oficial' => $logoPadrao,
        default => $logoPreview,
    };

    $swatches = [
        ['Ônix Sólido', 'solid', '#080b09', '#080b09', 160, '#080b09'],
        ['Verde Profundo', 'solid', '#05160c', '#05160c', 160, '#05160c'],
        ['Esmeralda', 'solid', '#14532d', '#14532d', 160, '#14532d'],
        ['Ardósia', 'solid', '#151d1a', '#151d1a', 160, '#151d1a'],
        ['Marfim Claro', 'solid', '#eef7ee', '#eef7ee', 160, '#eef7ee'],
        ['Degradê Esmeralda', 'gradient', '#14532d', '#000000', 160, 'linear-gradient(160deg,#14532d,#000000)'],
        ['Degradê Floresta', 'gradient', '#0b3b20', '#020a06', 165, 'linear-gradient(165deg,#0b3b20,#020a06)'],
        ['Degradê Aurora', 'gradient', '#1c6b28', '#052e16', 145, 'linear-gradient(145deg,#1c6b28,#052e16)'],
        ['Degradê Menta', 'gradient', '#e5f5ea', '#c8e8d3', 160, 'linear-gradient(160deg,#e5f5ea,#c8e8d3)'],
    ];
@endphp

<div class="nf-cms-grid nf-cms-grid--preloader" data-nf-cms-preloader>
    <div class="nf-cms-stack">
        <section class="nf-cms-card">
            <div class="nf-cms-card-head">
                <div>
                    <h3>12 animações oficiais do Preloader</h3>
                    <p class="nf-cms-hint mb-0">Clique em uma animação para selecioná-la. Todas usam a marca transparente oficial do NEXUS-FIELD.</p>
                </div>
            </div>

            <input type="hidden" name="variant" id="nf-cms-variant" value="{{ $varianteAtual }}">

            <div class="nf-preloader-grid-3" id="nf-preloader-grid">
                @foreach ($variantes as $slug => $meta)
                    @php($ativo = $varianteAtual === $slug)
                    <button type="button"
                        class="nf-preloader-option text-start{{ $ativo ? ' is-active' : '' }}"
                        data-nf-pick-variant="{{ $slug }}"
                        data-nf-pick-name="{{ $meta['nome'] }}"
                        aria-pressed="{{ $ativo ? 'true' : 'false' }}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <span class="nf-preloader-opt-title">{{ $meta['nome'] }}</span>
                            <span class="nf-preloader-badge" @unless($ativo) hidden @endunless>ATIVO</span>
                        </div>

                        <div class="nf-preloader-thumb">
                            <x-ui.preloader-variant
                                :variant="$slug"
                                mode="compact"
                                tone="dark"
                                :label="''"
                                :showBrand="true"
                                :speed="$speedAtual"
                            />
                        </div>

                        <p class="nf-preloader-tag mb-1 mt-2">{{ $meta['tag'] ?? 'ANIMAÇÃO OFICIAL' }}</p>
                        <p class="nf-cms-hint small mb-0">{{ $meta['descricao'] }}</p>
                    </button>
                @endforeach
            </div>
        </section>

        <section class="nf-cms-card">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Mensagem e Identidade do Preloader</h3>
                    <p class="nf-cms-hint mb-0">Defina o texto exibido durante transições, visibilidade da marca e velocidade da animação.</p>
                </div>
            </div>

            <x-ui.input label="Texto exibido durante o carregamento global" name="label" id="nf-cms-label"
                :value="$labelAtual" required
                placeholder="Carregando ambiente operacional…" />

            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <div class="nf-switch-card">
                        <div class="form-check form-switch m-0">
                            <input type="hidden" name="show_brand" value="0">
                            <input class="form-check-input" type="checkbox" name="show_brand" value="1"
                                id="nf-cms-show-brand" @checked($showBrandAtual)>
                            <label class="form-check-label fw-semibold" for="nf-cms-show-brand">Exibir marca transparente no centro</label>
                        </div>
                        <small class="nf-cms-hint d-block mt-1">Mostra ou oculta o emblema oficial dentro do anel animado.</small>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="nf-switch-card">
                        <div class="form-check form-switch m-0">
                            <input type="hidden" name="enabled" value="0">
                            <input class="form-check-input" type="checkbox" name="enabled" value="1"
                                id="nf-cms-enabled" @checked($enabledAtual)>
                            <label class="form-check-label fw-semibold" for="nf-cms-enabled">Preloader ativo nas transições</label>
                        </div>
                        <small class="nf-cms-hint d-block mt-1">Quando desativado, as páginas abrem sem overlay de carregamento.</small>
                    </div>
                </div>
            </div>

            <div class="nf-slider-field mt-3">
                <div class="nf-slider-head">
                    <label class="form-label mb-0" for="nf-cms-speed">Velocidade da animação</label>
                    <div class="nf-slider-num-wrap">
                        <input type="number" class="form-control form-control-sm nf-slider-num" id="num-nf-cms-speed" min="25" max="200" step="5" value="{{ $speedAtual }}" data-nf-sync-range="nf-cms-speed" aria-label="Velocidade da animação em porcentagem">
                        <span class="nf-slider-unit">%</span>
                    </div>
                </div>
                <input type="range" class="nf-range" name="speed" id="nf-cms-speed" min="25" max="200" step="5" value="{{ $speedAtual }}" data-nf-sync-num="num-nf-cms-speed">
            </div>
        </section>

        <section class="nf-cms-card">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Logo das Telas de Acesso &amp; Fundo (Cor Sólida e Degradê)</h3>
                    <p class="nf-cms-hint mb-0">Controle o tamanho real da logo em Login, Cadastro, Recuperar Senha e no Preloader, usando somente cores sólidas e degradês limpos (zero linhas ou grades).</p>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-reset-preloader-visual>Restaurar tamanhos</button>
            </div>

            <div class="nf-sliders-stack">
                <div class="nf-slider-field">
                    <div class="nf-slider-head">
                        <label class="form-label mb-0" for="nf-cms-emblem-size">Tamanho da logo (Login, Cadastro e Recuperar Senha)</label>
                        <div class="nf-slider-num-wrap">
                            <input type="number" class="form-control form-control-sm nf-slider-num" id="num-nf-cms-emblem-size" min="80" max="500" step="4" value="{{ $emblemSizeAtual }}" data-nf-sync-range="nf-cms-emblem-size" aria-label="Tamanho da logo nas telas de acesso em pixels">
                            <span class="nf-slider-unit">px</span>
                        </div>
                    </div>
                    <input type="range" class="nf-range" name="emblem_size" id="nf-cms-emblem-size" min="80" max="500" step="4" value="{{ $emblemSizeAtual }}" data-nf-sync-num="num-nf-cms-emblem-size">
                </div>

                <div class="nf-slider-field">
                    <div class="nf-slider-head">
                        <label class="form-label mb-0" for="nf-cms-logo-size">Tamanho da logo no Preloader</label>
                        <div class="nf-slider-num-wrap">
                            <input type="number" class="form-control form-control-sm nf-slider-num" id="num-nf-cms-logo-size" min="24" max="140" step="2" value="{{ $logoSizeAtual }}" data-nf-sync-range="nf-cms-logo-size" aria-label="Tamanho da logo no Preloader em pixels">
                            <span class="nf-slider-unit">px</span>
                        </div>
                    </div>
                    <input type="range" class="nf-range" name="logo_size" id="nf-cms-logo-size" min="24" max="140" step="2" value="{{ $logoSizeAtual }}" data-nf-sync-num="num-nf-cms-logo-size">
                </div>
            </div>

            <hr class="my-4 border-nf-line">

            <div class="mb-3">
                <p class="form-label mb-2">Fundo do Preloader</p>
                <div class="nf-seg" role="radiogroup" aria-label="Tipo de fundo do Preloader">
                    <label><input type="radio" name="bg_mode" value="solid" @checked($bgModeAtual === 'solid')>Cor sólida</label>
                    <label><input type="radio" name="bg_mode" value="gradient" @checked($bgModeAtual === 'gradient')>Degradê</label>
                </div>
            </div>

            <div class="row g-3 align-items-end">
                <div class="col-sm-6 col-md-4">
                    <label class="form-label" for="nf-cms-bg-color-1">Cor principal / sólida</label>
                    <div class="nf-color-combo">
                        <input class="form-control form-control-color" type="color" id="nf-cms-bg-color-1" name="bg_color_1" value="{{ $bgColor1Atual }}" data-nf-color-picker="nf-cms-bg-color-1-hex">
                        <input class="form-control font-monospace" type="text" id="nf-cms-bg-color-1-hex" value="{{ $bgColor1Atual }}" maxlength="7" data-nf-color-hex="nf-cms-bg-color-1" aria-label="Hexadecimal da cor principal do Preloader">
                    </div>
                </div>
                <div class="col-sm-6 col-md-4" data-nf-bg-gradient-only @if($bgModeAtual === 'solid') hidden @endif>
                    <label class="form-label" for="nf-cms-bg-color-2">Cor final do degradê</label>
                    <div class="nf-color-combo">
                        <input class="form-control form-control-color" type="color" id="nf-cms-bg-color-2" name="bg_color_2" value="{{ $bgColor2Atual }}" data-nf-color-picker="nf-cms-bg-color-2-hex">
                        <input class="form-control font-monospace" type="text" id="nf-cms-bg-color-2-hex" value="{{ $bgColor2Atual }}" maxlength="7" data-nf-color-hex="nf-cms-bg-color-2" aria-label="Hexadecimal da cor final do degradê do Preloader">
                    </div>
                </div>
                <div class="col-md-4" data-nf-bg-gradient-only @if($bgModeAtual === 'solid') hidden @endif>
                    <div class="nf-slider-field">
                        <div class="nf-slider-head">
                            <label class="form-label mb-0" for="nf-cms-bg-angle">Ângulo</label>
                            <div class="nf-slider-num-wrap">
                                <input type="number" class="form-control form-control-sm nf-slider-num" id="num-nf-cms-bg-angle" min="0" max="360" step="5" value="{{ $bgAngleAtual }}" data-nf-sync-range="nf-cms-bg-angle" aria-label="Ângulo do degradê do Preloader em graus">
                                <span class="nf-slider-unit">°</span>
                            </div>
                        </div>
                        <input type="range" class="nf-range" name="bg_angle" id="nf-cms-bg-angle" min="0" max="360" step="5" value="{{ $bgAngleAtual }}" data-nf-sync-num="num-nf-cms-bg-angle">
                    </div>
                </div>
            </div>

            <div class="mt-3">
                <p class="form-label mb-2">Atalhos rápidos (paleta NEXUS-FIELD)</p>
                <div class="nf-bg-swatches">
                    @foreach ($swatches as [$sLabel, $sMode, $sC1, $sC2, $sAngle, $sPreview])
                        <button type="button" class="nf-bg-swatch-btn"
                            data-nf-bg-swatch
                            data-mode="{{ $sMode }}"
                            data-c1="{{ $sC1 }}"
                            data-c2="{{ $sC2 }}"
                            data-angle="{{ $sAngle }}">
                            <span class="nf-bg-swatch-dot" style="background:{{ $sPreview }}" aria-hidden="true"></span>
                            <span>{{ $sLabel }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            <hr class="my-4 border-nf-line">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <p class="form-label mb-0">Fundo das Telas de Acesso (Login, Cadastro e Recuperar Senha)</p>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-sync-bg-to-auth>
                    <i class="fa-solid fa-copy me-1" aria-hidden="true"></i>
                    Copiar cores do Preloader
                </button>
            </div>

            <div class="nf-seg mb-3" role="radiogroup" aria-label="Tipo de fundo das telas de acesso">
                <label><input type="radio" name="auth_bg_mode" value="preset" @checked($authBgModeAtual === 'preset')>Preset do tema</label>
                <label><input type="radio" name="auth_bg_mode" value="solid" @checked($authBgModeAtual === 'solid')>Cor sólida</label>
                <label><input type="radio" name="auth_bg_mode" value="gradient" @checked($authBgModeAtual === 'gradient')>Degradê</label>
            </div>

            <div data-nf-auth-bg-custom @if($authBgModeAtual === 'preset') hidden @endif>
                <div class="row g-3 align-items-end">
                    <div class="col-sm-6 col-md-4">
                        <label class="form-label" for="nf-cms-auth-bg-color-1">Cor principal / sólida</label>
                        <div class="nf-color-combo">
                            <input class="form-control form-control-color" type="color" id="nf-cms-auth-bg-color-1" name="auth_bg_color_1" value="{{ $authBgColor1Atual }}" data-nf-color-picker="nf-cms-auth-bg-color-1-hex">
                            <input class="form-control font-monospace" type="text" id="nf-cms-auth-bg-color-1-hex" value="{{ $authBgColor1Atual }}" maxlength="7" data-nf-color-hex="nf-cms-auth-bg-color-1" aria-label="Hexadecimal da cor principal das telas de acesso">
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-4" data-nf-auth-bg-gradient-only @if($authBgModeAtual === 'solid') hidden @endif>
                        <label class="form-label" for="nf-cms-auth-bg-color-2">Cor final do degradê</label>
                        <div class="nf-color-combo">
                            <input class="form-control form-control-color" type="color" id="nf-cms-auth-bg-color-2" name="auth_bg_color_2" value="{{ $authBgColor2Atual }}" data-nf-color-picker="nf-cms-auth-bg-color-2-hex">
                            <input class="form-control font-monospace" type="text" id="nf-cms-auth-bg-color-2-hex" value="{{ $authBgColor2Atual }}" maxlength="7" data-nf-color-hex="nf-cms-auth-bg-color-2" aria-label="Hexadecimal da cor final do degradê das telas de acesso">
                        </div>
                    </div>
                    <div class="col-md-4" data-nf-auth-bg-gradient-only @if($authBgModeAtual === 'solid') hidden @endif>
                        <div class="nf-slider-field">
                            <div class="nf-slider-head">
                                <label class="form-label mb-0" for="nf-cms-auth-bg-angle">Ângulo</label>
                                <div class="nf-slider-num-wrap">
                                    <input type="number" class="form-control form-control-sm nf-slider-num" id="num-nf-cms-auth-bg-angle" min="0" max="360" step="5" value="{{ $authBgAngleAtual }}" data-nf-sync-range="nf-cms-auth-bg-angle" aria-label="Ângulo do degradê das telas de acesso em graus">
                                    <span class="nf-slider-unit">°</span>
                                </div>
                            </div>
                            <input type="range" class="nf-range" name="auth_bg_angle" id="nf-cms-auth-bg-angle" min="0" max="360" step="5" value="{{ $authBgAngleAtual }}" data-nf-sync-num="num-nf-cms-auth-bg-angle">
                        </div>
                    </div>
                </div>

                <div class="mt-3">
                    <p class="form-label mb-2">Contraste do texto na capa</p>
                    <div class="nf-seg" role="radiogroup" aria-label="Contraste do texto na capa das telas de acesso">
                        <label><input type="radio" name="auth_tone" value="escuro" @checked($authToneAtual === 'escuro')>Texto claro (fundo escuro)</label>
                        <label><input type="radio" name="auth_tone" value="claro" @checked($authToneAtual === 'claro')>Texto escuro (fundo claro)</label>
                        <label><input type="radio" name="auth_tone" value="auto" @checked($authToneAtual === 'auto')>Automático</label>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <aside class="nf-cms-card nf-cms-preview" aria-label="Preview ao vivo do Preloader">
        <div class="nf-cms-card-head mb-2">
            <div>
                <h3 class="mb-1">Preview ao Vivo do Preloader</h3>
                <p class="nf-cms-hint mb-0">Simulação real com tamanho da logo, cor sólida ou degradê antes de salvar.</p>
            </div>
        </div>

        <input type="hidden" name="text_tone" id="nf-cms-text-tone" value="{{ $textToneAtual }}">

        <div class="d-flex gap-2 mb-2" role="group" aria-label="Contraste do texto do palco">
            <button type="button"
                class="btn btn-sm rounded-pill flex-fill {{ $textToneAtual === 'light' ? 'btn-primary' : 'btn-outline-secondary' }}"
                data-nf-text-tone="light"
                aria-pressed="{{ $textToneAtual === 'light' ? 'true' : 'false' }}">Texto Claro</button>
            <button type="button"
                class="btn btn-sm rounded-pill flex-fill {{ $textToneAtual === 'dark' ? 'btn-primary' : 'btn-outline-secondary' }}"
                data-nf-text-tone="dark"
                aria-pressed="{{ $textToneAtual === 'dark' ? 'true' : 'false' }}">Texto Escuro</button>
        </div>

        <div id="nf-cms-contrast-hint" class="nf-cms-contrast-hint" role="alert" hidden>
            <span id="nf-cms-contrast-msg">O contraste do texto está baixo para o fundo atual.</span>
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill align-self-start" data-nf-fix-contrast>
                Ajustar fundo automaticamente
            </button>
        </div>

        <div id="nf-cms-stage-box" class="nf-preloader-preview-box">
            <x-ui.preloader-variant
                id="nf-cms-stage"
                :variant="$varianteAtual"
                mode="full"
                :tone="$textToneAtual === 'dark' ? 'light' : 'dark'"
                :label="$labelAtual"
                :showBrand="$showBrandAtual"
                :speed="$speedAtual"
                :logoSize="$logoSizeAtual"
                :bgStyle="$preloaderBgCss"
            />
        </div>

        <p id="nf-cms-enabled-status" class="nf-cms-hint small mt-3 mb-3" role="status"></p>

        <div class="mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h4 class="h6 fw-bold mb-0">Prévia — Login, Cadastro e Recuperar</h4>
                <span class="nf-dim" id="nf-preloader-emblem-readout">{{ $emblemSizeAtual }} px</span>
            </div>
            <div id="nf-preloader-auth-preview"
                class="nf-auth-mini-preview nf-auth-preset-{{ $site['auth_background_preset'] ?? 'padrao' }} nf-auth-tone-{{ $authToneAtual }}"
                @if($authCustomBgCss !== null) style="background:{{ $authCustomBgCss }}" @endif>
                <img id="nf-preloader-auth-logo"
                    src="{{ $emblemPreview }}"
                    alt="Prévia da logo nas telas de acesso"
                    style="width:{{ max(44, round($emblemSizeAtual * 0.42)) }}px">
                <div class="nf-auth-mini-meta">
                    <span class="nf-auth-mini-pill" id="nf-preloader-auth-bg-label">
                        {{ $authBgModeAtual === 'solid' ? 'Cor sólida' : ($authBgModeAtual === 'gradient' ? 'Degradê' : 'Preset do tema') }}
                    </span>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-2 justify-content-center">
                <a href="{{ route('platform.cms.preview', 'login') }}" target="_blank" rel="noopener" class="small fw-semibold text-decoration-none">Login</a>
                <span class="nf-cms-hint">·</span>
                <a href="{{ route('platform.cms.preview', 'cadastro') }}" target="_blank" rel="noopener" class="small fw-semibold text-decoration-none">Cadastro</a>
                <span class="nf-cms-hint">·</span>
                <a href="{{ route('platform.cms.preview', 'recuperar') }}" target="_blank" rel="noopener" class="small fw-semibold text-decoration-none">Recuperar Senha</a>
            </div>
        </div>

        <div class="d-grid gap-2">
            <button type="button" class="btn btn-outline-secondary rounded-pill" id="nf-cms-test-fullscreen">
                <i class="fa-solid fa-expand me-1" aria-hidden="true"></i>
                Testar em tela cheia (2s)
            </button>
            <button type="submit" class="btn btn-primary rounded-pill">
                <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                Salvar Preloader no banco
            </button>
        </div>
    </aside>
</div>
