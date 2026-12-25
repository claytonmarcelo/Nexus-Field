{{-- Sidebar no contrato do AdminLTE 4: .app-sidebar > .sidebar-brand +
     .sidebar-wrapper > .sidebar-menu[data-lte-toggle="treeview"]. O estado
     (recolhida/aberta) vive no <body>, quem muda é o botão do navbar. O tema é o
     da página: sem `data-bs-theme` próprio ela herda do <html>, e é isso que faz o
     menu claro no dia claro e preto na noite de preto. --}}
@props(['user'])

@php
    $secoes = \App\Support\Navigation::for($user);
    $roleBadge = \App\Support\Navigation::roleBadge($user);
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
        <button type="button" class="nf-sidebar-close d-lg-none" data-lte-toggle="sidebar" aria-label="Fechar menu lateral">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <div class="nf-sidebar-role">
        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
        <span>{{ $roleBadge }}</span>
    </div>

    <div class="nf-sidebar-search">
        <i class="fa-solid fa-magnifying-glass nf-sidebar-search-icon" aria-hidden="true"></i>
        <input type="search" class="form-control form-control-sm" id="nf-menu-busca" placeholder="Buscar módulo…" aria-label="Buscar no menu">
        <kbd class="nf-sidebar-kbd">Ctrl+K</kbd>
    </div>

    <div class="sidebar-wrapper">
        <nav id="navigation" class="mt-2" aria-label="Menu principal">
            <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" data-accordion="false">
                @foreach ($secoes as $secao)
                    <li class="nav-header nf-sidebar-group" data-nf-group="{{ $secao['key'] }}" data-nf-group-active="{{ $secao['has_active'] ? '1' : '0' }}">
                        <button type="button" class="nf-sidebar-group-btn" aria-expanded="true" data-nf-group-toggle="{{ $secao['key'] }}">
                            <span>{{ $secao['label'] }}</span>
                            <i class="fa-solid fa-chevron-down nf-sidebar-group-chevron" aria-hidden="true"></i>
                        </button>
                    </li>

                    @foreach ($secao['items'] as $item)
                        <li class="nav-item" data-nf-group-items="{{ $secao['key'] }}" data-nf-menu-search="{{ $item['keywords'] ?? mb_strtolower($item['label']) }}">
                            <a href="{{ $item['url'] }}" class="nav-link{{ $item['active'] ? ' active' : '' }}{{ ! empty($item['locked']) ? ' opacity-75' : '' }}"
                                @if ($item['active']) aria-current="page" @endif
                                @if (! empty($item['locked'])) title="Recurso disponível em plano superior — clique para ver planos" @endif>
                                <i class="nav-icon {{ $item['icon'] }}" aria-hidden="true"></i>
                                <p class="d-flex align-items-center justify-content-between gap-2 w-100">
                                    <span>{{ $item['label'] }}</span>
                                    @if (! empty($item['locked']))
                                        <i class="fa-solid fa-lock small" aria-label="Bloqueado no plano atual"></i>
                                    @endif
                                    @if (! empty($item['badge']))
                                        <span class="nf-sidebar-badge">{{ $item['badge'] }}</span>
                                    @endif
                                </p>
                            </a>
                        </li>
                    @endforeach
                @endforeach

                <li class="nf-sidebar-empty" id="nf-menu-vazio" hidden>
                    <i class="fa-regular fa-compass" aria-hidden="true"></i>
                    <span>Nenhum módulo encontrado</span>
                </li>
            </ul>
        </nav>
    </div>
</aside>
<script>
(function(){
    const STORAGE_KEY = 'nf_sidebar_collapsed_groups';
    const input = document.getElementById('nf-menu-busca');
    const empty = document.getElementById('nf-menu-vazio');
    const groups = Array.from(document.querySelectorAll('[data-nf-group]'));
    const items = Array.from(document.querySelectorAll('[data-nf-menu-search]'));

    const loadCollapsed = () => {
        try {
            const raw = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
            return new Set(Array.isArray(raw) ? raw : []);
        } catch {
            return new Set();
        }
    };

    const saveCollapsed = (set) => {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(set)));
        } catch {}
    };

    const collapsed = loadCollapsed();

    const applyGroups = () => {
        const query = input ? input.value.trim().toLowerCase() : '';
        const searching = query !== '';
        let totalVisible = 0;

        groups.forEach((header) => {
            const key = header.dataset.nfGroup;
            const hasActive = header.dataset.nfGroupActive === '1';
            const btn = header.querySelector('[data-nf-group-toggle]');
            const groupItems = items.filter((el) => el.dataset.nfGroupItems === key);
            const isExpanded = searching || hasActive || !collapsed.has(key);

            if (btn) btn.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');

            let visibleInGroup = 0;
            groupItems.forEach((li) => {
                const match = !searching || (li.dataset.nfMenuSearch || '').includes(query);
                const show = match && isExpanded;
                li.hidden = !show;
                if (match) visibleInGroup++;
            });

            header.hidden = searching && visibleInGroup === 0;
            totalVisible += visibleInGroup;
        });

        if (empty) empty.hidden = !searching || totalVisible > 0;
    };

    groups.forEach((header) => {
        const key = header.dataset.nfGroup;
        const btn = header.querySelector('[data-nf-group-toggle]');
        if (!btn) return;
        btn.addEventListener('click', () => {
            if (collapsed.has(key)) {
                collapsed.delete(key);
            } else {
                collapsed.add(key);
            }
            saveCollapsed(collapsed);
            applyGroups();
        });
    });

    if (input) {
        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                input.focus();
                input.select();
            } else if (e.key === 'Escape' && document.activeElement === input && input.value !== '') {
                input.value = '';
                applyGroups();
                input.blur();
            }
        });
        input.addEventListener('input', applyGroups);
    }

    applyGroups();
})();
</script>
