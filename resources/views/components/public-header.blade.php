{{-- Cabeçalho público no padrão Nexus Control, preservando a identidade verde/preto/branco do NEXUS-FIELD. --}}
@php
    $nfMarca = \App\Support\SiteContent::get('brand_name');
    $emInicio = request()->routeIs('welcome');
    $emPlanos = request()->routeIs('plans.index');
    $temPlanosNaHome = $emInicio && \App\Support\SiteContent::get('show_pricing') === '1';
@endphp
<header class="nf-public-header">
    <div class="container">
        <div class="nf-public-header-inner">
            <a class="nf-brand" href="{{ route('welcome') }}" aria-label="{{ $nfMarca }}, página inicial">
                <x-ui.brand-mark lado="30" />
                <span class="nf-wordmark">@if (str_contains($nfMarca, '-'))<span class="nf-wordmark-lead">{{ strstr($nfMarca, '-', true) }}</span><span class="nf-wordmark-tail">{{ strstr($nfMarca, '-') }}</span>@else{{ $nfMarca }}@endif</span>
            </a>

            <nav class="nf-public-nav" aria-label="Navegação principal">
                <a class="nf-public-nav-link{{ $emInicio ? ' is-active' : '' }}" href="{{ $emInicio ? '#topo' : route('welcome') }}" data-nf-public-nav="topo">Início</a>
                <a class="nf-public-nav-link" href="{{ $emInicio ? '#modulos' : route('welcome').'#modulos' }}" data-nf-public-nav="modulos">Módulos</a>
                <a class="nf-public-nav-link{{ $emPlanos ? ' is-active' : '' }}" href="{{ $temPlanosNaHome ? '#planos' : route('plans.index') }}" data-nf-public-nav="planos">Planos</a>
                <a class="nf-public-nav-link" href="{{ $emInicio ? '#governanca' : route('welcome').'#governanca' }}" data-nf-public-nav="governanca">Governança</a>
            </nav>

            <div class="nf-public-header-actions">
                <x-ui.theme-toggle class="nf-public-header-tema" />

                @auth
                    <x-ui.button href="{{ route('dashboard') }}" variant="primary" size="sm" icon="fa-solid fa-gauge-high">
                        Painel
                    </x-ui.button>
                @elseif (Route::has('login'))
                    <x-ui.button href="{{ route('login') }}" variant="primary" size="sm" icon="fa-solid fa-right-to-bracket">
                        Acessar
                    </x-ui.button>
                @endif
            </div>
        </div>
    </div>
</header>
