{{-- Casca das telas abertas de acesso: cadastro, login, recuperação, redefinição
     e páginas de erro. Segue o padrão do site de referência: barra enxuta com
     marca, voltar e tema, cartão único com medalhão, título e subtítulo, sem rodapé. --}}
@props([
    'title',
    'subtitle' => null,
    'back' => null,
    'label' => 'Voltar',
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <x-site-head :title="$title.' — '.\App\Support\SiteContent::get('brand_name')" :description="$subtitle" :leve="true" />
</head>
<body>
    <x-skip-links />

    <div class="nf-public">
        <x-auth-topbar :back="$back ?? route('welcome')" :label="$label" />

        <main class="nf-auth" id="conteudo">
            @php($nfAuth = \App\Support\SiteContent::current())
            <aside class="nf-auth-showcase nf-auth-preset-{{ $nfAuth['auth_background_preset'] }} nf-auth-tone-{{ $nfAuth['auth_tone'] }}" aria-hidden="true" style="text-align:{{ ['esquerda'=>'left','direita'=>'right'][$nfAuth['brand_align']] ?? 'center' }}">
                <p class="nf-label">{{ $nfAuth['auth_eyebrow'] }}</p>
                <p class="nf-display nf-auth-showcase-title">{{ $nfAuth['auth_showcase_title'] }}</p>
                <p class="nf-auth-showcase-text">{{ $nfAuth['auth_showcase_subtitle'] }}</p>
                @if ($nfAuth['auth_location'])<p class="nf-auth-showcase-text">{{ $nfAuth['auth_location'] }}</p>@endif
                <ul class="nf-auth-showcase-list">
                    <li>Ordens e chamados com histórico completo</li>
                    <li>Agenda técnica e check-in com GPS</li>
                    <li>Estoque e financeiro na mesma base</li>
                </ul>
            </aside>
            <div class="nf-auth-card">
                {{-- O medalhão abre o cartão, como nas telas de acesso de referência.
                     É informação visual: o nome da página já está no título. --}}
                @if ($nfAuth['emblem_visible'] === '1')
                    <div class="nf-auth-marca" aria-hidden="true" style="opacity:{{ max(0,min(100,(int)$nfAuth['emblem_opacity']))/100 }};transform:translate({{ (int)$nfAuth['emblem_offset_x'] }}px,{{ (int)$nfAuth['emblem_offset_y'] }}px) rotate({{ (int)$nfAuth['emblem_rotate'] }}deg)">
                        @if ($nfAuth['emblem_source'] === 'imagem' && $nfAuth['emblem_image'])<img src="{{ $nfAuth['emblem_image'] }}" alt="" width="{{ max(16,min(256,(int)$nfAuth['emblem_size'])) }}">
                        @else<x-ui.brand-mark :lado="max(16,min(256,(int)$nfAuth['emblem_size']))" />@endif
                    </div>
                @endif
                @if ($nfAuth['auth_cover_image'])<img src="{{ $nfAuth['auth_cover_image'] }}" alt="" style="width:100%;border-radius:.5rem;opacity:{{ 1 - max(0,min(90,(int)$nfAuth['auth_overlay']))/100 }}">@endif

                <h1 class="nf-display nf-auth-title">{{ $title }}</h1>

                @if ($subtitle)
                    <p class="nf-auth-subtitle">{{ $subtitle }}</p>
                @endif

                {{ $slot }}

                <p class="nf-text-muted-2 small text-center mt-4 mb-0">
                    <i class="fa-solid fa-mobile-screen-button me-1" aria-hidden="true"></i>
                    Equipe externa: instale o aplicativo {{ \App\Support\SiteContent::get('brand_name') }} no celular e acesse com o mesmo e‑mail e senha.
                </p>
            </div>
        </main>
    </div>

    <x-flash-messages />
</body>
</html>
