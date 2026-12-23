@php
    $v = fn (string $c, string $fallback = '') => (string) old($c, $site[$c] ?? $fallback);
    $seg = function (string $campo, array $opcoesCampo) use ($v): string {
        $atual = $v($campo);
        $html = '<div class="nf-seg" role="radiogroup" data-nf-seg="'.e($campo).'">';
        foreach ($opcoesCampo as $valor => $texto) {
            $checked = $atual === $valor ? ' checked' : '';
            $html .= '<label><input type="radio" name="'.e($campo).'" value="'.e($valor).'"'.$checked.'>'.e($texto).'</label>';
        }
        return $html.'</div>';
    };
    $slider = function (string $campo, string $rotulo, int $min, int $max, string $unidade, int $step = 1) use ($v): string {
        $val = (int) $v($campo, '0');
        return '<div class="nf-slider-field">'
            .'<div class="nf-slider-head"><label class="form-label mb-0" for="cms-'.e($campo).'">'.e($rotulo).'</label>'
            .'<div class="nf-slider-num-wrap"><input type="number" class="form-control form-control-sm nf-slider-num" id="num-'.e($campo).'" min="'.$min.'" max="'.$max.'" step="'.$step.'" value="'.$val.'" data-nf-sync-range="cms-'.e($campo).'" aria-label="'.e($rotulo).' (valor numérico)"><span class="nf-slider-unit">'.e($unidade).'</span></div></div>'
            .'<input type="range" class="nf-range" name="'.e($campo).'" id="cms-'.e($campo).'" min="'.$min.'" max="'.$max.'" step="'.$step.'" value="'.$val.'" data-nf-sync-num="num-'.e($campo).'">'
            .'</div>';
    };
    $presetsMeta = [
        'padrao' => ['Esmeralda Profunda', 'Degradê verde-esmeralda escuro.', 'linear-gradient(145deg,#14532d,#04140a)'],
        'gradiente' => ['Aurora Verde', 'Luz verde com alto contraste.', 'linear-gradient(145deg,#22c55e,#052e16)'],
        'floresta' => ['Floresta Densa', 'Camadas escuras em mata fechada.', 'linear-gradient(145deg,#0b3b20,#020a06)'],
        'ardosia' => ['Ardósia & Esmeralda', 'Grafite neutro com toque verde.', 'linear-gradient(145deg,#1b2420,#080b09)'],
        'escuro' => ['Ônix Sólido', 'Preto fosco limpo e minimalista.', 'linear-gradient(145deg,#121714,#000000)'],
        'obsidiana' => ['Obsidiana Noturna', 'Profundidade quase preta com halo.', 'linear-gradient(145deg,#090c0a,#030404)'],
        'claro' => ['Marfim Claro', 'Capa clara com texto grafite.', 'linear-gradient(145deg,#eef7ee,#d6ecd9)'],
        'menta' => ['Menta Serena', 'Superfície clara em verde suave.', 'linear-gradient(145deg,#e5f5ea,#c8e8d3)'],
    ];
    $logoPadrao = asset('img/logo-nexus-480.png');
    $logoPreview = $v('logo_url') ?: $logoPadrao;
    $coverPreview = $v('auth_cover_image');
    $emblemPreview = match ($v('emblem_source', 'logo')) {
        'imagem' => $v('emblem_image') ?: $logoPreview,
        'oficial' => $logoPadrao,
        default => $logoPreview,
    };
    $authBgModeAtual = $v('auth_bg_mode', 'preset');
    $authBgColor1Atual = $v('auth_bg_color_1', '#05160c');
    $authBgColor2Atual = $v('auth_bg_color_2', '#000000');
    $authBgAngleAtual = (int) $v('auth_bg_angle', '160');
    $authCustomBgCss = \App\Support\SiteContent::authBackgroundCss([
        'auth_bg_mode' => $authBgModeAtual,
        'auth_bg_color_1' => $authBgColor1Atual,
        'auth_bg_color_2' => $authBgColor2Atual,
        'auth_bg_angle' => (string) $authBgAngleAtual,
    ]);
@endphp

