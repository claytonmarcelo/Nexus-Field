@php
    $v = fn (string $c, string $fallback = '') => (string) old($c, $site[$c] ?? $fallback);
    $secoesHome = [
        ['show_steps', 'Fluxo ponta a ponta', 'Linha do tempo das etapas entre abertura do chamado e fechamento financeiro.', 'fa-solid fa-route'],
        ['show_stats', 'Indicadores da operação', 'Quatro cartões resumindo escopo técnico, agenda, GPS e integração.', 'fa-solid fa-gauge-high'],
        ['show_features', 'Módulos de negócio', 'Grade de módulos reais: ordens, chamados, agenda, GPS, estoque e financeiro.', 'fa-solid fa-cubes'],
        ['show_pricing', 'Prévia da tabela de preços', 'Vitrine comparativa de planos diretamente na página inicial.', 'fa-solid fa-tags'],
        ['show_presentation', 'Governança e proteção', 'Pilares de autorização, isolamento multi-empresa, sessão e auditoria.', 'fa-solid fa-shield-halved'],
        ['show_cta', 'Faixa de chamada final (CTA)', 'Bloco final com acesso direto para criação de conta e login.', 'fa-solid fa-bullhorn'],
    ];
    $ativasInicial = collect($secoesHome)->filter(fn ($s) => $v($s[0], '1') === '1')->count();
    $pilaresRaw = preg_split('/\r\n|\r|\n/', $v('presentation_pillars')) ?: [];
    $pilares = [];
    foreach ($pilaresRaw as $linha) {
        $linha = trim($linha);
        if ($linha === '') {
            continue;
        }
        $partes = array_map('trim', explode('|', $linha, 2));
        $pilares[] = [$partes[0] ?? '', $partes[1] ?? ''];
    }
    while (count($pilares) < 4) {
        $pilares[] = ['', ''];
    }
@endphp

