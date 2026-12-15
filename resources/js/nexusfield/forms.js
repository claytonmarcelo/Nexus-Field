/*
 * Guarda de envio: um clique, uma request. Evita duplicar cadastro quando o
 * usuário clica duas vezes no mesmo botão enquanto o servidor responde.
 */
function setState(button, loading) {
    if (!button) {
        return;
    }

    button.dataset.loading = loading ? 'true' : 'false';
    button.disabled = loading;
    button.setAttribute('aria-busy', loading ? 'true' : 'false');
    button.classList.toggle('nf-btn-spinner', loading);
}

export function init() {
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('form[data-nf-guard]');

        if (!form || form.dataset.nfEnviando === 'true') {
            return;
        }

        // Com `novalidate` o navegador não cancela o envio por conta própria,
        // então o cancelamento é aqui, depois de mostrar os erros de validação.
        if (!form.reportValidity()) {
            event.preventDefault();
            return;
        }

        form.dataset.nfEnviando = 'true';
        setState(form.querySelector('button[type="submit"], input[type="submit"]'), true);
    });

    // Voltar pela histórico (bfcache) traria o botão travado.
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-nf-guard]').forEach((form) => {
            delete form.dataset.nfEnviando;
            setState(form.querySelector('button[type="submit"], input[type="submit"]'), false);
        });
    });

    // Drag-and-drop com pré-visualização imediata e dimensões para upload de marca.
    document.querySelectorAll('[data-nf-dropzone]').forEach((zona) => {
        const input = zona.querySelector('input[type="file"]');
        const caixa = zona.querySelector('[data-nf-dropzone-preview]');
        const img = zona.querySelector('[data-nf-dropzone-img]');
        const meta = zona.querySelector('[data-nf-dropzone-meta]');

        if (!input || !caixa || !img || !meta) {
            return;
        }

        let objectUrl = null;

        const atualizar = (arquivo) => {
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }

            if (!arquivo || !arquivo.type.startsWith('image/')) {
                caixa.hidden = true;
                return;
            }

            objectUrl = URL.createObjectURL(arquivo);
            const kb = (arquivo.size / 1024).toFixed(1).replace('.', ',');

            img.onload = () => {
                meta.textContent = `${img.naturalWidth}×${img.naturalHeight} px · ${kb} KB`;
                caixa.hidden = false;
            };
            img.src = objectUrl;
        };

        input.addEventListener('change', () => atualizar(input.files?.[0] ?? null));

        ['dragenter', 'dragover'].forEach((ev) => {
            zona.addEventListener(ev, (e) => {
                e.preventDefault();
                zona.classList.add('is-dragging');
            });
        });

        ['dragleave', 'drop'].forEach((ev) => {
            zona.addEventListener(ev, (e) => {
                e.preventDefault();
                zona.classList.remove('is-dragging');
            });
        });

        zona.addEventListener('drop', (e) => {
            const arquivo = e.dataTransfer?.files?.[0];
            if (!arquivo) {
                return;
            }

            const dt = new DataTransfer();
            dt.items.add(arquivo);
            input.files = dt.files;
            atualizar(arquivo);
        });
    });
}
