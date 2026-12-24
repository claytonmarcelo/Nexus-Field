/*
 * JavaScript das telas abertas de acesso: sem jQuery, Bootstrap, AdminLTE,
 * Toastr, Summernote ou Leaflet. Só o que login, cadastro e recuperação usam.
 */
import * as theme from './nexusfield/theme';
import * as forms from './nexusfield/forms';
import * as passwords from './nexusfield/passwords';
import * as sessao from './nexusfield/session';
import { init as initFlash } from './nexusfield/auth-flash';
import * as preloader from './nexusfield/preloader';
import * as prefetch from './nexusfield/prefetch';

function initPublicNav() {
    const links = Array.from(document.querySelectorAll('[data-nf-public-nav]'));
    if (links.length === 0) {
        return;
    }

    const hashLinks = links.filter((link) => (link.getAttribute('href') || '').startsWith('#'));
    if (hashLinks.length === 0) {
        return;
    }

    const setActive = (key) => {
        links.forEach((link) => {
            link.classList.toggle('is-active', link.dataset.nfPublicNav === key);
        });
    };

    hashLinks.forEach((link) => {
        link.addEventListener('click', () => {
            setActive(link.dataset.nfPublicNav);
        });
    });

    if (typeof IntersectionObserver !== 'function') {
        return;
    }

    const sectionIds = ['modulos', 'planos', 'governanca'];
    const sections = sectionIds
        .map((id) => document.getElementById(id))
        .filter((el) => el !== null);

    if (sections.length === 0) {
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            const visible = entries
                .filter((entry) => entry.isIntersecting)
                .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];

            if (visible?.target?.id) {
                setActive(visible.target.id);
            }
        },
        { rootMargin: '-25% 0px -55% 0px', threshold: [0.1, 0.35, 0.6] },
    );

    sections.forEach((section) => observer.observe(section));

    window.addEventListener('scroll', () => {
        if (window.scrollY < 160) {
            setActive('topo');
        }
    }, { passive: true });
}

theme.init();
forms.init();
passwords.init();
sessao.init();
initFlash();
preloader.init();
prefetch.init();
initPublicNav();

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}
