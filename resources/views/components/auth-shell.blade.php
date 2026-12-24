{{-- Telas de acesso split screen (48% / 52%) no padrão Nexus Control, mantendo paleta e CMS do NEXUS-FIELD. --}}
@props(['title', 'subtitle' => null, 'back' => null, 'label' => 'Ver site'])
@php
    $nfAuth = \App\Support\SiteContent::current();
    $nfAuthCustomBg = \App\Support\SiteContent::authBackgroundCss($nfAuth);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @isset($previewTema) data-bs-theme="{{ $previewTema }}" @endisset>
<head>
    <x-site-head :title="$title.' — '.$nfAuth['brand_name']" :description="$subtitle" :leve="true" />
    {{-- Crítico inline: garante split 48/52 mesmo com CSS antigo em cache. --}}
    <style>@media(min-width:992px){.nf-auth-split{display:grid !important;grid-template-columns:48fr 52fr !important;width:100% !important;max-width:none !important}.nf-auth-split>.nf-auth-showcase{display:flex !important;width:auto !important;min-width:0 !important;max-width:none !important;justify-self:stretch !important}.nf-auth-split>.nf-auth-panel{width:auto !important;min-width:0 !important;max-width:none !important;justify-self:stretch !important}}</style>
</head>
<body>
    <x-skip-links />
    <div class="nf-auth-split">
        <aside class="nf-auth-showcase nf-auth-preset-{{ $nfAuth['auth_background_preset'] }} nf-auth-tone-{{ $nfAuth['auth_tone'] }}" @if ($nfAuthCustomBg !== null) style="background:{{ $nfAuthCustomBg }}" @endif>
            @if ($nfAuth['auth_cover_image'])
                <img class="nf-auth-cover" src="{{ $nfAuth['auth_cover_image'] }}" alt="" style="opacity:{{ 1 - max(0, min(90, (int) $nfAuth['auth_overlay'])) / 100 }}">
            @endif

            <a href="{{ route('welcome') }}" class="nf-auth-brand nf-auth-brand--{{ $nfAuth['brand_align'] }} nf-auth-brandpos--{{ $nfAuth['brand_auth_position'] }}{{ $nfAuth['brand_frame'] === 'destaque' ? ' nf-auth-brand--frame' : '' }}" style="transform:translate({{ (int) $nfAuth['brand_offset_x'] }}px,{{ (int) $nfAuth['brand_offset_y'] }}px)">
                <x-ui.brand-mark :lado="max(20, min(96, (int) $nfAuth['brand_logo_size']))" />
                <span>
                    <span class="nf-auth-brand-name">{{ $nfAuth['brand_name'] }}</span><br>
                    <span class="nf-auth-brand-tag">{{ $nfAuth['brand_tagline'] }}</span>
                </span>
            </a>

            @if ($nfAuth['emblem_visible'] === '1')
                <div class="nf-auth-emblem nf-auth-emblem--{{ $nfAuth['emblem_align'] }} nf-auth-emblemv--{{ $nfAuth['emblem_align_v'] ?? 'centro' }}" aria-hidden="true" style="opacity:{{ max(0, min(100, (int) $nfAuth['emblem_opacity'])) / 100 }};transform:translate({{ (int) $nfAuth['emblem_offset_x'] }}px,{{ (int) $nfAuth['emblem_offset_y'] }}px) rotate({{ (int) $nfAuth['emblem_rotate'] }}deg)">
                    @php($nfEmblemW = max(80, min(500, (int) $nfAuth['emblem_size'])))
                    @if ($nfAuth['emblem_source'] === 'imagem' && $nfAuth['emblem_image'])
                        <img src="{{ $nfAuth['emblem_image'] }}" alt="" width="{{ $nfEmblemW }}" style="--nf-emblem-w:{{ $nfEmblemW }}px">
                    @elseif ($nfAuth['emblem_source'] === 'oficial')
                        <img src="{{ asset('img/logo-nexus-480.png') }}" alt="" width="480" height="422" decoding="async" fetchpriority="high" style="--nf-emblem-w:{{ $nfEmblemW }}px">
                    @else
                        <img src="{{ $nfAuth['logo_url'] ?: asset('img/logo-nexus-480.png') }}" alt="" decoding="async" fetchpriority="high" style="--nf-emblem-w:{{ $nfEmblemW }}px">
                    @endif
                </div>
            @endif

            <div class="nf-auth-showcase-copy">
                <p class="nf-label">{{ $nfAuth['auth_eyebrow'] }}</p>
                <p class="nf-auth-showcase-title">{{ $nfAuth['auth_showcase_title'] }}</p>
                <p class="nf-auth-showcase-text">{{ $nfAuth['auth_showcase_subtitle'] }}</p>
                @if ($nfAuth['auth_location'])
                    <p class="nf-auth-showcase-text mt-2">{{ $nfAuth['auth_location'] }}</p>
                @endif
                <p class="nf-auth-secure"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><span>Acesso protegido, permissões por perfil e auditoria contínua das operações.</span></p>
            </div>
        </aside>

        <section class="nf-auth-panel">
            <div class="nf-auth-actions">
                <a class="nf-auth-site-pill" href="{{ $back ?? route('welcome') }}" aria-label="{{ $label }}">
                    <i class="fa-solid fa-globe" aria-hidden="true"></i>
                    <span>Ver site</span>
                </a>
                <x-ui.theme-toggle />
            </div>

            <main class="nf-auth-main" id="conteudo">
                <div class="nf-auth-card">
                    <div class="nf-auth-mobile-brand">
                        <img
                            src="{{ $nfAuth['logo_url'] ?: asset('img/logo-nexus-480.png') }}"
                            alt="{{ $nfAuth['brand_name'] }}"
                            decoding="async"
                            fetchpriority="high"
                        />
                        <div class="nf-auth-mobile-brand-copy">
                            <strong>{{ $nfAuth['brand_name'] }}</strong>
                            <span>{{ $nfAuth['brand_tagline'] }}</span>
                        </div>
                    </div>
                    <p class="nf-auth-greeting">{{ (now()->hour < 12 ? 'Bom dia' : (now()->hour < 18 ? 'Boa tarde' : 'Boa noite')) . ' · ' . ucfirst(now()->translatedFormat('l, d \d\e F')) }}</p>
                    <h1 class="nf-auth-title">{{ $title }}</h1>
                    @if ($subtitle)
                        <p class="nf-auth-subtitle">{{ $subtitle }}</p>
                    @endif
                    {{ $slot }}
                    <p class="nf-auth-app-note"><i class="fa-solid fa-mobile-screen-button me-1" aria-hidden="true"></i>Equipe externa: use o aplicativo {{ $nfAuth['brand_name'] }} com o mesmo e-mail e senha.</p>
                </div>
            </main>

            <footer class="nf-auth-footer">
                <span>{{ $nfAuth['footer_copyright'] }}. Todos os direitos reservados.</span>
                <span class="nf-auth-footer-credit">{{ $nfAuth['footer_credit'] }}</span>
            </footer>
        </section>
    </div>
    <x-ui.loading-screen />
    <x-flash-messages />
</body>
</html>
