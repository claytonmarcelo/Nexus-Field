/*
 * Interações da página Meu Perfil (/perfil):
 * - Cópia rápida de segredo 2FA e códigos de recuperação.
 * - Preferência local de som do sino + teste rápido via Web Audio API.
 */

const BELL_SOUND_KEY = 'nexusfield:sino_som';

function readBellSoundEnabled() {
    try {
        return window.localStorage?.getItem(BELL_SOUND_KEY) !== 'off';
    } catch {
        return true;
    }
}

function writeBellSoundEnabled(enabled) {
    try {
        window.localStorage?.setItem(BELL_SOUND_KEY, enabled ? 'on' : 'off');
    } catch {
        // Ignora ambientes sem storage
    }
}

function playBellChime() {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) {
        return false;
    }
    try {
        const ctx = new AudioCtx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(880, ctx.currentTime);
        osc.frequency.exponentialRampToValueAtTime(1174.66, ctx.currentTime + 0.09);
        gain.gain.setValueAtTime(0.001, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.14, ctx.currentTime + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.34);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.36);
        osc.onended = () => ctx.close().catch(() => {});
        return true;
    } catch {
        return false;
    }
}

export function init() {
    const root = document.querySelector('[data-nf-profile-page]');
    if (!root) {
        return;
    }

    // Botões de cópia rápida (chave 2FA e códigos de recuperação)
    root.querySelectorAll('[data-nf-copy-target]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const target = document.querySelector(btn.dataset.nfCopyTarget);
            const text = target ? target.textContent.trim() : '';
            if (!text) {
                return;
            }
            const originalHtml = btn.innerHTML;
            try {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const tmp = document.createElement('textarea');
                    tmp.value = text;
                    tmp.style.position = 'fixed';
                    tmp.style.opacity = '0';
                    document.body.appendChild(tmp);
                    tmp.select();
                    document.execCommand('copy');
                    tmp.remove();
                }
                btn.innerHTML = '<i class="fa-solid fa-check me-1" aria-hidden="true"></i>Copiado';
                if (window.Nf?.toast?.success) {
                    window.Nf.toast.success('Copiado para a área de transferência.');
                }
            } catch {
                if (window.Nf?.toast?.warning) {
                    window.Nf.toast.warning('Não foi possível copiar automaticamente. Selecione e copie manualmente.');
                }
            }
            window.setTimeout(() => {
                btn.innerHTML = originalHtml;
            }, 1800);
        });
    });

    // Preferência de som do sino + teste imediato
    const soundToggle = root.querySelector('[data-nf-bell-sound-toggle]');
    const soundTest = root.querySelector('[data-nf-bell-sound-test]');
    const soundStatus = root.querySelector('[data-nf-bell-sound-status]');

    const syncSoundUi = () => {
        const enabled = readBellSoundEnabled();
        if (soundToggle) {
            soundToggle.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            soundToggle.classList.toggle('btn-primary', enabled);
            soundToggle.classList.toggle('btn-outline-secondary', !enabled);
            soundToggle.innerHTML = enabled
                ? '<i class="fa-solid fa-volume-high me-1" aria-hidden="true"></i>Som de aviso: Ativo'
                : '<i class="fa-solid fa-volume-xmark me-1" aria-hidden="true"></i>Som de aviso: Silencioso';
        }
        if (soundStatus) {
            soundStatus.textContent = enabled
                ? 'Avisos sonoros ativados neste navegador.'
                : 'Avisos sonoros silenciados neste navegador.';
        }
    };

    if (soundToggle) {
        soundToggle.addEventListener('click', () => {
            const next = !readBellSoundEnabled();
            writeBellSoundEnabled(next);
            syncSoundUi();
            if (next) {
                playBellChime();
            }
        });
    }

    if (soundTest) {
        soundTest.addEventListener('click', () => {
            const ok = playBellChime();
            if (soundStatus) {
                soundStatus.textContent = ok
                    ? 'Toque de verificação reproduzido com sucesso.'
                    : 'Áudio não suportado neste navegador.';
            }
        });
    }

    syncSoundUi();
}
