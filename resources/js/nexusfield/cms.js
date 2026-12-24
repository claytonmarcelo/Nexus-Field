/*
 * Motor interativo do painel CMS & Site Público (/cms).
 * - Snapshot + detecção de alterações pendentes (badge + barra flutuante + Descartar).
 * - Sincronia bidirecional slider <-> spinbutton numérico e color picker <-> hex.
 * - Drag-and-drop de imagens com prévia imediata e remoção explícita.
 * - Preview instantâneo (0ms, sem reload) nas 5 abas: acesso, preloader,
 *   boas-vindas, precos e rodape.
 */

const PRESET_CLASSES = [
    'nf-auth-preset-padrao',
    'nf-auth-preset-gradiente',
    'nf-auth-preset-floresta',
    'nf-auth-preset-ardosia',
    'nf-auth-preset-escuro',
    'nf-auth-preset-obsidiana',
    'nf-auth-preset-claro',
    'nf-auth-preset-menta',
];

const PRELOADER_CLASSES = [
    'orbital-gold',
    'hex-pulse',
    'gold-bars',
    'prism-orbit',
    'shimmer-bar',
    'morph-rings',
    'coin-flip',
    'radar-sweep',
    'halo-breath',
    'gps-beacon',
    'circuit-pulse',
    'dual-helix',
];

function serializeForm(form) {
    const data = [];
    const elements = form.querySelectorAll('input, textarea, select');
    elements.forEach((el) => {
        if (!el.name || el.disabled) {
            return;
        }
        if (el.type === 'file') {
            data.push(`${el.name}:file:${el.files && el.files.length ? el.files[0].name + ':' + el.files[0].size : ''}`);
        } else if (el.type === 'checkbox' || el.type === 'radio') {
            data.push(`${el.name}:${el.value}:${el.checked ? '1' : '0'}`);
        } else {
            data.push(`${el.name}:${el.value}`);
        }
    });
    return data.join('|');
}

function captureSnapshot(form) {
    const fields = [];
    form.querySelectorAll('input, textarea, select').forEach((el) => {
        if (el.type === 'file') {
            fields.push({ el, type: 'file' });
        } else if (el.type === 'checkbox' || el.type === 'radio') {
            fields.push({ el, type: el.type, checked: el.checked });
        } else {
            fields.push({ el, type: 'value', value: el.value });
        }
    });
    const imgs = [];
    form.querySelectorAll('[data-nf-drop-img]').forEach((img) => {
        imgs.push({ img, src: img.getAttribute('src') || '', hidden: img.hidden });
    });
    const empties = [];
    form.querySelectorAll('.nf-drop-empty').forEach((box) => {
        empties.push({ box, hidden: box.hidden });
    });
    const removeBtns = [];
    form.querySelectorAll('[data-nf-remove-btn]').forEach((btn) => {
        removeBtns.push({ btn, hidden: btn.hidden });
    });
    return {
        hash: serializeForm(form),
        fields,
        imgs,
        empties,
        removeBtns,
    };
}

