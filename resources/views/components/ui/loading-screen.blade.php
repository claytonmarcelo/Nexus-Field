@php
    $cfg = \App\Support\PreloaderCatalog::current();
@endphp

@if ($cfg['enabled'])
    <div id="nf-loading-screen" class="nf-loading-overlay" role="status" aria-live="polite" hidden>
        <x-ui.preloader-variant
            :variant="$cfg['variant']"
            mode="full"
            tone="dark"
            :label="$cfg['label']"
            :showBrand="$cfg['show_brand']" :speed="$cfg['speed'] ?? 100"
        />
    </div>
@endif