<div class="nf-cms-stack" data-nf-cms-vitrine>
    <section class="nf-cms-card">
        <div class="nf-cms-card-head">
            <div>
                <h3>Controle de Seções da Página Inicial (/)</h3>
                <p class="nf-cms-hint mb-0">Ative ou oculte blocos da vitrine pública com reflexo imediato após salvar.</p>
            </div>
            <span class="nf-cms-counter" id="nf-cms-sections-count">{{ $ativasInicial }} de {{ count($secoesHome) }} seções ativas</span>
        </div>

        <div class="nf-sections-grid mt-3">
            @foreach ($secoesHome as [$campo, $titulo, $desc, $icone])
                @php($ativa = $v($campo, '1') === '1')
                <label class="nf-section-toggle{{ $ativa ? ' is-active' : '' }}" data-nf-section-card>
                    <input type="hidden" name="{{ $campo }}" value="0">
                    <input class="form-check-input nf-section-toggle-input" type="checkbox" name="{{ $campo }}" value="1" id="cms-{{ $campo }}" data-nf-section-check @checked($ativa)>
                    <div class="nf-section-toggle-body">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="fw-bold small"><i class="{{ $icone }} text-success me-2" aria-hidden="true"></i>{{ $titulo }}</span>
                            <span class="nf-section-pill" data-nf-section-pill>{{ $ativa ? 'Ativa' : 'Oculta' }}</span>
                        </div>
                        <p class="nf-cms-hint small mb-0">{{ $desc }}</p>
                    </div>
                </label>
            @endforeach
        </div>
    </section>

    <div class="nf-cms-grid nf-cms-grid--equal">
        <section class="nf-cms-card m-0">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Página de Boas-vindas (/)</h3>
                    <p class="nf-cms-hint mb-0">Textos principais e ações exibidos no topo da página pública.</p>
                </div>
            </div>

            <div class="d-grid gap-3">
                <x-ui.input label="Selo superior (Badge)" name="hero_label" id="cms-hero_label" :value="$v('hero_label')" />
                <x-ui.input label="Título principal" name="hero_title" id="cms-hero_title" :value="$v('hero_title')" />
                <x-ui.textarea label="Texto principal" name="hero_text" id="cms-hero_text" :value="$v('hero_text')" rows="3" />
                <x-ui.textarea label="Texto complementar" name="hero_text_2" id="cms-hero_text_2" :value="$v('hero_text_2')" rows="3" />
                <div class="row g-3">
                    <div class="col-sm-6"><x-ui.input label="Botão principal" name="hero_cta_primary" id="cms-hero_cta_primary" :value="$v('hero_cta_primary')" /></div>
                    <div class="col-sm-6"><x-ui.input label="Botão secundário" name="hero_cta_secondary" id="cms-hero_cta_secondary" :value="$v('hero_cta_secondary')" /></div>
                </div>
            </div>
        </section>

        <section class="nf-cms-card m-0">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Apresentação &amp; Governança</h3>
                    <p class="nf-cms-hint mb-0">Seção institucional e pilares exibidos na página inicial.</p>
                </div>
            </div>

            <div class="d-grid gap-3">
                <div class="row g-3">
                    <div class="col-sm-5"><x-ui.input label="Etiqueta da seção" name="presentation_eyebrow" id="cms-presentation_eyebrow" :value="$v('presentation_eyebrow')" /></div>
                    <div class="col-sm-7"><x-ui.input label="Título da apresentação" name="presentation_title" id="cms-presentation_title" :value="$v('presentation_title')" /></div>
                </div>
                <x-ui.input label="Subtítulo" name="presentation_subtitle" id="cms-presentation_subtitle" :value="$v('presentation_subtitle')" />
                <x-ui.textarea label="Propósito operacional" name="presentation_mission" id="cms-presentation_mission" :value="$v('presentation_mission')" rows="2" />

                <div class="pt-2 border-top border-nf-line">
                    <p class="form-label mb-2 fw-bold">Pilares institucionais (4 blocos)</p>
                    <input type="hidden" name="presentation_pillars" id="cms-presentation_pillars" value="{{ $v('presentation_pillars') }}">
                    <div class="d-grid gap-2" data-nf-pillars-editor>
                        @foreach (array_slice($pilares, 0, 4) as $idx => [$ptitulo, $pdesc])
                            <div class="nf-pillar-row">
                                <input type="text" class="form-control form-control-sm" data-nf-pillar-title value="{{ $ptitulo }}" placeholder="Título do pilar {{ $idx + 1 }}">
                                <input type="text" class="form-control form-control-sm" data-nf-pillar-desc value="{{ $pdesc }}" placeholder="Descrição do pilar {{ $idx + 1 }}">
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    </div>

    <section class="nf-cms-card">
        <div class="nf-cms-card-head">
            <div>
                <h3>Conteúdo das Listas da Página Inicial</h3>
                <p class="nf-cms-hint mb-0">Informe um item por linha. Use barra vertical (<code>|</code>) para separar título e descrição quando aplicável.</p>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <x-ui.textarea label="Indicadores da operação (Título | Detalhe)" name="stats_text" id="cms-stats_text" :value="$v('stats_text')" rows="4" />
            </div>
            <div class="col-12 col-lg-6">
                <x-ui.textarea label="Fluxo ponta a ponta (1 passo por linha)" name="steps_text" id="cms-steps_text" :value="$v('steps_text')" rows="4" />
            </div>
            <div class="col-12 col-lg-6">
                <x-ui.textarea label="Módulos de negócio (Título | Descrição)" name="features_text" id="cms-features_text" :value="$v('features_text')" rows="5" />
            </div>
            <div class="col-12 col-lg-6">
                <x-ui.textarea label="Blocos de arquitetura (Grupo | Itens)" name="presentation_modules" id="cms-presentation_modules" :value="$v('presentation_modules')" rows="5" />
            </div>
        </div>

        <div class="d-flex justify-content-end mt-3">
            <button type="submit" class="btn btn-primary rounded-pill px-4">
                <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                Salvar alterações
            </button>
        </div>
    </section>
</div>
