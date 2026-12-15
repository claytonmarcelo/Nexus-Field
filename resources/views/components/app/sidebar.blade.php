{{-- Sidebar no contrato do AdminLTE 4: .app-sidebar > .sidebar-brand +
     .sidebar-wrapper > .sidebar-menu[data-lte-toggle="treeview"]. O estado
     (recolhida/aberta) vive no <body>, quem muda é o botão do navbar. O tema é o
     da página: sem `data-bs-theme` próprio ela herda do <html>, e é isso que faz o
     menu claro no dia claro e preto na noite de preto. --}}
@props(['user'])

@php
    $secoes = \App\Support\Navigation::for($user);
    $marca = $user->company?->logo_path ? asset('storage/'.mb_substr($user->company->logo_path, strlen('storage/'))) : null;
@endphp

<aside class="app-sidebar">
    <div class="sidebar-brand">
        <a class="brand-link" href="{{ route('welcome') }}" aria-label="NEXUS-FIELD, página inicial">
            @if ($marca !== null)
                {{-- A empresa em casa: a marca dela ocupa o medalhão, a palavra
                     da plataforma continua sendo o endereço do link. --}}
                <img class="nf-sidebar-logo" src="{{ $marca }}" alt="" aria-hidden="true">
            @else
                <x-ui.brand-mark lado="30" />
            @endif
            <span class="brand-text">
                <span class="nf-wordmark-lead">NEXUS</span><span class="nf-wordmark-tail">-FIELD</span>
            </span>
        </a>
    </div>

    <div class="sidebar-wrapper">
        <nav id="navigation" class="mt-2" aria-label="Menu principal">
            <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" data-accordion="false">
                @foreach ($secoes as $secao)
                    <li class="nav-header">{{ $secao['label'] }}</li>

                    @foreach ($secao['items'] as $item)
                        <li class="nav-item">
                            <a href="{{ $item['url'] }}" class="nav-link{{ $item['active'] ? ' active' : '' }}{{ ! empty($item['locked']) ? ' opacity-75' : '' }}"
                                @if ($item['active']) aria-current="page" @endif
                                @if (! empty($item['locked'])) title="Recurso disponível em plano superior — clique para ver planos" @endif>
                                <i class="nav-icon {{ $item['icon'] }}" aria-hidden="true"></i>
                                <p class="d-flex align-items-center justify-content-between gap-2 w-100">
                                    <span>{{ $item['label'] }}</span>
                                    @if (! empty($item['locked']))
                                        <i class="fa-solid fa-lock small" aria-label="Bloqueado no plano atual"></i>
                                    @endif
                                </p>
                            </a>
                        </li>
                    @endforeach
                @endforeach
            </ul>
        </nav>
    </div>
</aside>
