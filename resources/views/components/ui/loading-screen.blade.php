@php
    $cfg = \App\Support\PreloaderCatalog::current();
    $bgCss = \App\Support\PreloaderCatalog::backgroundCss($cfg);
@endphp

@if ($cfg['enabled'])
    <div id="nf-loading-screen" class="nf-loading-overlay" role="status" aria-live="polite" style="background:{{ $bgCss }}" hidden>
        <x-ui.preloader-variant
            :variant="$cfg['variant']"
            mode="full"
            :tone="($cfg['text_tone'] ?? 'light') === 'dark' ? 'light' : 'dark'"
            :label="$cfg['label']"
            :showBrand="$cfg['show_brand']"
            :speed="$cfg['speed'] ?? 100"
            :logoSize="$cfg['logo_size'] ?? 48"
            :bgStyle="null"
        />
    </div>
@endif
