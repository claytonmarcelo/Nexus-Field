/**
 * Motor de feedback imediato para o alerta crítico de saída de rota + bateria baixa.
 * Aciona som sintetizado (Web Audio API), vibração (`navigator.vibrate`) e
 * notificação nativa (best-effort), retornando exatamente os canais acionados
 * para auditoria no banco de dados.
 */

export type SoundProfile = 'sirene' | 'radar' | 'chime' | 'vibracao';
export type DeviceAlertMode = 'sound_vibrate' | 'custom_vibrate' | 'vibrate_only' | 'visual_only';

let sharedAudioCtx: AudioContext | null = null;

function getAudioContext(): AudioContext | null {
    try {
        const AudioCtor = window.AudioContext || (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
        if (!AudioCtor) return null;
        if (!sharedAudioCtx) {
            sharedAudioCtx = new AudioCtor();
        }
        return sharedAudioCtx;
    } catch {
        return null;
    }
}

export function unlockAlertAudio(): void {
    const ctx = getAudioContext();
    if (!ctx) return;
    if (ctx.state === 'suspended') {
        void ctx.resume().catch(() => {});
    }
}

function playToneSequence(ctx: AudioContext, profile: SoundProfile): void {
    const now = ctx.currentTime;

    const scheduleBeep = (
        freqStart: number,
        freqEnd: number,
        startOffset: number,
        duration: number,
        type: OscillatorType,
        gainPeak: number,
    ) => {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = type;
        osc.frequency.setValueAtTime(freqStart, now + startOffset);
        if (freqEnd !== freqStart) {
            osc.frequency.linearRampToValueAtTime(freqEnd, now + startOffset + duration);
        }
        gain.gain.setValueAtTime(0.0001, now + startOffset);
        gain.gain.exponentialRampToValueAtTime(gainPeak, now + startOffset + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + startOffset + duration);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(now + startOffset);
        osc.stop(now + startOffset + duration + 0.03);
    };

    if (profile === 'radar') {
        // 3 pulsos rápidos crescentes de radar
        scheduleBeep(1200, 1520, 0.0, 0.16, 'sine', 0.28);
        scheduleBeep(1200, 1520, 0.28, 0.16, 'sine', 0.28);
        scheduleBeep(1320, 1680, 0.56, 0.22, 'sine', 0.3);
    } else if (profile === 'chime') {
        // Acorde corporativo de atenção (Dó - Mi - Sol)
        scheduleBeep(523.25, 523.25, 0.0, 0.24, 'triangle', 0.28);
        scheduleBeep(659.25, 659.25, 0.22, 0.24, 'triangle', 0.28);
        scheduleBeep(783.99, 783.99, 0.44, 0.38, 'triangle', 0.3);
    } else {
        // Sirene alternada (padrão de atenção crítica)
        scheduleBeep(880, 620, 0.0, 0.26, 'sawtooth', 0.2);
        scheduleBeep(880, 620, 0.34, 0.26, 'sawtooth', 0.2);
        scheduleBeep(920, 660, 0.68, 0.3, 'sawtooth', 0.22);
    }
}

export async function playCustomAlert(
    soundProfile: SoundProfile,
    deviceMode: DeviceAlertMode,
    notificationText?: string,
): Promise<string[]> {
    const channels: string[] = ['modal'];

    const wantsSound =
        (deviceMode === 'sound_vibrate' || deviceMode === 'custom_vibrate')
        && soundProfile !== 'vibracao';
    const wantsVibration = deviceMode !== 'visual_only';

    if (wantsSound) {
        const ctx = getAudioContext();
        if (ctx) {
            try {
                if (ctx.state === 'suspended') {
                    await ctx.resume();
                }
                if (ctx.state === 'running') {
                    const effectiveProfile: SoundProfile = deviceMode === 'custom_vibrate' ? soundProfile : 'sirene';
                    playToneSequence(ctx, effectiveProfile);
                    channels.push('sound');
                    if (deviceMode === 'custom_vibrate') {
                        channels.push('custom_tone');
                    }
                }
            } catch {
                // Áudio pode estar bloqueado até o primeiro toque do usuário.
            }
        }
    }

    if (wantsVibration && typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
        try {
            const ok = navigator.vibrate([320, 120, 320, 120, 480]);
            if (ok !== false) {
                channels.push('vibration');
            }
        } catch {
            // Dispositivo sem suporte a vibração.
        }
    }

    if (
        notificationText
        && typeof window !== 'undefined'
        && 'Notification' in window
        && window.Notification.permission === 'granted'
    ) {
        try {
            new window.Notification('NEXUS-FIELD — Alerta de Rota e Bateria', {
                body: notificationText,
                tag: 'nf-route-battery-alert',
                requireInteraction: true,
            });
            channels.push('notification');
        } catch {
            // Falha silenciosa em navegadores sem suporte em primeiro plano.
        }
    }

    return Array.from(new Set(channels));
}