function formatBRL(value) {
    const num = Number(value);
    if (!Number.isFinite(num) || num <= 0) {
        return 'Grátis';
    }
    return num.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function getFieldVal(form, name, fallback = '') {
    const checked = form.querySelector(`input[name="${name}"]:checked`);
    if (checked) {
        return checked.value;
    }
    const radios = form.querySelectorAll(`input[type="radio"][name="${name}"]`);
    if (radios.length > 0) {
        return fallback;
    }
    const checkbox = form.querySelector(`input[type="checkbox"][name="${name}"]`);
    if (checkbox) {
        return checkbox.checked ? checkbox.value : fallback;
    }
    const el = form.querySelector(`[name="${name}"]`);
    return el ? el.value : fallback;
}

function initSyncControls(form, notifyChange) {
    form.querySelectorAll('input[type="range"][data-nf-sync-num]').forEach((range) => {
        const num = document.getElementById(range.dataset.nfSyncNum);
        range.addEventListener('input', () => {
            if (num) {
                num.value = range.value;
            }
            notifyChange();
        });
    });

    form.querySelectorAll('input[type="number"][data-nf-sync-range]').forEach((num) => {
        const range = document.getElementById(num.dataset.nfSyncRange);
        num.addEventListener('input', () => {
            if (range && num.value !== '') {
                const min = Number(range.min);
                const max = Number(range.max);
                const clamped = Math.max(min, Math.min(max, Number(num.value)));
                if (Number.isFinite(clamped)) {
                    range.value = String(clamped);
                }
            }
            notifyChange();
        });
    });

    form.querySelectorAll('input[type="color"][data-nf-color-picker]').forEach((picker) => {
        const hex = document.getElementById(picker.dataset.nfColorPicker);
        picker.addEventListener('input', () => {
            if (hex) {
                hex.value = picker.value.toLowerCase();
            }
            notifyChange();
        });
    });

    form.querySelectorAll('input[type="text"][data-nf-color-hex]').forEach((hex) => {
        const picker = document.getElementById(hex.dataset.nfColorHex);
        hex.addEventListener('input', () => {
            if (picker && /^#[0-9a-fA-F]{6}$/.test(hex.value.trim())) {
                picker.value = hex.value.trim();
            }
            notifyChange();
        });
    });
}

function initUploads(form, notifyChange, onImageChange) {
    const objectUrls = new Map();

    const applyPreview = (target, src) => {
        const block = form.querySelector(`[data-nf-upload-block="${target}"]`);
        if (!block) {
            return;
        }
        const img = block.querySelector('[data-nf-drop-img]');
        const empty = block.querySelector('.nf-drop-empty');
        const removeBtn = block.querySelector('[data-nf-remove-btn]');
        if (img) {
            img.src = src || '';
            img.hidden = !src;
        }
        if (empty) {
            empty.hidden = Boolean(src);
        }
        if (removeBtn) {
            removeBtn.hidden = !src;
        }
        if (typeof onImageChange === 'function') {
            onImageChange(target, src);
        }
    };

    form.querySelectorAll('[data-nf-drop]').forEach((drop) => {
        const input = drop.querySelector('[data-nf-drop-input]');
        const target = drop.dataset.nfTarget;
        if (!input || !target) {
            return;
        }

        ['dragover', 'dragenter'].forEach((evt) => {
            drop.addEventListener(evt, (e) => {
                e.preventDefault();
                drop.classList.add('is-over');
            });
        });

        ['dragleave', 'drop'].forEach((evt) => {
            drop.addEventListener(evt, (e) => {
                e.preventDefault();
                drop.classList.remove('is-over');
            });
        });

        drop.addEventListener('drop', (e) => {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                input.files = e.dataTransfer.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        input.addEventListener('change', () => {
            const file = input.files && input.files[0];
            if (!file) {
                return;
            }
            if (objectUrls.has(target)) {
                URL.revokeObjectURL(objectUrls.get(target));
            }
            const url = URL.createObjectURL(file);
            objectUrls.set(target, url);
            const flag = form.querySelector(`[data-nf-remove-flag="${target}"]`);
            if (flag) {
                flag.value = '0';
            }
            applyPreview(target, url);
            notifyChange();
        });
    });

    form.querySelectorAll('[data-nf-remove-btn]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const target = btn.dataset.nfRemoveBtn;
            const block = form.querySelector(`[data-nf-upload-block="${target}"]`);
            if (!block) {
                return;
            }
            const input = block.querySelector('[data-nf-drop-input]');
            if (input) {
                input.value = '';
            }
            const hidden = form.querySelector(`[data-nf-url-hidden="${target}"]`);
            if (hidden) {
                hidden.value = '';
            }
            const flag = form.querySelector(`[data-nf-remove-flag="${target}"]`);
            if (flag) {
                flag.value = '1';
            }
            applyPreview(target, '');
            notifyChange();
        });
    });

    return {
        getUrl(target) {
            if (objectUrls.has(target)) {
                const block = form.querySelector(`[data-nf-upload-block="${target}"]`);
                const img = block ? block.querySelector('[data-nf-drop-img]') : null;
                if (img && !img.hidden && img.getAttribute('src')) {
                    return img.getAttribute('src');
                }
            }
            const flag = form.querySelector(`[data-nf-remove-flag="${target}"]`);
            if (flag && flag.value === '1') {
                return '';
            }
            const hidden = form.querySelector(`[data-nf-url-hidden="${target}"]`);
            return hidden ? hidden.value : '';
        },
        resetObjectUrls() {
            objectUrls.forEach((url) => URL.revokeObjectURL(url));
            objectUrls.clear();
        },
    };
}

function isLightHex(hex) {
    const clean = String(hex || '').trim();
    if (!/^#[0-9a-fA-F]{6}$/.test(clean)) {
        return false;
    }
    const r = parseInt(clean.slice(1, 3), 16);
    const g = parseInt(clean.slice(3, 5), 16);
    const b = parseInt(clean.slice(5, 7), 16);
    return (0.299 * r + 0.587 * g + 0.114 * b) > 155;
}

function buildBackgroundCss(mode, c1, c2, angle) {
    const safeC1 = /^#[0-9a-fA-F]{6}$/.test(String(c1 || '').trim()) ? String(c1).trim().toLowerCase() : '#05160c';
    const safeC2 = /^#[0-9a-fA-F]{6}$/.test(String(c2 || '').trim()) ? String(c2).trim().toLowerCase() : '#000000';
    const safeAngle = Math.max(0, Math.min(360, Number(angle) || 0));
    if (mode === 'solid') {
        return safeC1;
    }
    return `linear-gradient(${safeAngle}deg, ${safeC1} 0%, ${safeC2} 100%)`;
}

function setColorPair(pickerId, hexId, value) {
    const picker = document.getElementById(pickerId);
    const hex = document.getElementById(hexId);
    if (picker && /^#[0-9a-fA-F]{6}$/.test(String(value || ''))) {
        picker.value = value.toLowerCase();
    }
    if (hex && /^#[0-9a-fA-F]{6}$/.test(String(value || ''))) {
        hex.value = value.toLowerCase();
    }
}

function setRangePair(rangeId, numId, value) {
    const range = document.getElementById(rangeId);
    const num = document.getElementById(numId);
    if (range) {
        range.value = String(value);
    }
    if (num) {
        num.value = String(value);
    }
}

