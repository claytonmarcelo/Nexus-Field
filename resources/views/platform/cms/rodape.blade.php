@php
    $v = fn (string $c, string $fallback = '') => (string) old($c, $site[$c] ?? $fallback);
    $logoAtual = $v('logo_url');
    $ogAtual = $v('og_image');
@endphp

<div class="nf-cms-stack" data-nf-cms-rodape>
    <div class="nf-cms-grid nf-cms-grid--equal">
        <section class="nf-cms-card m-0">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Dados da Marca</h3>
                    <p class="nf-cms-hint mb-0">Informações institucionais exibidas no cabeçalho e no rodapé público.</p>
                </div>
            </div>

            <div class="d-grid gap-3">
                <x-ui.input label="Nome da plataforma" name="brand_name" id="cms-rodape-brand_name" :value="$v('brand_name')" />
                <x-ui.input label="Subtítulo / Tagline" name="brand_tagline" id="cms-rodape-brand_tagline" :value="$v('brand_tagline')" />
                <x-ui.textarea label="Descrição institucional no rodapé" name="footer_description" id="cms-footer_description" :value="$v('footer_description')" rows="3" />

                <div class="nf-upload-row" data-nf-upload-block="logo_url">
                    <div class="nf-upload-meta">
                        <p class="fw-bold small mb-1">LOGOTIPO DA PLATAFORMA</p>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="nf-dim">512 × 512 px (1:1 quadrada)</span>
                            <button type="button" class="btn btn-link btn-sm p-0 text-danger nf-upload-remove" data-nf-remove-btn="logo_url" @unless($logoAtual) hidden @endunless>
                                <i class="fa-solid fa-trash-can me-1" aria-hidden="true"></i>Remover imagem
                            </button>
                        </div>
                    </div>
                    <label class="nf-drop" data-nf-drop data-nf-target="logo_url">
                        <input class="visually-hidden" type="file" name="upload_logo" accept="image/png,image/jpeg,image/webp,image/svg+xml" data-nf-drop-input>
                        <img src="{{ $logoAtual }}" alt="Prévia da logo" data-nf-drop-img @unless($logoAtual) hidden @endunless>
                        <div class="nf-drop-empty" @if($logoAtual) hidden @endif>
                            <i class="fa-solid fa-arrow-up-from-bracket d-block mb-2" aria-hidden="true"></i>
                            <strong class="d-block">Arraste ou clique para enviar a logo</strong>
                            <span class="nf-cms-hint">PNG, JPG, WebP ou SVG · Máx. 512 KB</span>
                        </div>
                    </label>
                    <input type="hidden" name="logo_url" value="{{ $logoAtual }}" data-nf-url-hidden="logo_url">
                    <input type="hidden" name="remove_logo" value="0" data-nf-remove-flag="logo_url">
                </div>
            </div>
        </section>

        <section class="nf-cms-card m-0">
            <div class="nf-cms-card-head">
                <div>
                    <h3>Canais de Atendimento &amp; Copyright</h3>
                    <p class="nf-cms-hint mb-0">Dados de contato e créditos oficiais exibidos no rodapé e nas telas de acesso.</p>
                </div>
            </div>

            <div class="d-grid gap-3">
                <div class="row g-3">
                    <div class="col-sm-6"><x-ui.input label="E-mail de suporte" name="contact_email" id="cms-contact_email" type="email" :value="$v('contact_email')" placeholder="suporte@suaempresa.com.br" /></div>
                    <div class="col-sm-6"><x-ui.input label="Telefone / WhatsApp" name="contact_phone" id="cms-contact_phone" :value="$v('contact_phone')" placeholder="(11) 90000-0000" /></div>
                </div>
                <x-ui.input label="Endereço / Abrangência" name="contact_address" id="cms-contact_address" :value="$v('contact_address')" placeholder="Atendimento em todo o Brasil" />
                <x-ui.input label="Horário de atendimento" name="contact_hours" id="cms-contact_hours" :value="$v('contact_hours')" placeholder="Seg a Sex · 08h às 18h" />
                <div class="row g-3">
                    <div class="col-sm-6"><x-ui.input label="Texto de copyright" name="footer_copyright" id="cms-footer_copyright" :value="$v('footer_copyright')" /></div>
                    <div class="col-sm-6"><x-ui.input label="Crédito institucional" name="footer_credit" id="cms-footer_credit" :value="$v('footer_credit')" /></div>
                </div>
            </div>
        </section>
    </div>

    <section class="nf-cms-card">
        <div class="nf-cms-card-head">
            <div>
                <h3>SEO, Open Graph &amp; Aplicativo PWA (Prontidão de Mercado)</h3>
                <p class="nf-cms-hint mb-0">Configure como o link do NEXUS-FIELD aparece ao ser compartilhado e verifique os endpoints públicos.</p>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-4">
            <span class="nf-ready-badge"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>Manifesto PWA Ativo</span>
            <span class="nf-ready-badge"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>Service Worker Registrado</span>
            <span class="nf-ready-badge"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>Robots.txt Configurado</span>
            <span class="nf-ready-badge"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>Readiness Health Ativo</span>
        </div>

        <div class="row g-4 align-items-start">
            <div class="col-12 col-lg-7">
                <div class="d-grid gap-3">
                    <x-ui.input label="OG/SEO: título" name="og_title" id="cms-og_title" :value="$v('og_title')" />
                    <x-ui.textarea label="OG/SEO: descrição" name="og_description" id="cms-og_description" :value="$v('og_description')" rows="3" />
                    <x-ui.input label="OG: URL da imagem (opcional)" name="og_image" id="cms-og_image" :value="$ogAtual" placeholder="https://..." data-nf-url-hidden="og_image" />
                    <div class="nf-upload-row" data-nf-upload-block="og_image">
                        <div class="nf-upload-meta">
                            <p class="fw-bold small mb-1">IMAGEM OPEN GRAPH (COMPARTILHAMENTO SOCIAL)</p>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="nf-dim">1200 × 630 px (1.91:1)</span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-danger nf-upload-remove" data-nf-remove-btn="og_image" @unless($ogAtual) hidden @endunless>
                                    <i class="fa-solid fa-trash-can me-1" aria-hidden="true"></i>Remover imagem
                                </button>
                            </div>
                        </div>
                        <label class="nf-drop" data-nf-drop data-nf-target="og_image">
                            <input class="visually-hidden" type="file" name="upload_og" accept="image/png,image/jpeg,image/webp" data-nf-drop-input>
                            <img src="{{ $ogAtual }}" alt="Prévia OG" data-nf-drop-img @unless($ogAtual) hidden @endunless>
                            <div class="nf-drop-empty" @if($ogAtual) hidden @endif>
                                <i class="fa-solid fa-image d-block mb-2" aria-hidden="true"></i>
                                <strong class="d-block">Arraste ou clique para enviar a capa social</strong>
                                <span class="nf-cms-hint">PNG, JPG ou WebP · Máx. 512 KB</span>
                            </div>
                        </label>
                        <input type="hidden" name="remove_og" value="0" data-nf-remove-flag="og_image">
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-5">
                <p class="form-label fw-bold mb-2">Preview do card de compartilhamento</p>
                <div class="nf-og-card">
                    <div class="nf-og-media">
                        <img id="nf-pv-og-img" src="{{ $ogAtual ?: asset('img/logo-nexus-480.png') }}" alt="Prévia Open Graph" class="{{ $ogAtual ? '' : 'is-fallback' }}">
                    </div>
                    <div class="nf-og-body">
                        <small class="nf-og-host">{{ request()->getHost() }}</small>
                        <strong class="d-block mt-1" id="nf-pv-og-title">{{ $v('og_title') }}</strong>
                        <p class="nf-cms-hint small mb-0 mt-1" id="nf-pv-og-desc">{{ $v('og_description') }}</p>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a href="{{ url('/manifest.webmanifest') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary rounded-pill">Ver Manifesto JSON</a>
                    <a href="{{ url('/robots.txt') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary rounded-pill">Ver Robots.txt</a>
                    <a href="{{ route('health.readiness') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary rounded-pill">Ver Health Readiness</a>
                    <a href="{{ route('welcome') }}" target="_blank" rel="noopener" class="btn btn-sm btn-primary rounded-pill">Abrir Portal Público</a>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end mt-4">
            <button type="submit" class="btn btn-primary rounded-pill px-4">
                <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                Salvar alterações
            </button>
        </div>
    </section>
</div>
