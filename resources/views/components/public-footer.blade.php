{{-- Rodapé público em 4 colunas assimétricas + barra inferior (padrão Nexus Control, paleta NEXUS-FIELD). --}}
@php
    $nfSite = \App\Support\SiteContent::current();
    $nfBrand = $nfSite['brand_name'] ?: 'NEXUS-FIELD';
    $nfTagline = $nfSite['brand_tagline'] ?: 'Gestão de operações em campo';
    $nfDesc = $nfSite['footer_description'] ?: 'Gestão de operações em campo com ordens, chamados, agenda, GPS, estoque e financeiro.';
    $nfCopy = $nfSite['footer_copyright'] ?: '© 2026 NEXUS-FIELD';
    $nfCredit = $nfSite['footer_credit'] ?: 'Desenvolvido por Clayton Marcelo';
@endphp
<footer class="nf-public-footer">
    <div class="container">
        <div class="nf-footer-top">
            <div class="nf-footer-brand">
                <a class="nf-footer-brand-link" href="{{ route('welcome') }}">
                    <x-ui.brand-mark lado="34" />
                    <span>
                        <strong class="nf-footer-brand-name">{{ $nfBrand }}</strong>
                        <span class="nf-footer-brand-tag">{{ $nfTagline }}</span>
                    </span>
                </a>
                <p class="nf-footer-desc">
                    {{ $nfDesc }}
                    <a class="nf-footer-more" href="{{ route('welcome') }}#governanca">Saiba mais…</a>
                </p>
                <div class="nf-footer-shortcuts" aria-label="Atalhos institucionais">
                    @if ($nfSite['contact_email'])
                        <a href="mailto:{{ $nfSite['contact_email'] }}" aria-label="Enviar e-mail" title="E-mail de contato">
                            <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                        </a>
                    @elseif (Route::has('login'))
                        <a href="{{ route('login') }}" aria-label="Acessar conta" title="Acessar conta">
                            <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                        </a>
                    @endif
                    <a href="{{ route('plans.index') }}" aria-label="Ver planos e preços" title="Planos e preços">
                        <i class="fa-solid fa-tags" aria-hidden="true"></i>
                    </a>
                    <a href="{{ route('health.readiness') }}" target="_blank" rel="noopener" aria-label="Verificar status operacional" title="Status de saúde">
                        <i class="fa-solid fa-heart-pulse" aria-hidden="true"></i>
                    </a>
                </div>
            </div>

            <div class="nf-footer-col">
                <h3 class="nf-footer-heading">Módulos</h3>
                <ul class="nf-footer-links">
                    <li><a href="{{ route('welcome') }}#modulos">Ordens de serviço</a></li>
                    <li><a href="{{ route('welcome') }}#modulos">Chamados e SLA</a></li>
                    <li><a href="{{ route('welcome') }}#modulos">Agenda e Mapa GPS</a></li>
                    <li><a href="{{ route('welcome') }}#modulos">Estoque e Financeiro</a></li>
                    @if (Route::has('login'))
                        <li><a href="{{ route('login') }}">Acessar conta</a></li>
                    @endif
                    @if (Route::has('register'))
                        <li><a href="{{ route('register') }}" class="nf-footer-accent-link"><i class="fa-solid fa-border-all" aria-hidden="true"></i>Criar conta</a></li>
                    @endif
                </ul>
            </div>

            <div class="nf-footer-col">
                <h3 class="nf-footer-heading">Links rápidos</h3>
                <ul class="nf-footer-links">
                    <li><a href="{{ route('welcome') }}">Início</a></li>
                    <li><a href="{{ route('welcome') }}#fluxo">Fluxo ponta a ponta</a></li>
                    <li><a href="{{ route('plans.index') }}">Planos e Preços</a></li>
                    <li><a href="{{ route('welcome') }}#governanca">Governança e Proteção</a></li>
                    <li><a href="{{ route('health.readiness') }}" target="_blank" rel="noopener" class="nf-footer-accent-link"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i>Status de readiness</a></li>
                </ul>
            </div>

            <div class="nf-footer-col">
                <h3 class="nf-footer-heading">Atendimento</h3>
                <ul class="nf-footer-contact">
                    <li>
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                        <span>{{ $nfSite['contact_address'] ?: 'Brasil · Operação em nuvem' }}</span>
                    </li>
                    @if ($nfSite['contact_email'])
                        <li>
                            <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                            <a href="mailto:{{ $nfSite['contact_email'] }}">{{ $nfSite['contact_email'] }}</a>
                        </li>
                    @endif
                    @if ($nfSite['contact_phone'])
                        <li>
                            <i class="fa-solid fa-phone" aria-hidden="true"></i>
                            <span>{{ $nfSite['contact_phone'] }}</span>
                        </li>
                    @endif
                    <li>
                        <i class="fa-regular fa-clock" aria-hidden="true"></i>
                        <span>{{ $nfSite['contact_hours'] ?: 'Disponibilidade 24/7 em produção' }}</span>
                    </li>
                </ul>

                <a class="nf-footer-status" href="{{ route('health.readiness') }}" target="_blank" rel="noopener">
                    <span class="nf-footer-status-dot" aria-hidden="true"></span>
                    <span>Todos os sistemas operacionais</span>
                </a>
            </div>
        </div>

        <div class="nf-footer-bottom">
            <p class="nf-footer-copy mb-0">{{ $nfCopy }}. Todos os direitos reservados.</p>
            <p class="nf-footer-credit mb-0">{{ $nfCredit }}</p>
        </div>
    </div>
</footer>
