/*
 * Busca global (Ctrl+K / Cmd+K) filtrada pelos itens da sidebar visíveis ao
 * perfil autenticado, persistência do recolhimento da sidebar em localStorage,
 * fechamento da gaveta mobile com Esc e controle leve do overlay de preloader.
 */
const SIDEBAR_KEY = 'nf:sidebar-collapsed';

export function init() {
    initSidebarPersistence();
    initCommandPalette();
    initLoadingOverlay();
}

function initSidebarPersistence() {
    const body = document.body;
    if (!body || !document.querySelector('.app-sidebar')) {
        return;
    }

    try {
        if (window.innerWidth >= 992 && localStorage.getItem(SIDEBAR_KEY) === '1') {
            body.classList.add('sidebar-collapse');
        }
    } catch {
        // Ignora ambientes sem localStorage.
    }

    document.querySelectorAll('[data-lte-toggle="sidebar"]').forEach((btn) => {
        btn.addEventListener('click', () => {
            window.setTimeout(() => {
                try {
                    if (window.innerWidth >= 992) {
                        localStorage.setItem(SIDEBAR_KEY, body.classList.contains('sidebar-collapse') ? '1' : '0');
                    }
                } catch {
                    // noop
                }
            }, 60);
        });
    });

    // Fecha gaveta mobile com Esc.
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && body.classList.contains('sidebar-open')) {
            body.classList.remove('sidebar-open');
        }
    });
}

function initCommandPalette() {
    const links = Array.from(document.querySelectorAll('.app-sidebar .sidebar-menu .nav-link'))
        .map((el) => ({
            label: (el.querySelector('p')?.textContent || el.textContent || '').trim(),
            href: el.getAttribute('href') || '#',
            locked: el.classList.contains('opacity-75'),
        }))
        .filter((item) => item.label !== '' && item.href !== '#');

    if (links.length === 0) {
        return;
    }

    let modal = null;

    function close() {
        if (modal) {
            modal.hidden = true;
        }
    }

    function open() {
        if (!modal) {
            modal = document.createElement('div');
            modal.className = 'nf-cmd-backdrop';
            modal.innerHTML = `
                <div class="nf-cmd-dialog" role="dialog" aria-modal="true" aria-label="Busca rápida de módulos">
                    <div class="nf-cmd-head">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="search" class="nf-cmd-input" placeholder="Ir para módulo ou tela… (Esc para fechar)" autocomplete="off">
                        <kbd class="small opacity-75">Esc</kbd>
                    </div>
                    <ul class="nf-cmd-list"></ul>
                </div>
            `;
            document.body.appendChild(modal);

            modal.addEventListener('click', (e) => {
                if (e.target === modal) close();
            });

            const input = modal.querySelector('.nf-cmd-input');
            input.addEventListener('input', () => render(input.value));
            input.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    const first = modal.querySelector('.nf-cmd-list a');
                    if (first) window.location.href = first.href;
                }
            });
        }

        modal.hidden = false;
        const input = modal.querySelector('.nf-cmd-input');
        input.value = '';
        render('');
        window.setTimeout(() => input.focus(), 20);
    }

    function render(query) {
        const list = modal.querySelector('.nf-cmd-list');
        const q = query.trim().toLowerCase();
        const filtered = links.filter((item) => item.label.toLowerCase().includes(q)).slice(0, 12);

        list.innerHTML = '';
        if (filtered.length === 0) {
            const li = document.createElement('li');
            li.className = 'nf-cmd-empty';
            li.textContent = 'Nenhum módulo encontrado para esta conta.';
            list.appendChild(li);
            return;
        }

        filtered.forEach((item) => {
            const li = document.createElement('li');
            const a = document.createElement('a');
            a.href = item.href;
            a.textContent = item.locked ? `${item.label} (plano superior)` : item.label;
            li.appendChild(a);
            list.appendChild(li);
        });
    }

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            if (modal && !modal.hidden) {
                close();
            } else {
                open();
            }
        } else if (event.key === 'Escape' && modal && !modal.hidden) {
            close();
        }
    });
}

function initLoadingOverlay() {
    const overlay = document.getElementById('nf-loading-screen');
    if (!overlay) {
        return;
    }

    const hide = () => {
        overlay.hidden = true;
    };

    window.addEventListener('pageshow', hide);
    window.addEventListener('load', hide);

    // Exibe o preloader apenas se uma navegação demorar mais de 260ms,
    // preservando a sensação de velocidade instantânea em cliques rápidos.
    document.addEventListener('click', (event) => {
        const link = event.target?.closest?.('a[href]');
        if (!link) return;
        const href = link.getAttribute('href') || '';
        if (
            link.target === '_blank'
            || event.ctrlKey
            || event.metaKey
            || event.shiftKey
            || href.startsWith('#')
            || href.startsWith('javascript:')
            || link.hasAttribute('download')
            || href.includes('/exportar')
        ) {
            return;
        }

        try {
            const url = new URL(href, window.location.origin);
            if (url.origin !== window.location.origin || url.href === window.location.href) {
                return;
            }
        } catch {
            return;
        }

        const timer = window.setTimeout(() => {
            overlay.hidden = false;
        }, 260);

        window.addEventListener('pagehide', () => window.clearTimeout(timer), { once: true });
    });
}
