{{-- Barra inferior mobile (< 992px) dedicada e filtrada estritamente pelo perfil do usuário (Zero Trust RBAC). --}}
@props(['user'])

@php($tabs = \App\Support\Navigation::mobileTabs($user))

@if ($tabs !== [])
    <nav class="nf-mobile-nav d-lg-none" aria-label="Atalhos rápidos do perfil">
        @foreach ($tabs as $tab)
            <a href="{{ $tab['url'] }}"
                class="nf-mobile-nav-item{{ $tab['active'] ? ' is-active' : '' }}"
                @if ($tab['active']) aria-current="page" @endif>
                <i class="{{ $tab['icon'] }}" aria-hidden="true"></i>
                <span>{{ $tab['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
