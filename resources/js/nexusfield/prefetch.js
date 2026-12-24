/*
 * Pré-carregamento discreto de navegação interna (hover/touchstart) nos links
 * do menu lateral e ações rápidas. Reduz a latência percebida entre telas sem
 * disparar requisições em ações destrutivas ou exportações.
 */
const jaBuscados = new Set();

function devePrefetch(link) {
    if (!link || !link.href) {
        return false;
    }

    if (link.target === '_blank' || link.hasAttribute('download')) {
        return false;
    }

    let destino;
    try {
        destino = new URL(link.href, window.location.origin);
    } catch {
        return false;
    }

    if (destino.origin !== window.location.origin) {
        return false;
    }

    if (destino.pathname === window.location.pathname && destino.search === window.location.search) {
        return false;
    }

    if (destino.pathname.includes('/exportar') || destino.pathname.includes('/download') || destino.pathname.includes('/logout')) {
        return false;
    }

    return !jaBuscados.has(destino.href);
}

function aquecer(link) {
    if (!devePrefetch(link)) {
        return;
    }

    const url = link.href;
    jaBuscados.add(url);

    const hint = document.createElement('link');
    hint.rel = 'prefetch';
    hint.href = url;
    hint.as = 'document';
    document.head.appendChild(hint);
}

export function init() {
    if (navigator.connection?.saveData) {
        return;
    }

    const seletor = '.sidebar-menu a.nav-link, .nf-quick-actions a, .nf-public-nav a, .nf-public-header-actions a';

    document.addEventListener('pointerenter', (event) => {
        const link = event.target?.closest?.(seletor);
        if (link) {
            aquecer(link);
        }
    }, true);

    document.addEventListener('touchstart', (event) => {
        const link = event.target?.closest?.(seletor);
        if (link) {
            aquecer(link);
        }
    }, { passive: true });
}
