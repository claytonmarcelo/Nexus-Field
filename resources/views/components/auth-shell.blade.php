{{-- Telas de acesso split screen no padrão Nexus: vitrine da marca à esquerda,
     formulário técnico à direita. Textos e emblema vêm do CMS. --}}
@props(['title','subtitle' => null,'back' => null,'label' => 'Voltar'])
@php($nfAuth = \App\Support\SiteContent::current())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @isset($previewTema) data-bs-theme="{{ $previewTema }}" @endisset>
<head>
    <x-site-head :title="$title.' — '.$nfAuth['brand_name']" :description="$subtitle" :leve="true" />
    {{-- Crítico inline: garante split 50/50 mesmo com CSS antigo em cache.
         A regra legada .nf-auth-showcase{max-width:30rem} travava a vitrine em 384px. --}}
    <style>@media(min-width:992px){.nf-auth-split{display:grid !important;grid-template-columns:1fr 1fr !important;width:100vw !important;max-width:none !important}.nf-auth-split>.nf-auth-showcase{display:flex !important;width:auto !important;min-width:0 !important;max-width:none !important;justify-self:stretch !important}.nf-auth-split>.nf-auth-panel{width:auto !important;min-width:0 !important;max-width:none !important;justify-self:stretch !important}}</style>
</head>
<body>
    <x-skip-links />
    <div class="nf-auth-split">
        <aside class="nf-auth-showcase nf-auth-preset-{{ $nfAuth['auth_background_preset'] }} nf-auth-tone-{{ $nfAuth['auth_tone'] }}" aria-hidden="true">
            @if ($nfAuth['auth_cover_image'])<img class="nf-auth-cover" src="{{ $nfAuth['auth_cover_image'] }}" alt="" style="opacity:{{ 1 - max(0,min(90,(int)$nfAuth['auth_overlay']))/100 }}">@endif
            <div class="nf-auth-brand nf-auth-brand--{{ $nfAuth['brand_align'] }} nf-auth-brandpos--{{ $nfAuth['brand_auth_position'] }}{{ $nfAuth['brand_frame'] === 'destaque' ? ' nf-auth-brand--frame' : '' }}" style="transform:translate({{ (int)$nfAuth['brand_offset_x'] }}px,{{ (int)$nfAuth['brand_offset_y'] }}px)">
                <x-ui.brand-mark :lado="max(20,min(96,(int)$nfAuth['brand_logo_size']))" />
                <span><span class="nf-auth-brand-name">{{ $nfAuth['brand_name'] }}</span><br><span class="nf-auth-brand-tag">{{ $nfAuth['brand_tagline'] }}</span></span>
            </div>
            @if ($nfAuth['emblem_visible'] === '1')
                <div class="nf-auth-emblem nf-auth-emblem--{{ $nfAuth['emblem_align'] }} nf-auth-emblemv--{{ $nfAuth['emblem_align_v'] ?? 'centro' }}" style="opacity:{{ max(0,min(100,(int)$nfAuth['emblem_opacity']))/100 }};transform:translate({{ (int)$nfAuth['emblem_offset_x'] }}px,{{ (int)$nfAuth['emblem_offset_y'] }}px) rotate({{ (int)$nfAuth['emblem_rotate'] }}deg)">
                    @php($nfEmblemW = max(80, min(420, (int) $nfAuth['emblem_size'])))
                    @if ($nfAuth['emblem_source'] === 'imagem' && $nfAuth['emblem_image'])<img src="{{ $nfAuth['emblem_image'] }}" alt="" width="{{ $nfEmblemW }}" style="--nf-emblem-w:{{ $nfEmblemW }}px">
                    @elseif ($nfAuth['emblem_source'] === 'oficial')<img src="{{ asset('img/logo-nexus-480.png') }}" alt="" width="480" height="422" decoding="async" fetchpriority="high" style="--nf-emblem-w:{{ $nfEmblemW }}px">@else<img src="{{ $nfAuth['logo_url'] ?: asset('img/logo-nexus-480.png') }}" alt="" decoding="async" fetchpriority="high" style="--nf-emblem-w:{{ $nfEmblemW }}px">@endif
                </div>
            @endif
            <div class="nf-auth-showcase-copy">
                <p class="nf-label">{{ $nfAuth['auth_eyebrow'] }}</p>
                <p class="nf-auth-showcase-title">{{ $nfAuth['auth_showcase_title'] }}</p>
                <p class="nf-auth-showcase-text">{{ $nfAuth['auth_showcase_subtitle'] }}</p>
                @if ($nfAuth['auth_location'])<p class="nf-auth-showcase-text">{{ $nfAuth['auth_location'] }}</p>@endif
                <p class="nf-auth-secure"><i class="fa-solid fa-shield-halved"></i> Acesso protegido, permissões por perfil e auditoria das operações.</p>
            </div>
        </aside>

        <section class="nf-auth-panel">
            <div class="nf-auth-actions">
                <a class="nf-auth-site-link" href="{{ $back ?? route('welcome') }}" aria-label="{{ $label }}" title="{{ $label }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></a>
                <x-ui.theme-toggle />
            </div>
            <main class="nf-auth-main" id="conteudo">
                <div class="nf-auth-card">
                    <p class="nf-auth-greeting">{{ (now()->hour < 12 ? 'Bom dia' : (now()->hour < 18 ? 'Boa tarde' : 'Boa noite')) . ' · ' . ucfirst(now()->translatedFormat('l, d \d\e F')) }}</p>
                    <h1 class="nf-auth-title">{{ $title }}</h1>
                    @if ($subtitle)<p class="nf-auth-subtitle">{{ $subtitle }}</p>@endif
                    {{ $slot }}
                    <p class="nf-auth-app-note"><i class="fa-solid fa-mobile-screen-button me-1" aria-hidden="true"></i>Equipe externa: use o aplicativo {{ $nfAuth['brand_name'] }} com o mesmo e-mail e senha.</p>
                </div>
            </main>
            <footer class="nf-auth-footer">
                <span>{{ $nfAuth['footer_copyright'] }}. Todos os direitos reservados.</span>
                <span>{{ $nfAuth['footer_credit'] }}</span>
            </footer>
        </section>
    </div>
    <x-ui.loading-screen />
    <x-flash-messages />
</body>
</html>
