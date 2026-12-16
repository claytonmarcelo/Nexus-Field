@props([
    'variant' => 'orbital-gold',
    'mode' => 'compact',
    'tone' => 'dark',
    'label' => 'Carregando ambiente operacional…',
    'showBrand' => true,
    'speed' => 100,
])

@php
    $variante = array_key_exists($variant, \App\Support\PreloaderCatalog::VARIANTES) ? $variant : 'orbital-gold';
    $lado = $mode === 'full' ? 42 : 28;
@endphp

<div {{ $attributes->merge([
    'class' => "nf-preloader nf-preloader--{$variante} nf-preloader--{$mode} nf-preloader--{$tone}",
    'style' => '--nf-preloader-speed:'.max(25,min(200,(int)$speed))/100,
]) }}>
    <div class="nf-preloader-stage" aria-hidden="true">
        <span class="nf-preloader-ring nf-preloader-ring--a"></span>
        <span class="nf-preloader-ring nf-preloader-ring--b"></span>
        <span class="nf-preloader-bars">
            <i></i><i></i><i></i><i></i>
        </span>
        @if ($showBrand)
            <span class="nf-preloader-brand">
                <x-ui.brand-mark :lado="$lado" />
            </span>
        @endif
    </div>

    @if (filled($label))
        <p class="nf-preloader-label mb-0">{{ $label }}</p>
    @endif
</div>