<div class="nf-cms-grid nf-cms-grid--split" data-nf-cms-acesso data-nf-default-logo="{{ $logoPadrao }}">
    <div class="nf-cms-stack">
        <section class="nf-cms-card">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Identidade Visual &amp; Uploads (Arrasta e Solta)</h3>
                    <p class="nf-cms-hint mb-0">Cada campo exibe a dimensão ideal e a prévia integral da imagem enviada sem cortes.</p>
                </div>
            </div>

            <div class="nf-uploads-stack">
                @foreach ([
                    ['upload_cover', 'remove_cover', 'auth_cover_image', 'CAPA LATERAL DAS TELAS DE ACESSO (LOGIN, CADASTRO E RECUPERAR SENHA)', '1200 × 1600 px (3:4 vertical)', 'PNG, JPG ou WebP · Máx. 512 KB', 'Se ficar vazio, é utilizado o painel institucional padrão do NEXUS-FIELD em verde e preto.', $v('auth_cover_image')],
                    ['upload_logo', 'remove_logo', 'logo_url', 'LOGOTIPO PERSONALIZADO DA PLATAFORMA', '512 × 512 px (1:1 quadrada)', 'PNG, JPG, WebP ou SVG · Máx. 512 KB', 'Opcional. Quando não enviada, permanece o emblema oficial transparente do NEXUS-FIELD.', $v('logo_url')],
                    ['upload_emblem', 'remove_emblem', 'emblem_image', 'EMBLEMA CENTRAL EXCLUSIVO', '512 × 512 px (1:1 quadrada)', 'PNG, JPG, WebP ou SVG · Máx. 512 KB', 'Usado quando a origem do logo central está definida como “Imagem exclusiva”.', $v('emblem_image')],
                ] as [$nomeInput, $flagRemover, $campoHidden, $titulo, $dim, $fmt, $nota, $atual])
                    <div class="nf-upload-row" data-nf-upload-block="{{ $campoHidden }}">
                        <div class="nf-upload-meta">
                            <p class="fw-bold small mb-1">{{ $titulo }}</p>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="nf-dim">{{ $dim }}</span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-danger nf-upload-remove" data-nf-remove-btn="{{ $campoHidden }}" @unless($atual) hidden @endunless>
                                    <i class="fa-solid fa-trash-can me-1" aria-hidden="true"></i>Remover imagem
                                </button>
                            </div>
                        </div>
                        <label class="nf-drop" data-nf-drop data-nf-target="{{ $campoHidden }}">
                            <input class="visually-hidden" type="file" name="{{ $nomeInput }}" accept="image/png,image/jpeg,image/webp,image/svg+xml" data-nf-drop-input>
                            <img src="{{ $atual }}" alt="Prévia atual" data-nf-drop-img @unless($atual) hidden @endunless>
                            <div class="nf-drop-empty" @if($atual) hidden @endif>
                                <i class="fa-solid fa-arrow-up-from-bracket d-block mb-2" aria-hidden="true"></i>
                                <strong class="d-block">Arraste e solte a imagem aqui ou clique para enviar</strong>
                                <span class="nf-cms-hint">Dimensão recomendada: <strong>{{ $dim }}</strong><br>{{ $fmt }}</span>
                            </div>
                        </label>
                        <p class="nf-cms-hint mt-2 mb-0">{{ $nota }}</p>
                        <input type="hidden" name="{{ $campoHidden }}" value="{{ $atual }}" data-nf-url-hidden="{{ $campoHidden }}">
                        <input type="hidden" name="{{ $flagRemover }}" value="0" data-nf-remove-flag="{{ $campoHidden }}">
                    </div>
                @endforeach
            </div>

            <div class="row g-3 mt-1 pt-3 border-top border-nf-line">
                <div class="col-md-4"><x-ui.input label="Nome da marca" name="brand_name" id="cms-brand_name" :value="$v('brand_name')" /></div>
                <div class="col-md-4"><x-ui.input label="Slogan / Tagline" name="brand_tagline" id="cms-brand_tagline" :value="$v('brand_tagline')" /></div>
                <div class="col-md-4">
                    <label class="form-label" for="cms-primary_color">Cor primária</label>
                    <div class="nf-color-combo">
                        <input class="form-control form-control-color" type="color" id="cms-primary_color" name="primary_color" value="{{ $v('primary_color', '#1c6b28') }}" data-nf-color-picker="cms-primary_color_hex">
                        <input class="form-control font-monospace" type="text" id="cms-primary_color_hex" value="{{ $v('primary_color', '#1c6b28') }}" maxlength="7" data-nf-color-hex="cms-primary_color" aria-label="Código hexadecimal da cor primária">
                    </div>
                </div>
            </div>
        </section>

        <section class="nf-cms-card">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Ajuste Preciso de Posição e Tamanho da Logo</h3>
                    <p class="nf-cms-hint mb-0">Configure tamanho em pixels, posicionamento e deslocamento X/Y com reflexo instantâneo no preview.</p>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-reset="brand">Resetar logo</button>
            </div>

            <p class="form-label mt-2">Posição nas telas de acesso (Login / Cadastro / Recuperação)</p>
            {!! $seg('brand_auth_position', $opcoes['brand_auth_position']) !!}

            <p class="form-label mt-3">Alinhamento horizontal</p>
            {!! $seg('brand_align', $opcoes['brand_align']) !!}

            <div class="nf-sliders-stack mt-3">
                {!! $slider('brand_logo_size', 'Tamanho da logo', 20, 96, 'px') !!}
                <div class="row g-3">
                    <div class="col-md-6">{!! $slider('brand_offset_x', 'Posição Horizontal (X)', -200, 200, 'px') !!}</div>
                    <div class="col-md-6">{!! $slider('brand_offset_y', 'Posição Vertical (Y)', -200, 200, 'px') !!}</div>
                </div>
            </div>

            <div class="form-check form-switch mt-3">
                <input type="hidden" name="brand_frame" value="nenhuma">
                <input class="form-check-input" type="checkbox" name="brand_frame" value="destaque" id="cms-brand_frame" @checked($v('brand_frame') === 'destaque')>
                <label class="form-check-label" for="cms-brand_frame">Exibir moldura verde ao redor do emblema da logo</label>
            </div>
        </section>

        <section class="nf-cms-card">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Logo Central da Capa (Emblema das Telas de Acesso)</h3>
                    <p class="nf-cms-hint mb-0">Manipule centralização, tamanho, opacidade, deslocamento, rotação e origem da marca central.</p>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-nf-reset="emblem">Centralizar / Resetar</button>
            </div>

            <div class="form-check form-switch mt-2 mb-3">
                <input type="hidden" name="emblem_visible" value="0">
                <input class="form-check-input" type="checkbox" name="emblem_visible" value="1" id="cms-emblem_visible" @checked($v('emblem_visible') === '1')>
                <label class="form-check-label" for="cms-emblem_visible">Exibir logo central no painel lateral das telas de acesso</label>
            </div>

            <p class="form-label">Origem do logo central</p>
            {!! $seg('emblem_source', $opcoes['emblem_source']) !!}

            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <p class="form-label">Alinhamento horizontal</p>
                    {!! $seg('emblem_align', $opcoes['emblem_align']) !!}
                </div>
                <div class="col-md-6">
                    <p class="form-label">Alinhamento vertical</p>
                    {!! $seg('emblem_align_v', $opcoes['emblem_align_v']) !!}
                </div>
            </div>

            <div class="nf-sliders-stack mt-3">
                {!! $slider('emblem_size', 'Tamanho da logo central', 80, 500, 'px') !!}
                {!! $slider('emblem_opacity', 'Opacidade (visibilidade)', 0, 100, '%') !!}
                <div class="row g-3">
                    <div class="col-md-6">{!! $slider('emblem_offset_x', 'Posição Horizontal (X)', -200, 200, 'px') !!}</div>
                    <div class="col-md-6">{!! $slider('emblem_offset_y', 'Posição Vertical (Y)', -200, 200, 'px') !!}</div>
                </div>
                {!! $slider('emblem_rotate', 'Rotação', -180, 180, '°') !!}
            </div>
        </section>

        <section class="nf-cms-card">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Plano de Fundo &amp; Contraste das Telas de Acesso</h3>
                    <p class="nf-cms-hint mb-0">Somente cores sólidas e degradês limpos (zero linhas ou grades). Ajuste também a película de leitura sobre a capa.</p>
                </div>
            </div>

            <p class="form-label mt-2">Origem do fundo</p>
            {!! $seg('auth_bg_mode', $opcoes['auth_bg_mode']) !!}

            <div class="mt-3" data-nf-acesso-bg-preset @if($authBgModeAtual !== 'preset') hidden @endif>
                <p class="form-label">Estilo do plano de fundo</p>
                <div class="nf-presets">
                    @foreach ($presetsMeta as $valor => [$nome, $desc, $fundo])
                        <label class="nf-preset">
                            <input type="radio" name="auth_background_preset" value="{{ $valor }}" @checked($v('auth_background_preset', 'padrao') === $valor)>
                            <span class="nf-preset-swatch" style="background:{{ $fundo }}" aria-hidden="true"></span>
                            <span>
                                <strong class="d-block">{{ $nome }}</strong>
                                <small class="nf-cms-hint">{{ $desc }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="mt-3" data-nf-acesso-bg-custom @if($authBgModeAtual === 'preset') hidden @endif>
                <div class="row g-3 align-items-end">
                    <div class="col-sm-6 col-md-4">
                        <label class="form-label" for="cms-auth_bg_color_1">Cor principal / sólida</label>
                        <div class="nf-color-combo">
                            <input class="form-control form-control-color" type="color" id="cms-auth_bg_color_1" name="auth_bg_color_1" value="{{ $authBgColor1Atual }}" data-nf-color-picker="cms-auth_bg_color_1_hex">
                            <input class="form-control font-monospace" type="text" id="cms-auth_bg_color_1_hex" value="{{ $authBgColor1Atual }}" maxlength="7" data-nf-color-hex="cms-auth_bg_color_1" aria-label="Hexadecimal da cor principal das telas de acesso">
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-4" data-nf-acesso-bg-gradient-only @if($authBgModeAtual === 'solid') hidden @endif>
                        <label class="form-label" for="cms-auth_bg_color_2">Cor final do degradê</label>
                        <div class="nf-color-combo">
                            <input class="form-control form-control-color" type="color" id="cms-auth_bg_color_2" name="auth_bg_color_2" value="{{ $authBgColor2Atual }}" data-nf-color-picker="cms-auth_bg_color_2_hex">
                            <input class="form-control font-monospace" type="text" id="cms-auth_bg_color_2_hex" value="{{ $authBgColor2Atual }}" maxlength="7" data-nf-color-hex="cms-auth_bg_color_2" aria-label="Hexadecimal da cor final do degradê das telas de acesso">
                        </div>
                    </div>
                    <div class="col-md-4" data-nf-acesso-bg-gradient-only @if($authBgModeAtual === 'solid') hidden @endif>
                        {!! $slider('auth_bg_angle', 'Ângulo do degradê', 0, 360, '°', 5) !!}
                    </div>
                </div>
            </div>

            <div class="mt-3">
                <p class="form-label mb-2">Intensidade da película de leitura</p>
                <div class="nf-overlay-pills mb-2" role="group" aria-label="Atalhos de intensidade da película">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-overlay-preset="20">Suave (20%)</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-overlay-preset="45">Equilibrado (45%)</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-overlay-preset="75">Intenso (75%)</button>
                </div>
                {!! $slider('auth_overlay', 'Ajuste fino da película', 0, 90, '%') !!}
            </div>

            <p class="form-label mt-3">Contraste da capa institucional (tema claro / escuro)</p>
            {!! $seg('auth_tone', $opcoes['auth_tone']) !!}
        </section>

        <section class="nf-cms-card">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Textos do Painel Institucional e Formulários</h3>
                    <p class="nf-cms-hint mb-0">Cada caractere digitado reflete instantaneamente no palco de preview ao lado.</p>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-6"><x-ui.input label="Etiqueta superior (Eyebrow)" name="auth_eyebrow" id="cms-auth_eyebrow" :value="$v('auth_eyebrow')" /></div>
                <div class="col-md-6"><x-ui.input label="Título da coluna esquerda" name="auth_showcase_title" id="cms-auth_showcase_title" :value="$v('auth_showcase_title')" /></div>
                <div class="col-12"><x-ui.textarea label="Subtítulo institucional da coluna esquerda" name="auth_showcase_subtitle" id="cms-auth_showcase_subtitle" :value="$v('auth_showcase_subtitle')" rows="2" /></div>
                <div class="col-12"><x-ui.input label="Linha inferior (localização ou segurança)" name="auth_location" id="cms-auth_location" :value="$v('auth_location')" /></div>
                @foreach ([
                    ['login_title', 'Título — Login'],
                    ['login_subtitle', 'Subtítulo — Login'],
                    ['register_title', 'Título — Cadastro'],
                    ['register_subtitle', 'Subtítulo — Cadastro'],
                    ['forgot_title', 'Título — Recuperar Senha'],
                    ['forgot_subtitle', 'Subtítulo — Recuperar Senha'],
                ] as [$campo, $rotulo])
                    <div class="col-md-6"><x-ui.input :label="$rotulo" :name="$campo" :id="'cms-'.$campo" :value="$v($campo)" /></div>
                @endforeach
            </div>
            <div class="d-flex justify-content-end mt-3">
                <button class="btn btn-primary rounded-pill px-4" type="submit">
                    <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                    Salvar alterações
                </button>
            </div>
        </section>
    </div>

    <aside class="nf-cms-card nf-cms-preview" aria-label="Preview em tempo real das telas de acesso">
        <div class="nf-cms-card-head mb-2">
            <div>
                <h3 class="mb-1">Preview em Tempo Real (Login, Cadastro e Recuperação)</h3>
                <p class="nf-cms-hint mb-0">Todas as edições de texto, tema, logo e imagens refletem instantaneamente abaixo.</p>
            </div>
        </div>

        <div class="nf-cms-preview-bar mb-3">
            <div class="d-flex flex-wrap gap-1" role="group" aria-label="Selecionar tela">
                @foreach (['login' => 'Login', 'cadastro' => 'Cadastro', 'recuperar' => 'Recuperar Senha'] as $tela => $rotulo)
                    <button type="button"
                        class="btn btn-sm rounded-pill {{ $tela === 'login' ? 'btn-primary' : 'btn-outline-secondary' }}"
                        data-nf-preview-tela="{{ $tela }}"
                        data-nf-preview-url="{{ route('platform.cms.preview', $tela) }}"
                        aria-pressed="{{ $tela === 'login' ? 'true' : 'false' }}">
                        {{ $rotulo }}
                    </button>
                @endforeach
            </div>
            <div class="d-flex gap-1" role="group" aria-label="Alternar tema do preview">
                <button type="button" class="btn btn-sm btn-primary rounded-pill" data-nf-preview-tema="escuro" aria-pressed="true">Escuro</button>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-preview-tema="claro" aria-pressed="false">Claro</button>
            </div>
        </div>

        <div class="nf-auth-live-stage" id="nf-cms-preview" data-preview-tela="login" data-preview-tema="escuro" style="--nf-live-primary:{{ $v('primary_color', '#1c6b28') }}">
            <div class="nf-auth-live-showcase nf-auth-preset-{{ $v('auth_background_preset', 'padrao') }} nf-auth-tone-{{ $v('auth_tone', 'escuro') }}" data-pv="showcase" @if($authCustomBgCss !== null) style="background:{{ $authCustomBgCss }}" @endif>
                <img class="nf-auth-live-cover" data-pv="cover" src="{{ $coverPreview }}" alt="" @unless($coverPreview) hidden @endunless style="opacity:{{ 1 - max(0, min(90, (int) $v('auth_overlay', '40'))) / 100 }}">

                <div class="nf-auth-live-brand nf-auth-brand--{{ $v('brand_align', 'esquerda') }} nf-auth-brandpos--{{ $v('brand_auth_position', 'topo') }}{{ $v('brand_frame') === 'destaque' ? ' nf-auth-brand--frame' : '' }}" data-pv="brand-wrap" style="transform:translate({{ (int) $v('brand_offset_x', '0') * 0.45 }}px,{{ (int) $v('brand_offset_y', '0') * 0.45 }}px)">
                    <span class="nf-auth-live-brand-mark">
                        <img data-pv="brand-logo" src="{{ $logoPreview }}" alt="" style="width:{{ max(18, round((int) $v('brand_logo_size', '34') * 0.72)) }}px;height:{{ max(18, round((int) $v('brand_logo_size', '34') * 0.72)) }}px">
                    </span>
                    <span class="nf-auth-live-brand-text">
                        <strong data-pv="brand-name">{{ $v('brand_name', 'NEXUS-FIELD') }}</strong>
                        <small data-pv="brand-tag">{{ $v('brand_tagline', 'Gestão de operações em campo') }}</small>
                    </span>
                </div>

                <div class="nf-auth-live-emblem nf-auth-emblem--{{ $v('emblem_align', 'centro') }} nf-auth-emblemv--{{ $v('emblem_align_v', 'centro') }}" data-pv="emblem-wrap" @if($v('emblem_visible', '1') !== '1') hidden @endif style="opacity:{{ max(0, min(100, (int) $v('emblem_opacity', '100'))) / 100 }};transform:translate({{ (int) $v('emblem_offset_x', '0') * 0.35 }}px,{{ (int) $v('emblem_offset_y', '0') * 0.35 }}px) rotate({{ (int) $v('emblem_rotate', '0') }}deg)">
                    <img data-pv="emblem-img" src="{{ $emblemPreview }}" alt="" style="width:{{ max(44, round((int) $v('emblem_size', '340') * 0.38)) }}px">
                </div>

                <div class="nf-auth-live-copy">
                    <p class="nf-auth-live-eyebrow" data-pv="eyebrow">{{ $v('auth_eyebrow') }}</p>
                    <h4 class="nf-auth-live-title" data-pv="showcase-title">{{ $v('auth_showcase_title') }}</h4>
                    <p class="nf-auth-live-sub" data-pv="showcase-subtitle">{{ $v('auth_showcase_subtitle') }}</p>
                    <p class="nf-auth-live-loc" data-pv="location" @unless($v('auth_location')) hidden @endunless>{{ $v('auth_location') }}</p>
                    <div class="nf-auth-live-secure">
                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                        <span>Acesso protegido · Auditoria contínua</span>
                    </div>
                </div>
            </div>

            <div class="nf-auth-live-panel" data-pv="panel">
                <div class="nf-auth-live-top">
                    <span class="nf-auth-live-pill">Ver site</span>
                    <span class="nf-auth-live-pill" data-pv="tema-pill">Escuro</span>
                </div>

                <div class="nf-auth-live-form">
                    <p class="nf-auth-live-greeting">{{ (now()->hour < 12 ? 'Bom dia' : (now()->hour < 18 ? 'Boa tarde' : 'Boa noite')) . ' · ' . ucfirst(now()->translatedFormat('l, d \d\e F')) }}</p>
                    <h5 class="nf-auth-live-form-title" data-pv="form-title">{{ $v('login_title') }}</h5>
                    <p class="nf-auth-live-form-sub" data-pv="form-subtitle">{{ $v('login_subtitle') }}</p>

                    <div class="nf-auth-live-fields" data-pv-screen="login">
                        <div class="nf-auth-live-input-label">E-mail de acesso</div>
                        <div class="nf-auth-live-input">seu@email.com</div>
                        <div class="nf-auth-live-input-label d-flex justify-content-between"><span>Senha</span><span class="nf-auth-live-link">Esqueceu sua senha?</span></div>
                        <div class="nf-auth-live-input">••••••••••••</div>
                        <div class="nf-auth-live-btn">ENTRAR NA CONTA →</div>
                        <p class="nf-auth-live-foot-link">Não tem uma conta? <span class="nf-auth-live-link">Criar conta</span></p>
                    </div>

                    <div class="nf-auth-live-fields" data-pv-screen="cadastro" hidden>
                        <div class="nf-auth-live-input-label">Nome completo</div>
                        <div class="nf-auth-live-input">Seu nome completo</div>
                        <div class="nf-auth-live-input-label">E-mail de acesso</div>
                        <div class="nf-auth-live-input">voce@empresa.com.br</div>
                        <div class="nf-auth-live-input-label">Senha e confirmação</div>
                        <div class="nf-auth-live-input">••••••••••••</div>
                        <div class="nf-auth-live-btn">CRIAR CONTA →</div>
                        <p class="nf-auth-live-foot-link">Já tem conta? <span class="nf-auth-live-link">Entrar</span></p>
                    </div>

                    <div class="nf-auth-live-fields" data-pv-screen="recuperar" hidden>
                        <div class="nf-auth-live-input-label">E-mail de acesso</div>
                        <div class="nf-auth-live-input">voce@empresa.com.br</div>
                        <div class="nf-auth-live-btn">ENVIAR LINK SEGURO →</div>
                        <p class="nf-auth-live-foot-link"><span class="nf-auth-live-link">Voltar para o login</span></p>
                    </div>
                </div>

                <div class="nf-auth-live-footer">
                    <span>{{ $site['footer_copyright'] }}</span>
                    <span class="nf-auth-live-credit">{{ $site['footer_credit'] }}</span>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top border-nf-line small">
            <span class="nf-cms-hint"><i class="fa-solid fa-bolt me-1 text-success" aria-hidden="true"></i>Reatividade local instantânea (sem reload)</span>
            <a href="{{ route('platform.cms.preview', 'login') }}" target="_blank" rel="noopener" class="fw-semibold text-decoration-none" id="nf-cms-open-preview">
                Abrir tela publicada <i class="fa-solid fa-arrow-up-right-from-square ms-1" aria-hidden="true"></i>
            </a>
        </div>
    </aside>
</div>
