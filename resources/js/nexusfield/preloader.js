/* Preloader global (CMS): aparece só se a transição passar de 420ms,
   preservando a sensação de velocidade em cliques/envios rápidos. */
export function init() {
    const overlay = document.getElementById('nf-loading-screen');
    if (!overlay || overlay.dataset.nfPreloaderInit === '1') return;
    overlay.dataset.nfPreloaderInit = '1';

    let timer = null;
    const hide = () => { window.clearTimeout(timer); overlay.hidden = true; };
    const schedule = () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => { overlay.hidden = false; }, 420);
    };

    window.addEventListener('pageshow', hide);
    window.addEventListener('load', hide);
    window.addEventListener('hashchange', hide);
    window.addEventListener('popstate', hide);

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0) return;
        const link = event.target?.closest?.('a[href]');
        if (!link) return;
        const href = link.getAttribute('href') || '';
        if (link.target === '_blank' || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
            || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:')
            || href.startsWith('tel:') || link.hasAttribute('download') || href.includes('/exportar')) return;
        try {
            const url = new URL(href, window.location.origin);
            if (url.origin !== window.location.origin || url.href === window.location.href) return;
            // Navegação para âncora no mesmo documento (ex.: `/#modulos` estando em `/`) não recarrega a página.
            if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash !== '') {
                hide();
                return;
            }
        } catch { return; }
        schedule();
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
        if (form.target === '_blank' || form.hasAttribute('data-nf-no-preloader')) return;
        schedule();
    });
}
