@props([
    'variant' => 'orbital-gold',
    'mode' => 'compact',
    'tone' => 'dark',
    'label' => 'Carregando ambiente operacional…',
    'showBrand' => true,
    'speed' => 100,
    'logoSize' => null,
    'bgStyle' => null,
])

@php
    $variante = array_key_exists($variant, \App\Support\PreloaderCatalog::VARIANTES) ? $variant : 'orbital-gold';
    $lado = $mode === 'full'
        ? ($logoSize !== null ? max(24, min(140, (int) $logoSize)) : 48)
        : 28;
    $stagePx = max(72, $lado + 34);
    $factor = max(25, min(200, (int) $speed)) / 100;
    $inlineStyle = '--nf-preloader-speed:'.$factor.';--nf-preloader-stage:'.$stagePx.'px;--nf-preloader-logo:'.$lado.'px;';
    if (is_string($bgStyle) && trim($bgStyle) !== '') {
        $inlineStyle .= 'background:'.trim($bgStyle).';';
    }
@endphp

<div {{ $attributes->merge([
    'class' => "nf-preloader nf-preloader--{$variante} nf-preloader--{$mode} nf-preloader--{$tone}",
    'style' => $inlineStyle,
]) }}>
    <div class="nf-preloader-stage" aria-hidden="true">
        <span class="nf-preloader-ring nf-preloader-ring--a"></span>
        <span class="nf-preloader-ring nf-preloader-ring--b"></span>
        <span class="nf-preloader-bars">
            <i></i><i></i><i></i><i></i>
        </span>
        <span class="nf-preloader-brand" @unless($showBrand) hidden @endunless>
            <x-ui.brand-mark :lado="$lado" />
        </span>
    </div>

    <p class="nf-preloader-label mb-0" @unless(filled($label)) hidden @endunless>{{ $label }}</p>
</div>
