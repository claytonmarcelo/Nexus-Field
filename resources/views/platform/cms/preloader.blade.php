@php
    $varianteAtual = (string) old('variant', $preloader['variant']);
    $labelAtual = (string) old('label', $preloader['label']);
    $showBrandAtual = (bool) old('show_brand', $preloader['show_brand']);
    $enabledAtual = (bool) old('enabled', $preloader['enabled']);
    $speedAtual = (int) old('speed', $preloader['speed'] ?? 100);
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
    </div>

    <aside class="nf-cms-card nf-cms-preview" aria-label="Preview ao vivo do Preloader">
        <div class="nf-cms-card-head mb-2">
            <div>
                <h3 class="mb-1">Preview ao Vivo do Preloader</h3>
                <p class="nf-cms-hint mb-0">Simulação real em escala completa. Alterne entre fundo Escuro e Claro antes de salvar.</p>
            </div>
        </div>

        <div class="d-flex gap-2 mb-3" role="group" aria-label="Fundo do palco">
            <button type="button" class="btn btn-sm btn-primary rounded-pill flex-fill" data-nf-stage-tone="dark" aria-pressed="true">Fundo Escuro</button>
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill flex-fill" data-nf-stage-tone="light" aria-pressed="false">Fundo Claro</button>
        </div>

        <div id="nf-cms-stage-box" class="nf-preloader-preview-box">
            <x-ui.preloader-variant
                id="nf-cms-stage"
                :variant="$varianteAtual"
                mode="full"
                tone="dark"
                :label="$labelAtual"
                :showBrand="$showBrandAtual"
                :speed="$speedAtual"
            />
        </div>

        <p id="nf-cms-enabled-status" class="nf-cms-hint small mt-3 mb-3" role="status"></p>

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
