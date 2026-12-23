@php
    $v = fn (string $c, string $fallback = '') => (string) old($c, $site[$c] ?? $fallback);
    $paletas = [
        ['Esmeralda Oficial', '#1c6b28', ['#1c6b28', '#22c55e', '#052e16']],
        ['Floresta Executiva', '#14532d', ['#14532d', '#16a34a', '#0a1f13']],
        ['Menta Corporativa', '#15803d', ['#15803d', '#4ade80', '#e5f5ea']],
        ['Ônix & Verde', '#0f5132', ['#0f5132', '#198754', '#0b0f0d']],
    ];
    $recursosMap = $recursosPlanos ?? \App\Support\PlanCatalog::FEATURES;
@endphp

<div class="nf-cms-stack" data-nf-cms-precos>
    <section class="nf-cms-card">
        <div class="nf-cms-card-head">
            <div>
                <h3>Preview ao Vivo da Tabela de Preços (/planos)</h3>
                <p class="nf-cms-hint mb-0">Qualquer alteração de nome, descrição, preço mensal, cor ou status reflete instantaneamente nos cards abaixo.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <div class="btn-group btn-group-sm" role="group" aria-label="Ciclo de cobrança do preview">
                    <button type="button" class="btn btn-primary" data-nf-price-cycle="mensal" aria-pressed="true">Mensal</button>
                    <button type="button" class="btn btn-outline-secondary" data-nf-price-cycle="anual" aria-pressed="false">Anual</button>
                </div>
                <div class="btn-group btn-group-sm" role="group" aria-label="Fundo do preview">
                    <button type="button" class="btn btn-primary" data-nf-price-tone="dark" aria-pressed="true">Escuro</button>
                    <button type="button" class="btn btn-outline-secondary" data-nf-price-tone="light" aria-pressed="false">Claro</button>
                </div>
            </div>
        </div>

        <div class="nf-price-preview-stage mt-3" id="nf-price-preview" data-tone="dark" data-cycle="mensal" style="--nf-primary:{{ $v('plans_theme_color', '#1c6b28') }}">
            <div class="text-center mb-3">
                <p class="nf-label mb-1" data-pv-price="label">{{ $v('plans_label') }}</p>
                <h4 class="h4 fw-bold mb-1" data-pv-price="title">{{ $v('plans_title') }}</h4>
                <p class="small opacity-75 mb-0 mx-auto" style="max-width:38rem" data-pv-price="text">{{ $v('plans_text') }}</p>
            </div>

            @if ($planosCms->isEmpty())
                <div class="text-center py-4 opacity-75">Nenhum plano cadastrado ainda.</div>
            @else
                <div class="nf-price-preview-grid">
                    @foreach ($planosCms as $plano)
                        @php($preco = (float) $plano->price_monthly)
                        <article class="nf-tier-card nf-tier-tone--{{ in_array($plano->accent_tone, array_keys(\App\Support\PlanCatalog::ACCENT_TONES), true) ? $plano->accent_tone : 'core' }} nf-price-preview-card{{ $plano->is_active ? '' : ' is-inactive' }}" data-pv-plan-id="{{ $plano->id }}" data-pv-plan-order="{{ $plano->sort_order }}">
                            <header class="nf-tier-top">
                                <h5 class="nf-tier-name mb-0" data-pv-plan-name>{{ $plano->name }}</h5>
                                <span class="nf-section-pill" data-pv-plan-status>{{ $plano->is_active ? 'Ativo' : 'Oculto' }}</span>
                            </header>
                            <div class="nf-tier-badge-wrap my-2">
                                <div class="nf-tier-circle" style="border-color:var(--nf-primary)">
                                    <strong class="nf-tier-price" data-pv-plan-price data-base-price="{{ number_format($preco, 2, '.', '') }}">
                                        {{ $preco <= 0 ? 'Grátis' : \App\Support\Formatters::money($preco) }}
                                    </strong>
                                    <span class="nf-tier-period" data-pv-plan-period>{{ $preco <= 0 ? 'INICIAL' : 'POR MÊS' }}</span>
                                </div>
                            </div>
                            <p class="small opacity-75 text-center mb-2" data-pv-plan-desc>{{ $plano->description ?: 'Liberação automática após confirmação de pagamento.' }}</p>
                            <div class="nf-tier-limits">
                                <span>{{ $plano->max_users ?? '∞' }} usuários</span>
                                <span>·</span>
                                <span>{{ $plano->max_technicians ?? '∞' }} técnicos</span>
                                <span>·</span>
                                <span>{{ $plano->max_service_orders_per_month ? number_format($plano->max_service_orders_per_month, 0, ',', '.') : '∞' }} OS/mês</span>
                            </div>
                            <div class="nf-price-preview-features mt-2">
                                @foreach (array_slice($recursosMap, 0, 4, true) as $chave => $rotulo)
                                    <span class="nf-mini-feat{{ $plano->hasFeature($chave) ? ' is-on' : '' }}">
                                        <i class="fa-solid {{ $plano->hasFeature($chave) ? 'fa-check' : 'fa-minus' }}" aria-hidden="true"></i>
                                        {{ $rotulo }}
                                    </span>
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="nf-cms-card">
        <div class="nf-cms-card-head">
            <div>
                <h3>Textos &amp; Personalização de Cores</h3>
                <p class="nf-cms-hint mb-0">Ajuste a chamada da página pública de preços, comparativo e perguntas frequentes.</p>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-4"><x-ui.input label="Etiqueta superior (Eyebrow)" name="plans_label" id="cms-plans_label" :value="$v('plans_label')" /></div>
            <div class="col-md-5"><x-ui.input label="Título da página de preços" name="plans_title" id="cms-plans_title" :value="$v('plans_title')" /></div>
            <div class="col-md-3"><x-ui.input label="Rótulo do comparativo/anual" name="plans_annual_label" id="cms-plans_annual_label" :value="$v('plans_annual_label')" /></div>
            <div class="col-12"><x-ui.textarea label="Subtítulo explicativo" name="plans_text" id="cms-plans_text" :value="$v('plans_text')" rows="2" /></div>

            <div class="col-12">
                <p class="form-label mb-2">Paletas prontas (1 clique — identidade NEXUS-FIELD)</p>
                <div class="nf-palettes-row">
                    @foreach ($paletas as [$nomePaleta, $hexPrincipal, $bolinhas])
                        <button type="button" class="nf-palette-btn" data-nf-apply-palette="{{ $hexPrincipal }}">
                            <span class="nf-palette-dots" aria-hidden="true">
                                @foreach ($bolinhas as $cor)
                                    <i style="background:{{ $cor }}"></i>
                                @endforeach
                            </span>
                            <span>{{ $nomePaleta }}</span>
                        </button>
                    @endforeach
                    <div class="nf-color-combo ms-lg-auto">
                        <input class="form-control form-control-color" type="color" name="plans_theme_color" id="cms-plans_theme_color" value="{{ $v('plans_theme_color', '#1c6b28') }}" data-nf-color-picker="cms-plans_theme_color_hex" aria-label="Cor do tema de preços">
                        <input class="form-control font-monospace" type="text" id="cms-plans_theme_color_hex" value="{{ $v('plans_theme_color', '#1c6b28') }}" maxlength="7" data-nf-color-hex="cms-plans_theme_color" aria-label="Código hexadecimal da cor de preços">
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-6"><x-ui.textarea label="Comparativo rápido (Item | Regra)" name="plans_comparison_text" id="cms-plans_comparison_text" :value="$v('plans_comparison_text')" rows="4" /></div>
            <div class="col-12 col-lg-6"><x-ui.textarea label="Perguntas frequentes (Pergunta | Resposta)" name="plans_faq_text" id="cms-plans_faq_text" :value="$v('plans_faq_text')" rows="4" /></div>
        </div>
    </section>

    <section class="nf-cms-card">
        <div class="nf-cms-card-head">
            <div>
                <h3>Planos exibidos em /planos ({{ $planosCms->count() }})</h3>
                <p class="nf-cms-hint mb-0">Edite nomes, descrições, valores mensais e ordenação diretamente aqui ou gerencie limites completos em Planos &amp; Assinaturas.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('platform.plans.index') }}" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                    <i class="fa-solid fa-sliders me-1" aria-hidden="true"></i>Recursos &amp; limites
                </a>
                <a href="{{ route('platform.plans.create') }}" class="btn btn-sm btn-primary rounded-pill px-3">
                    <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Novo plano
                </a>
            </div>
        </div>

        <div class="d-grid gap-3 mt-3">
            @forelse ($planosCms as $plano)
                <div class="nf-plan-edit-card" data-nf-plan-editor="{{ $plano->id }}">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <strong class="d-flex align-items-center gap-2">
                            <span class="badge text-bg-dark">#{{ $loop->iteration }}</span>
                            <span>{{ $plano->name }}</span>
                            <small class="nf-cms-hint fw-normal">({{ $plano->max_users ?? '∞' }} usuários · {{ $plano->max_technicians ?? '∞' }} técnicos · {{ $plano->max_service_orders_per_month ?? '∞' }} OS/mês)</small>
                        </strong>
                        <div class="form-check form-switch m-0">
                            <input type="hidden" name="planos[{{ $plano->id }}][is_active]" value="0">
                            <input class="form-check-input" type="checkbox" name="planos[{{ $plano->id }}][is_active]" value="1" id="plano-ativo-{{ $plano->id }}" data-nf-plan-field="is_active" @checked(old('planos.'.$plano->id.'.is_active', $plano->is_active))>
                            <label class="form-check-label small fw-semibold" for="plano-ativo-{{ $plano->id }}">Plano ativo</label>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small" for="plano-nome-{{ $plano->id }}">Nome</label>
                            <input class="form-control" id="plano-nome-{{ $plano->id }}" name="planos[{{ $plano->id }}][name]" data-nf-plan-field="name" value="{{ old('planos.'.$plano->id.'.name', $plano->name) }}" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small" for="plano-desc-{{ $plano->id }}">Descrição</label>
                            <input class="form-control" id="plano-desc-{{ $plano->id }}" name="planos[{{ $plano->id }}][description]" data-nf-plan-field="description" value="{{ old('planos.'.$plano->id.'.description', $plano->description) }}">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small" for="plano-preco-{{ $plano->id }}">Valor mensal (R$)</label>
                            <input class="form-control" id="plano-preco-{{ $plano->id }}" type="number" step="0.01" min="0" name="planos[{{ $plano->id }}][price_monthly]" data-nf-plan-field="price_monthly" value="{{ old('planos.'.$plano->id.'.price_monthly', $plano->price_monthly) }}" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small" for="plano-ordem-{{ $plano->id }}">Ordem</label>
                            <input class="form-control" id="plano-ordem-{{ $plano->id }}" type="number" min="0" max="999" name="planos[{{ $plano->id }}][sort_order]" data-nf-plan-field="sort_order" value="{{ old('planos.'.$plano->id.'.sort_order', $plano->sort_order) }}">
                        </div>
                    </div>
                </div>
            @empty
                <p class="nf-cms-hint mb-0">Nenhum plano encontrado. Crie o primeiro em <a href="{{ route('platform.plans.create') }}">Planos &amp; Assinaturas</a>.</p>
            @endforelse
        </div>

        <div class="d-flex justify-content-end mt-3">
            <button type="submit" class="btn btn-primary rounded-pill px-4">
                <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                Salvar e publicar
            </button>
        </div>
    </section>
</div>