function initAcesso(form, root, uploads, notifyChange) {
    const preview = document.getElementById('nf-cms-preview');
    if (!preview) {
        return () => {};
    }
    const acessoRoot = form.querySelector('[data-nf-cms-acesso]');
    const brandLogoEl = preview.querySelector('[data-pv="brand-logo"]');
    const emblemImgEl = preview.querySelector('[data-pv="emblem-img"]');
    const initialBrandSrc = brandLogoEl ? (brandLogoEl.getAttribute('src') || '') : '';
    const defaultLogo = (acessoRoot && acessoRoot.dataset.nfDefaultLogo)
        || root.dataset.nfDefaultLogo
        || initialBrandSrc
        || '/img/logo-nexus-480.png';

    [brandLogoEl, emblemImgEl].forEach((img) => {
        if (!img) {
            return;
        }
        img.addEventListener('error', () => {
            if (defaultLogo && img.getAttribute('src') !== defaultLogo) {
                img.src = defaultLogo;
            }
        });
    });

    const openLink = document.getElementById('nf-cms-open-preview');
    let tela = preview.dataset.previewTela || 'login';
    let tema = preview.dataset.previewTema || 'escuro';

    const sync = () => {
        const primary = getFieldVal(form, 'primary_color', '#1c6b28');
        preview.style.setProperty('--nf-live-primary', primary);
        preview.dataset.previewTela = tela;
        preview.dataset.previewTema = tema;

        const showcase = preview.querySelector('[data-pv="showcase"]');
        const preset = getFieldVal(form, 'auth_background_preset', 'padrao');
        const tone = getFieldVal(form, 'auth_tone', 'escuro');
        const authBgMode = getFieldVal(form, 'auth_bg_mode', 'preset');
        const authBgC1 = getFieldVal(form, 'auth_bg_color_1', '#05160c');
        const authBgC2 = getFieldVal(form, 'auth_bg_color_2', '#000000');
        const authBgAngle = getFieldVal(form, 'auth_bg_angle', '160');

        form.querySelectorAll('[data-nf-acesso-bg-preset]').forEach((el) => {
            el.hidden = authBgMode !== 'preset';
        });
        form.querySelectorAll('[data-nf-acesso-bg-custom]').forEach((el) => {
            el.hidden = authBgMode === 'preset';
        });
        form.querySelectorAll('[data-nf-acesso-bg-gradient-only]').forEach((el) => {
            el.hidden = authBgMode !== 'gradient';
        });

        if (showcase) {
            showcase.classList.remove(...PRESET_CLASSES, 'nf-auth-tone-auto', 'nf-auth-tone-escuro', 'nf-auth-tone-claro');
            showcase.classList.add(`nf-auth-preset-${preset}`, `nf-auth-tone-${tone}`);
            if (authBgMode === 'solid' || authBgMode === 'gradient') {
                showcase.style.background = buildBackgroundCss(authBgMode, authBgC1, authBgC2, authBgAngle);
            } else {
                showcase.style.background = '';
            }
        }

        const coverUrl = uploads.getUrl('auth_cover_image');
        const overlay = Math.max(0, Math.min(90, Number(getFieldVal(form, 'auth_overlay', '40'))));
        const cover = preview.querySelector('[data-pv="cover"]');
        if (cover) {
            cover.src = coverUrl || '';
            cover.hidden = !coverUrl;
            cover.style.opacity = String(1 - overlay / 100);
        }

        const logoUrl = uploads.getUrl('logo_url') || defaultLogo;
        const brandLogo = preview.querySelector('[data-pv="brand-logo"]');
        const brandSize = Math.max(20, Math.min(96, Number(getFieldVal(form, 'brand_logo_size', '34'))));
        if (brandLogo) {
            brandLogo.src = logoUrl;
            const px = `${Math.max(18, Math.round(brandSize * 0.72))}px`;
            brandLogo.style.width = px;
            brandLogo.style.height = px;
        }

        const brandWrap = preview.querySelector('[data-pv="brand-wrap"]');
        if (brandWrap) {
            const align = getFieldVal(form, 'brand_align', 'esquerda');
            const pos = getFieldVal(form, 'brand_auth_position', 'topo');
            const frame = getFieldVal(form, 'brand_frame', 'nenhuma');
            const bx = Number(getFieldVal(form, 'brand_offset_x', '0')) * 0.45;
            const by = Number(getFieldVal(form, 'brand_offset_y', '0')) * 0.45;
            brandWrap.className = `nf-auth-live-brand nf-auth-brand--${align} nf-auth-brandpos--${pos}${frame === 'destaque' ? ' nf-auth-brand--frame' : ''}`;
            brandWrap.style.transform = `translate(${bx}px, ${by}px)`;
        }

        const setText = (selector, text) => {
            const el = preview.querySelector(selector);
            if (el) {
                el.textContent = text;
            }
        };

        setText('[data-pv="brand-name"]', getFieldVal(form, 'brand_name', 'NEXUS-FIELD'));
        setText('[data-pv="brand-tag"]', getFieldVal(form, 'brand_tagline', ''));
        setText('[data-pv="eyebrow"]', getFieldVal(form, 'auth_eyebrow', ''));
        setText('[data-pv="showcase-title"]', getFieldVal(form, 'auth_showcase_title', ''));
        setText('[data-pv="showcase-subtitle"]', getFieldVal(form, 'auth_showcase_subtitle', ''));

        const locEl = preview.querySelector('[data-pv="location"]');
        const locVal = getFieldVal(form, 'auth_location', '').trim();
        if (locEl) {
            locEl.textContent = locVal;
            locEl.hidden = !locVal;
        }

        const emblemVisible = getFieldVal(form, 'emblem_visible', '0') === '1';
        const emblemWrap = preview.querySelector('[data-pv="emblem-wrap"]');
        const emblemImg = preview.querySelector('[data-pv="emblem-img"]');
        if (emblemWrap && emblemImg) {
            emblemWrap.hidden = !emblemVisible;
            const source = getFieldVal(form, 'emblem_source', 'logo');
            const customEmblem = uploads.getUrl('emblem_image');
            emblemImg.src = (source === 'imagem' ? (customEmblem || logoUrl) : (source === 'oficial' ? defaultLogo : logoUrl)) || defaultLogo;
            const eSize = Math.max(80, Math.min(500, Number(getFieldVal(form, 'emblem_size', '340'))));
            emblemImg.style.width = `${Math.max(44, Math.round(eSize * 0.38))}px`;
            const eAlign = getFieldVal(form, 'emblem_align', 'centro');
            const eAlignV = getFieldVal(form, 'emblem_align_v', 'centro');
            const eOpacity = Math.max(0, Math.min(100, Number(getFieldVal(form, 'emblem_opacity', '100')))) / 100;
            const ex = Number(getFieldVal(form, 'emblem_offset_x', '0')) * 0.35;
            const ey = Number(getFieldVal(form, 'emblem_offset_y', '0')) * 0.35;
            const rot = Number(getFieldVal(form, 'emblem_rotate', '0'));
            emblemWrap.className = `nf-auth-live-emblem nf-auth-emblem--${eAlign} nf-auth-emblemv--${eAlignV}`;
            emblemWrap.style.opacity = String(eOpacity);
            emblemWrap.style.transform = `translate(${ex}px, ${ey}px) rotate(${rot}deg)`;
        }

        const titleMap = {
            login: ['login_title', 'login_subtitle'],
            cadastro: ['register_title', 'register_subtitle'],
            recuperar: ['forgot_title', 'forgot_subtitle'],
        };
        const [tKey, sKey] = titleMap[tela] || titleMap.login;
        setText('[data-pv="form-title"]', getFieldVal(form, tKey, ''));
        setText('[data-pv="form-subtitle"]', getFieldVal(form, sKey, ''));
        setText('[data-pv="tema-pill"]', tema === 'claro' ? 'Claro' : 'Escuro');

        preview.querySelectorAll('[data-pv-screen]').forEach((box) => {
            box.hidden = box.dataset.pvScreen !== tela;
        });

        form.querySelectorAll('[data-nf-overlay-preset]').forEach((btn) => {
            const active = Number(btn.dataset.nfOverlayPreset) === overlay;
            btn.classList.toggle('btn-primary', active);
            btn.classList.toggle('btn-outline-secondary', !active);
        });
    };

    form.querySelectorAll('[data-nf-preview-tela]').forEach((btn) => {
        btn.addEventListener('click', () => {
            tela = btn.dataset.nfPreviewTela;
            form.querySelectorAll('[data-nf-preview-tela]').forEach((other) => {
                const active = other === btn;
                other.classList.toggle('btn-primary', active);
                other.classList.toggle('btn-outline-secondary', !active);
                other.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            if (openLink && btn.dataset.nfPreviewUrl) {
                openLink.href = `${btn.dataset.nfPreviewUrl}?tema=${tema}`;
            }
            sync();
        });
    });

    form.querySelectorAll('[data-nf-preview-tema]').forEach((btn) => {
        btn.addEventListener('click', () => {
            tema = btn.dataset.nfPreviewTema;
            form.querySelectorAll('[data-nf-preview-tema]').forEach((other) => {
                const active = other === btn;
                other.classList.toggle('btn-primary', active);
                other.classList.toggle('btn-outline-secondary', !active);
                other.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            const activeTelaBtn = form.querySelector('[data-nf-preview-tela].btn-primary');
            if (openLink && activeTelaBtn && activeTelaBtn.dataset.nfPreviewUrl) {
                openLink.href = `${activeTelaBtn.dataset.nfPreviewUrl}?tema=${tema}`;
            }
            sync();
        });
    });

    form.querySelectorAll('[data-nf-overlay-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const range = document.getElementById('cms-auth_overlay');
            const num = document.getElementById('num-auth_overlay');
            if (range) {
                range.value = btn.dataset.nfOverlayPreset;
            }
            if (num) {
                num.value = btn.dataset.nfOverlayPreset;
            }
            notifyChange();
        });
    });

    const resets = {
        brand: { brand_logo_size: 34, brand_offset_x: 0, brand_offset_y: 0 },
        emblem: { emblem_size: 340, emblem_opacity: 100, emblem_offset_x: 0, emblem_offset_y: 0, emblem_rotate: 0 },
    };
    form.querySelectorAll('[data-nf-reset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            Object.entries(resets[btn.dataset.nfReset] || {}).forEach(([name, val]) => {
                const range = document.getElementById(`cms-${name}`);
                const num = document.getElementById(`num-${name}`);
                if (range) {
                    range.value = String(val);
                }
                if (num) {
                    num.value = String(val);
                }
            });
            notifyChange();
        });
    });

    sync();
    return sync;
}

function isBackgroundLight(mode, c1, c2) {
    const lum = (hex) => {
        const clean = String(hex || '').trim();
        if (!/^#[0-9a-fA-F]{6}$/.test(clean)) {
            return 0;
        }
        const r = parseInt(clean.slice(1, 3), 16);
        const g = parseInt(clean.slice(3, 5), 16);
        const b = parseInt(clean.slice(5, 7), 16);
        return 0.299 * r + 0.587 * g + 0.114 * b;
    };
    const avg = mode === 'solid' ? lum(c1) : (lum(c1) + lum(c2)) / 2;
    return avg > 145;
}

function initPreloader(form, notifyChange) {
    const input = document.getElementById('nf-cms-variant');
    const stage = document.getElementById('nf-cms-stage');
    const labelInput = document.getElementById('nf-cms-label');
    const showBrandInput = document.getElementById('nf-cms-show-brand');
    const enabledInput = document.getElementById('nf-cms-enabled');
    const enabledStatus = document.getElementById('nf-cms-enabled-status');
    const speedInput = document.getElementById('nf-cms-speed');
    const logoSizeInput = document.getElementById('nf-cms-logo-size');
    const textToneInput = document.getElementById('nf-cms-text-tone');
    const contrastHint = document.getElementById('nf-cms-contrast-hint');
    const contrastMsg = document.getElementById('nf-cms-contrast-msg');
    const emblemSizeInput = document.getElementById('nf-cms-emblem-size');
    const authPreview = document.getElementById('nf-preloader-auth-preview');
    const authLogo = document.getElementById('nf-preloader-auth-logo');
    const emblemReadout = document.getElementById('nf-preloader-emblem-readout');
    const authBgLabel = document.getElementById('nf-preloader-auth-bg-label');

    if (!stage || !input) {
        return () => {};
    }

    const sync = () => {
        const variant = input.value;
        PRELOADER_CLASSES.forEach((slug) => stage.classList.remove(`nf-preloader--${slug}`));
        stage.classList.add(`nf-preloader--${variant}`);

        form.querySelectorAll('[data-nf-pick-variant]').forEach((btn) => {
            const active = btn.dataset.nfPickVariant === variant;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            const badge = btn.querySelector('.nf-preloader-badge');
            if (badge) {
                badge.hidden = !active;
            }
        });

        const lbl = stage.querySelector('.nf-preloader-label');
        if (lbl && labelInput) {
            lbl.textContent = labelInput.value;
            lbl.hidden = labelInput.value.trim() === '';
        }

        const brand = stage.querySelector('.nf-preloader-brand');
        if (brand && showBrandInput) {
            brand.hidden = !showBrandInput.checked;
        }

        const ativo = !enabledInput || enabledInput.checked;
        stage.style.opacity = ativo ? '1' : '.35';
        stage.style.filter = ativo ? '' : 'grayscale(1)';
        if (enabledStatus) {
            enabledStatus.textContent = ativo
                ? 'Preloader ativo: exibido automaticamente nas transições de tela.'
                : 'Preloader desativado: preview ilustrativo (não aparece nas transições).';
        }

        if (speedInput) {
            const factor = Number(speedInput.value) / 100;
            form.querySelectorAll('.nf-preloader').forEach((el) => {
                el.style.setProperty('--nf-preloader-speed', String(factor));
            });
        }

        // Tamanho da logo no Preloader
        if (logoSizeInput) {
            const logoPx = Math.max(24, Math.min(140, Number(logoSizeInput.value) || 48));
            const stagePx = Math.max(72, logoPx + 34);
            stage.style.setProperty('--nf-preloader-logo', `${logoPx}px`);
            stage.style.setProperty('--nf-preloader-stage', `${stagePx}px`);
        }

        // Fundo do Preloader (cor sólida ou degradê limpo)
        const bgMode = getFieldVal(form, 'bg_mode', 'gradient');
        const bgC1 = getFieldVal(form, 'bg_color_1', '#05160c');
        const bgC2 = getFieldVal(form, 'bg_color_2', '#000000');
        const bgAngle = getFieldVal(form, 'bg_angle', '160');
        const preloaderBg = buildBackgroundCss(bgMode, bgC1, bgC2, bgAngle);
        stage.style.background = preloaderBg;

        // Cor do texto do Preloader (persistida no banco via text_tone)
        const textTone = textToneInput && textToneInput.value === 'dark' ? 'dark' : 'light';
        const cssToneClass = textTone === 'dark' ? 'nf-preloader--light' : 'nf-preloader--dark';
        const textColorHex = textTone === 'dark' ? '#0e1f14' : '#f4fbf2';
        stage.classList.remove('nf-preloader--dark', 'nf-preloader--light');
        stage.classList.add(cssToneClass);
        stage.style.color = textColorHex;
        if (lbl) {
            lbl.style.color = textColorHex;
        }

        form.querySelectorAll('[data-nf-text-tone]').forEach((btn) => {
            const active = btn.dataset.nfTextTone === textTone;
            btn.classList.toggle('btn-primary', active);
            btn.classList.toggle('btn-outline-secondary', !active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        const bgIsLight = isBackgroundLight(bgMode, bgC1, bgC2);
        const lowContrast = (textTone === 'dark' && !bgIsLight) || (textTone === 'light' && bgIsLight);
        if (contrastHint) {
            contrastHint.hidden = !lowContrast;
            if (lowContrast && contrastMsg) {
                contrastMsg.textContent = textTone === 'dark'
                    ? 'Texto escuro sobre fundo escuro: clique abaixo para clarear o fundo e garantir leitura.'
                    : 'Texto claro sobre fundo claro: clique abaixo para escurecer o fundo e garantir leitura.';
            }
        }

        form.querySelectorAll('[data-nf-bg-gradient-only]').forEach((el) => {
            el.hidden = bgMode !== 'gradient';
        });

        // Tamanho da logo e fundo das telas de Login, Cadastro e Recuperar Senha
        const emblemPx = emblemSizeInput ? Math.max(80, Math.min(500, Number(emblemSizeInput.value) || 340)) : 340;
        const authBgMode = getFieldVal(form, 'auth_bg_mode', 'preset');
        const authBgC1 = getFieldVal(form, 'auth_bg_color_1', '#05160c');
        const authBgC2 = getFieldVal(form, 'auth_bg_color_2', '#000000');
        const authBgAngle = getFieldVal(form, 'auth_bg_angle', '160');
        const authTone = getFieldVal(form, 'auth_tone', 'escuro');

        form.querySelectorAll('[data-nf-auth-bg-custom]').forEach((el) => {
            el.hidden = authBgMode === 'preset';
        });
        form.querySelectorAll('[data-nf-auth-bg-gradient-only]').forEach((el) => {
            el.hidden = authBgMode !== 'gradient';
        });

        if (emblemReadout) {
            emblemReadout.textContent = `${emblemPx} px`;
        }
        if (authLogo) {
            authLogo.style.width = `${Math.max(44, Math.round(emblemPx * 0.42))}px`;
        }
        if (authBgLabel) {
            authBgLabel.textContent = authBgMode === 'solid'
                ? 'Cor sólida'
                : (authBgMode === 'gradient' ? `Degradê ${authBgAngle}°` : 'Preset do tema');
        }
        if (authPreview) {
            authPreview.classList.remove('nf-auth-tone-auto', 'nf-auth-tone-escuro', 'nf-auth-tone-claro');
            const effectiveTone = authTone === 'auto'
                ? (isLightHex(authBgC1) ? 'claro' : 'escuro')
                : authTone;
            authPreview.classList.add(`nf-auth-tone-${effectiveTone}`);
            if (authBgMode === 'solid' || authBgMode === 'gradient') {
                authPreview.style.background = buildBackgroundCss(authBgMode, authBgC1, authBgC2, authBgAngle);
            } else {
                authPreview.style.background = '';
            }
        }
    };

    form.querySelectorAll('[data-nf-pick-variant]').forEach((btn) => {
        btn.addEventListener('click', () => {
            input.value = btn.dataset.nfPickVariant;
            notifyChange();
        });
    });

    form.querySelectorAll('[data-nf-text-tone]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (textToneInput) {
                textToneInput.value = btn.dataset.nfTextTone === 'dark' ? 'dark' : 'light';
            }
            notifyChange();
        });
    });

    const fixContrastBtn = form.querySelector('[data-nf-fix-contrast]');
    if (fixContrastBtn) {
        fixContrastBtn.addEventListener('click', () => {
            const textTone = textToneInput && textToneInput.value === 'dark' ? 'dark' : 'light';
            if (textTone === 'dark') {
                setColorPair('nf-cms-bg-color-1', 'nf-cms-bg-color-1-hex', '#eef7ee');
                setColorPair('nf-cms-bg-color-2', 'nf-cms-bg-color-2-hex', '#c8e8d3');
            } else {
                setColorPair('nf-cms-bg-color-1', 'nf-cms-bg-color-1-hex', '#05160c');
                setColorPair('nf-cms-bg-color-2', 'nf-cms-bg-color-2-hex', '#000000');
            }
            notifyChange();
        });
    }

    form.querySelectorAll('[data-nf-bg-swatch]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.dataset.mode || 'gradient';
            const c1 = btn.dataset.c1 || '#05160c';
            const c2 = btn.dataset.c2 || '#000000';
            const angle = btn.dataset.angle || '160';
            const modeRadio = form.querySelector(`input[name="bg_mode"][value="${mode}"]`);
            if (modeRadio) {
                modeRadio.checked = true;
            }
            setColorPair('nf-cms-bg-color-1', 'nf-cms-bg-color-1-hex', c1);
            setColorPair('nf-cms-bg-color-2', 'nf-cms-bg-color-2-hex', c2);
            setRangePair('nf-cms-bg-angle', 'num-nf-cms-bg-angle', angle);

            // Ajusta o contraste do texto automaticamente conforme a luminância
            if (textToneInput) {
                textToneInput.value = isBackgroundLight(mode, c1, c2) ? 'dark' : 'light';
            }
            notifyChange();
        });
    });

    const syncBgBtn = form.querySelector('[data-nf-sync-bg-to-auth]');
    if (syncBgBtn) {
        syncBgBtn.addEventListener('click', () => {
            const bgMode = getFieldVal(form, 'bg_mode', 'gradient');
            const bgC1 = getFieldVal(form, 'bg_color_1', '#05160c');
            const bgC2 = getFieldVal(form, 'bg_color_2', '#000000');
            const bgAngle = getFieldVal(form, 'bg_angle', '160');
            const authModeRadio = form.querySelector(`input[name="auth_bg_mode"][value="${bgMode}"]`);
            if (authModeRadio) {
                authModeRadio.checked = true;
            }
            setColorPair('nf-cms-auth-bg-color-1', 'nf-cms-auth-bg-color-1-hex', bgC1);
            setColorPair('nf-cms-auth-bg-color-2', 'nf-cms-auth-bg-color-2-hex', bgC2);
            setRangePair('nf-cms-auth-bg-angle', 'num-nf-cms-auth-bg-angle', bgAngle);
            const authToneVal = isLightHex(bgC1) ? 'claro' : 'escuro';
            const authToneRadio = form.querySelector(`input[name="auth_tone"][value="${authToneVal}"]`);
            if (authToneRadio) {
                authToneRadio.checked = true;
            }
            notifyChange();
        });
    }

    const resetVisualBtn = form.querySelector('[data-nf-reset-preloader-visual]');
    if (resetVisualBtn) {
        resetVisualBtn.addEventListener('click', () => {
            setRangePair('nf-cms-emblem-size', 'num-nf-cms-emblem-size', 340);
            setRangePair('nf-cms-logo-size', 'num-nf-cms-logo-size', 48);
            notifyChange();
        });
    }

    const testBtn = document.getElementById('nf-cms-test-fullscreen');
    if (testBtn) {
        testBtn.addEventListener('click', () => {
            const prev = document.getElementById('nf-cms-fs-preview');
            if (prev) {
                prev.remove();
            }
            const bgMode = getFieldVal(form, 'bg_mode', 'gradient');
            const bgC1 = getFieldVal(form, 'bg_color_1', '#05160c');
            const bgC2 = getFieldVal(form, 'bg_color_2', '#000000');
            const bgAngle = getFieldVal(form, 'bg_angle', '160');
            const preloaderBg = buildBackgroundCss(bgMode, bgC1, bgC2, bgAngle);
            const logoPx = logoSizeInput ? Math.max(24, Math.min(140, Number(logoSizeInput.value) || 48)) : 48;
            const stagePx = Math.max(72, logoPx + 34);

            const overlay = document.createElement('div');
            overlay.id = 'nf-cms-fs-preview';
            overlay.className = 'nf-loading-overlay';
            overlay.setAttribute('role', 'status');
            overlay.setAttribute('aria-live', 'polite');
            overlay.style.cssText = 'position:fixed;inset:0;z-index:9999;display:grid;place-items:center;';
            overlay.style.background = preloaderBg;
            const textTone = textToneInput && textToneInput.value === 'dark' ? 'dark' : 'light';
            const textColorHex = textTone === 'dark' ? '#0e1f14' : '#f4fbf2';
            const clone = stage.cloneNode(true);
            clone.removeAttribute('id');
            clone.style.opacity = '1';
            clone.style.filter = '';
            clone.style.width = 'auto';
            clone.style.height = 'auto';
            clone.style.background = 'transparent';
            clone.style.border = '0';
            clone.style.boxShadow = 'none';
            clone.style.borderRadius = '0';
            clone.style.padding = '0';
            clone.style.minHeight = '0';
            clone.style.color = textColorHex;
            const cloneLabel = clone.querySelector('.nf-preloader-label');
            if (cloneLabel) {
                cloneLabel.style.color = textColorHex;
            }
            clone.style.setProperty('--nf-preloader-logo', `${logoPx}px`);
            clone.style.setProperty('--nf-preloader-stage', `${stagePx}px`);
            if (speedInput) {
                clone.style.setProperty('--nf-preloader-speed', String(Number(speedInput.value) / 100));
            }
            overlay.appendChild(clone);
            document.body.appendChild(overlay);
            window.setTimeout(() => overlay.remove(), 2000);
        });
    }

    sync();
    return sync;
}

function initBoasVindas(form, notifyChange) {
    const counter = document.getElementById('nf-cms-sections-count');
    const pillarsHidden = document.getElementById('cms-presentation_pillars');
    const pillarsEditor = form.querySelector('[data-nf-pillars-editor]');

    const hydratePillars = () => {
        if (!pillarsHidden || !pillarsEditor) {
            return;
        }
        const lines = pillarsHidden.value.split(/\r\n|\r|\n/).map((l) => l.trim()).filter(Boolean);
        const rows = pillarsEditor.querySelectorAll('.nf-pillar-row');
        rows.forEach((row, idx) => {
            const parts = (lines[idx] || '').split('|');
            const titleEl = row.querySelector('[data-nf-pillar-title]');
            const descEl = row.querySelector('[data-nf-pillar-desc]');
            if (titleEl) {
                titleEl.value = (parts[0] || '').trim();
            }
            if (descEl) {
                descEl.value = parts.slice(1).join('|').trim();
            }
        });
    };

    const serializePillars = () => {
        if (!pillarsHidden || !pillarsEditor) {
            return;
        }
        const out = [];
        pillarsEditor.querySelectorAll('.nf-pillar-row').forEach((row) => {
            const t = (row.querySelector('[data-nf-pillar-title]')?.value || '').trim();
            const d = (row.querySelector('[data-nf-pillar-desc]')?.value || '').trim();
            if (t || d) {
                out.push(d ? `${t} | ${d}` : t);
            }
        });
        pillarsHidden.value = out.join('\n');
    };

    const sync = () => {
        const checks = form.querySelectorAll('[data-nf-section-check]');
        let activeCount = 0;
        checks.forEach((chk) => {
            if (chk.checked) {
                activeCount += 1;
            }
            const card = chk.closest('[data-nf-section-card]');
            if (card) {
                card.classList.toggle('is-active', chk.checked);
                const pill = card.querySelector('[data-nf-section-pill]');
                if (pill) {
                    pill.textContent = chk.checked ? 'Ativa' : 'Oculta';
                }
            }
        });
        if (counter) {
            counter.textContent = `${activeCount} de ${checks.length} seções ativas`;
        }
    };

    if (pillarsEditor) {
        pillarsEditor.querySelectorAll('input').forEach((inp) => {
            inp.addEventListener('input', () => {
                serializePillars();
                notifyChange();
            });
        });
    }

    sync();
    return () => {
        hydratePillars();
        sync();
    };
}

function initPrecos(form, notifyChange) {
    const stage = document.getElementById('nf-price-preview');
    if (!stage) {
        return () => {};
    }
    let cycle = stage.dataset.cycle || 'mensal';

    const sync = () => {
        const color = getFieldVal(form, 'plans_theme_color', '#1c6b28');
        stage.style.setProperty('--nf-primary', color);
        stage.dataset.cycle = cycle;

        const setText = (sel, val) => {
            const el = stage.querySelector(sel);
            if (el) {
                el.textContent = val;
            }
        };
        setText('[data-pv-price="label"]', getFieldVal(form, 'plans_label', ''));
        setText('[data-pv-price="title"]', getFieldVal(form, 'plans_title', ''));
        setText('[data-pv-price="text"]', getFieldVal(form, 'plans_text', ''));

        form.querySelectorAll('[data-nf-plan-editor]').forEach((editor) => {
            const id = editor.dataset.nfPlanEditor;
            const card = stage.querySelector(`[data-pv-plan-id="${id}"]`);
            if (!card) {
                return;
            }
            const nameVal = editor.querySelector('[data-nf-plan-field="name"]')?.value || '';
            const descVal = editor.querySelector('[data-nf-plan-field="description"]')?.value || '';
            const rawPrice = Number(editor.querySelector('[data-nf-plan-field="price_monthly"]')?.value || 0);
            const active = Boolean(editor.querySelector('[data-nf-plan-field="is_active"]')?.checked);
            const order = Number(editor.querySelector('[data-nf-plan-field="sort_order"]')?.value || 0);

            const nameEl = card.querySelector('[data-pv-plan-name]');
            const descEl = card.querySelector('[data-pv-plan-desc]');
            const priceEl = card.querySelector('[data-pv-plan-price]');
            const periodEl = card.querySelector('[data-pv-plan-period]');
            const statusEl = card.querySelector('[data-pv-plan-status]');

            if (nameEl) {
                nameEl.textContent = nameVal || 'Plano';
            }
            if (descEl) {
                descEl.textContent = descVal || 'Liberação automática após confirmação de pagamento.';
            }
            const effective = cycle === 'anual' ? rawPrice * 0.85 : rawPrice;
            if (priceEl) {
                priceEl.textContent = formatBRL(effective);
            }
            if (periodEl) {
                periodEl.textContent = rawPrice <= 0 ? 'INICIAL' : (cycle === 'anual' ? 'NO ANUAL (-15%)' : 'POR MÊS');
            }
            if (statusEl) {
                statusEl.textContent = active ? 'Ativo' : 'Oculto';
            }
            card.classList.toggle('is-inactive', !active);
            card.style.order = String(order);
        });
    };

    form.querySelectorAll('[data-nf-price-cycle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            cycle = btn.dataset.nfPriceCycle;
            form.querySelectorAll('[data-nf-price-cycle]').forEach((other) => {
                const active = other === btn;
                other.classList.toggle('btn-primary', active);
                other.classList.toggle('btn-outline-secondary', !active);
                other.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            sync();
        });
    });

    form.querySelectorAll('[data-nf-price-tone]').forEach((btn) => {
        btn.addEventListener('click', () => {
            stage.dataset.tone = btn.dataset.nfPriceTone;
            form.querySelectorAll('[data-nf-price-tone]').forEach((other) => {
                const active = other === btn;
                other.classList.toggle('btn-primary', active);
                other.classList.toggle('btn-outline-secondary', !active);
                other.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        });
    });

    form.querySelectorAll('[data-nf-apply-palette]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const hex = btn.dataset.nfApplyPalette;
            const picker = document.getElementById('cms-plans_theme_color');
            const txt = document.getElementById('cms-plans_theme_color_hex');
            if (picker) {
                picker.value = hex;
            }
            if (txt) {
                txt.value = hex;
            }
            notifyChange();
        });
    });

    sync();
    return sync;
}

function initRodape(form, uploads) {
    const titleEl = document.getElementById('nf-pv-og-title');
    const descEl = document.getElementById('nf-pv-og-desc');
    const imgEl = document.getElementById('nf-pv-og-img');
    const fallbackSrc = imgEl ? imgEl.getAttribute('src') : '';

    const sync = () => {
        if (titleEl) {
            titleEl.textContent = getFieldVal(form, 'og_title', '');
        }
        if (descEl) {
            descEl.textContent = getFieldVal(form, 'og_description', '');
        }
        if (imgEl) {
            const url = uploads.getUrl('og_image');
            if (url) {
                imgEl.src = url;
                imgEl.classList.remove('is-fallback');
            } else {
                imgEl.src = fallbackSrc;
                imgEl.classList.add('is-fallback');
            }
        }
    };

    sync();
    return sync;
}

export function init() {
    const root = document.querySelector('[data-nf-cms-root]');
    const form = document.getElementById('nf-cms-form');
    if (!root || !form) {
        return;
    }

    const tab = root.dataset.nfCmsTab || 'acesso';
    const syncBadge = document.getElementById('nf-cms-sync-badge');
    const syncText = document.getElementById('nf-cms-sync-text');
    const dirtyBar = document.getElementById('nf-cms-dirty-bar');
    const discardBtn = document.getElementById('nf-cms-discard-btn');
    const restoreForm = root.querySelector('[data-nf-cms-restore]');

    let snapshot = null;
    let tabSync = () => {};

    const updateDirtyState = () => {
        if (!snapshot) {
            return;
        }
        const dirty = serializeForm(form) !== snapshot.hash;
        if (syncBadge) {
            syncBadge.dataset.state = dirty ? 'dirty' : 'clean';
        }
        if (syncText) {
            syncText.textContent = dirty ? 'Alterações não salvas' : 'Sincronizado com o banco';
        }
        if (dirtyBar) {
            dirtyBar.hidden = !dirty;
        }
    };

    const notifyChange = () => {
        tabSync();
        updateDirtyState();
    };

    initSyncControls(form, notifyChange);
    const uploads = initUploads(form, notifyChange, () => tabSync());

    if (tab === 'acesso') {
        tabSync = initAcesso(form, root, uploads, notifyChange);
    } else if (tab === 'preloader') {
        tabSync = initPreloader(form, notifyChange);
    } else if (tab === 'boas-vindas') {
        tabSync = initBoasVindas(form, notifyChange);
    } else if (tab === 'precos') {
        tabSync = initPrecos(form, notifyChange);
    } else if (tab === 'rodape') {
        tabSync = initRodape(form, uploads);
    }

    snapshot = captureSnapshot(form);
    updateDirtyState();

    form.addEventListener('input', (e) => {
        if (e.target.closest('[data-nf-pillars-editor]')) {
            return;
        }
        notifyChange();
    });
    form.addEventListener('change', notifyChange);

    if (discardBtn) {
        discardBtn.addEventListener('click', () => {
            if (!snapshot) {
                return;
            }
            uploads.resetObjectUrls();
            snapshot.fields.forEach((item) => {
                if (item.type === 'file') {
                    item.el.value = '';
                } else if (item.type === 'checkbox' || item.type === 'radio') {
                    item.el.checked = item.checked;
                } else {
                    item.el.value = item.value;
                }
            });
            snapshot.imgs.forEach((item) => {
                item.img.setAttribute('src', item.src);
                item.img.hidden = item.hidden;
            });
            snapshot.empties.forEach((item) => {
                item.box.hidden = item.hidden;
            });
            snapshot.removeBtns.forEach((item) => {
                item.btn.hidden = item.hidden;
            });
            notifyChange();
            if (window.Nf && window.Nf.toast && typeof window.Nf.toast.info === 'function') {
                window.Nf.toast.info('Alterações pendentes descartadas.');
            }
        });
    }

    if (restoreForm) {
        restoreForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const ok = window.Nf && window.Nf.confirm
                ? await window.Nf.confirm({
                    title: 'Restaurar padrão desta aba?',
                    text: 'Os valores personalizados desta seção serão removidos e substituídos pelos padrões oficiais.',
                    confirmText: 'Restaurar padrão',
                    danger: true,
                })
                : window.confirm('Restaurar o padrão desta aba?');
            if (ok) {
                restoreForm.submit();
            }
        });
    }
}
