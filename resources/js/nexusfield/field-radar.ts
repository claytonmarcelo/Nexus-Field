/*
 * Controlador UI modular do Radar de Atividade em Campo & Validação de Rotas.
 * - No `/dashboard` (`[data-nf-field-radar]`): alterna entre o Radar Tático e o
 *   Mapa Satélite ao vivo (Leaflet + Esri World Imagery / OSM), exibindo trilha
 *   completa (breadcrumbs e desvios), avatar original do rosto, aparelho, telefone,
 *   nível de bateria (%) e modal de evidências fotográficas.
 * - No `/campo` (`[data-nf-field-app]`): instala PWA, lê GPS + bateria + modelo
 *   do aparelho, gerencia buffer offline com sincronização automática, aplica a
 *   trava sequencial de rota via Haversine (`GEOFENCE_RADIUS_METERS = 50` padrão)
 *   e captura as 2 fotos obrigatórias EXCLUSIVAMENTE pela câmera integrada
 *   (`getUserMedia`, sem upload de galeria e sem salvar arquivos no aparelho),
 *   com carimbo automático via satélite (nome, data, horário e coordenadas).
 */
import 'leaflet/dist/leaflet.css';
import L from 'leaflet';

import type { DeliveryEvidence, FieldAgent, FieldRouteAlertPayload, MapActiveOrder, ReceiverRole, RouteStop } from '../types/fieldRadar';
import {
    createFieldRadarService,
    detectDeviceModel,
    readDeviceBattery,
} from '../services/fieldRadarService';
import {
    evaluateRouteSequenceLock,
    GEOFENCE_RADIUS_METERS,
    validateGeofencePresence,
} from '../utils/geofencing';
import {
    playCustomAlert,
    unlockAlertAudio,
    type DeviceAlertMode,
    type SoundProfile,
} from '../utils/alertFeedback';
import { createBrazilMapEngine, type BrazilMapEngine } from '../utils/brazilMapEngine';

const ROUTE_COLORS = ['#16a34a', '#2563eb', '#0891b2', '#9333ea', '#ea580c', '#dc2626'];
const TRACKING_MIN_INTERVAL_MS = 15000;

function esc(value: string | number | null | undefined): string {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return 'NF';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

function batteryBadgeHtml(level: number | null, charging: boolean | null): string {
    if (level === null || level === undefined) {
        return '<span class="nf-fr-battery is-unknown"><i class="fa-solid fa-battery-half" aria-hidden="true"></i> N/D</span>';
    }
    const tone = level <= 20 ? 'is-low' : (level <= 50 ? 'is-mid' : 'is-high');
    const icon = charging
        ? 'fa-bolt'
        : (level >= 80 ? 'fa-battery-full' : (level >= 50 ? 'fa-battery-three-quarters' : (level >= 25 ? 'fa-battery-half' : 'fa-battery-quarter')));
    return `<span class="nf-fr-battery ${tone}"><i class="fa-solid ${icon}" aria-hidden="true"></i> ${level}%${charging ? ' ⚡' : ''}</span>`;
}

function avatarHtml(agent: FieldAgent, sizeClass = ''): string {
    if (agent.avatar) {
        return `<img class="nf-fr-avatar ${sizeClass}" src="${esc(agent.avatar)}" alt="${esc(agent.nome)}">`;
    }
    return `<span class="nf-fr-avatar nf-fr-avatar--fallback ${sizeClass}" aria-hidden="true">${esc(initials(agent.nome))}</span>`;
}

function signalLabel(status: string | undefined): string {
    switch (status) {
        case 'offline_buffered':
            return 'Buffer offline';
        case 'reconnected':
            return 'Reconectado';
        case 'power_off':
            return 'Desligado';
        default:
            return 'Online';
    }
}

function openEvidenceModal(agentName: string, evidences: DeliveryEvidence[]): void {
    const existing = document.getElementById('nf-fr-evidence-modal');
    if (existing) existing.remove();

    const modal = document.createElement('div');
    modal.id = 'nf-fr-evidence-modal';
    modal.className = 'nf-fr-modal-backdrop';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-label', `Evidências de ${agentName}`);

    const cards = evidences.length === 0
        ? '<p class="nf-text-muted-2 mb-0">Nenhuma comprovação fotográfica registrada para este colaborador ainda.</p>'
        : evidences.map((ev) => `
            <article class="nf-fr-ev-card">
                <header class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <strong>${esc(ev.order_number || `Ordem #${ev.service_order_id}`)} — ${esc(ev.order_title || '')}</strong>
                    <span class="nf-status nf-status-done">${esc(ev.receiver_role_label || (ev.receiver_role === 'owner' ? 'Proprietário' : 'Funcionário'))}</span>
                </header>
                <p class="small mb-2">
                    <strong>Recebido por:</strong> ${esc(ev.receiver_name)} ·
                    <span class="nf-mono">${esc(Number(ev.latitude).toFixed(5))}, ${esc(Number(ev.longitude).toFixed(5))}</span>
                    ${ev.distance_meters !== null && ev.distance_meters !== undefined ? ` · ${esc(Number(ev.distance_meters).toFixed(1))} m` : ''}
                    ${ev.battery_level !== null && ev.battery_level !== undefined ? ` · Bateria ${esc(ev.battery_level)}%` : ''}
                </p>
                <div class="nf-fr-ev-photos">
                    <figure class="m-0">
                        <img src="${esc(ev.facade_photo_data)}" alt="Fachada do local">
                        <figcaption>1. Fachada do local</figcaption>
                    </figure>
                    <figure class="m-0">
                        <img src="${esc(ev.product_photo_data)}" alt="Produto entregue">
                        <figcaption>2. Produto entregue</figcaption>
                    </figure>
                </div>
            </article>
        `).join('');

    modal.innerHTML = `
        <div class="nf-fr-modal">
            <div class="nf-fr-modal-head">
                <div>
                    <h4 class="h6 fw-bold mb-0">Comprovações fotográficas — ${esc(agentName)}</h4>
                    <small class="nf-text-muted-2">Armazenadas diretamente no perfil do colaborador (sem galeria local).</small>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-fr-close>Fechar</button>
            </div>
            <div class="nf-fr-modal-body">${cards}</div>
        </div>
    `;

    modal.addEventListener('click', (e) => {
        if (e.target === modal || (e.target as HTMLElement).closest('[data-nf-fr-close]')) {
            modal.remove();
        }
    });
    document.body.appendChild(modal);
}

function initDashboardRadar(root: HTMLElement): void {
    const liveUrl = root.dataset.nfLiveUrl || '/gps/ao-vivo';
    const geoSearchUrl = root.dataset.nfGeoSearchUrl || '/gps/geo/buscar';
    const geoReverseUrl = root.dataset.nfGeoReverseUrl || '/gps/geo/reverso';
    const radius = Number(root.dataset.nfGeofenceRadius || GEOFENCE_RADIUS_METERS);
    const service = createFieldRadarService({ liveUrl, geofenceRadiusMeters: radius });

    const tacticPane = root.querySelector<HTMLElement>('[data-nf-radar-pane="tactic"]');
    const satPane = root.querySelector<HTMLElement>('[data-nf-radar-pane="satellite"]');
    const mapEl = root.querySelector<HTMLElement>('#nf-dash-radar-map');
    const agentsList = root.querySelector<HTMLElement>('[data-nf-radar-agents]');
    const emptyHintEl = root.querySelector<HTMLElement>('[data-nf-fr-empty-hint]');
    const statOnline = root.querySelector<HTMLElement>('[data-nf-fr-stat="online"]');
    const statAlert = root.querySelector<HTMLElement>('[data-nf-fr-stat="alert"]');
    const statOrders = root.querySelector<HTMLElement>('[data-nf-fr-stat="orders"]');
    const statPoints = root.querySelector<HTMLElement>('[data-nf-fr-stat="points"]');

    let engine: BrazilMapEngine | null = null;
    let markerLayer: L.LayerGroup | null = null;
    let lastAgents: FieldAgent[] = [];
    let lastOrders: MapActiveOrder[] = [];
    let hasFittedOnce = false;
    const markerById = new Map<number, { lat: number; lng: number; marker: L.Marker }>();

    const fitAgentsBounds = () => {
        if (!engine) return;
        const bounds: Array<[number, number]> = [];
        lastAgents.forEach((agent) => {
            agent.rota.forEach((pt) => bounds.push([pt.lat, pt.lng]));
            if (agent.posicao) bounds.push([agent.posicao.lat, agent.posicao.lng]);
        });
        lastOrders.forEach((ord) => bounds.push([ord.lat, ord.lng]));
        if (bounds.length > 0) {
            engine.map.fitBounds(L.latLngBounds(bounds).pad(0.22), { maxZoom: 17 });
        }
    };

    const ensureMap = () => {
        if (engine || !mapEl) return;
        engine = createBrazilMapEngine({
            mapElement: mapEl,
            hostElement: satPane,
            searchUrl: geoSearchUrl,
            reverseUrl: geoReverseUrl,
            defaultLayer: 'streets',
            initialCenter: [-22.9068, -43.1729],
            initialZoom: 12,
            onFitTeam: fitAgentsBounds,
        });
        markerLayer = L.layerGroup().addTo(engine.map);
        engine.invalidate();
    };

    const renderAgents = (agents: FieldAgent[], orders: MapActiveOrder[] = lastOrders) => {
        lastAgents = agents;
        lastOrders = orders;

        const onlineCount = agents.filter((a) => {
            const extra = a as FieldAgent & { online_agora?: boolean; celular_desligado?: boolean };
            return typeof extra.online_agora === 'boolean' ? extra.online_agora : !extra.celular_desligado;
        }).length;
        const alertCount = agents.length - onlineCount;
        const pointsCount = agents.reduce((acc, a) => acc + (Array.isArray(a.rota) ? a.rota.length : 0), 0);

        if (statOnline) statOnline.textContent = String(onlineCount);
        if (statAlert) statAlert.textContent = String(alertCount);
        if (statOrders) statOrders.textContent = String(orders.length);
        if (statPoints) statPoints.textContent = String(pointsCount);

        if (agentsList) {
            if (agents.length === 0) {
                agentsList.innerHTML = '<p class="small nf-text-muted-2 mb-0">Nenhum colaborador com sinal GPS registrado ainda.</p>';
            } else {
                agentsList.innerHTML = agents.map((agent) => {
                    const extra = agent as FieldAgent & { celular_desligado?: boolean; alerta_motivo?: string | null; telefone_digitos?: string };
                    return `
                        <div class="nf-fr-agent-row${extra.celular_desligado ? ' border-danger' : ''}" data-nf-fr-agent-id="${agent.id}">
                            <button type="button" class="nf-fr-agent-main" data-nf-fr-focus="${agent.id}">
                                ${avatarHtml(agent)}
                                <div class="nf-fr-agent-info">
                                    <div class="d-flex align-items-center justify-content-between gap-2">
                                        <strong class="text-truncate">${esc(agent.nome)}</strong>
                                        ${batteryBadgeHtml(agent.bateria, agent.carregando)}
                                    </div>
                                    <span class="nf-fr-agent-meta text-truncate">
                                        ${esc(agent.aparelho || 'Aparelho não informado')} · ${esc(agent.telefone || 'Sem telefone')}
                                    </span>
                                    <span class="nf-fr-agent-meta">
                                        <span class="nf-fr-signal is-${extra.celular_desligado ? 'power_off' : esc(agent.sinal || 'online')}">${extra.celular_desligado ? 'Alerta / sem sinal' : esc(signalLabel(agent.sinal))}</span>
                                        · ${agent.rota.length} ${agent.rota.length === 1 ? 'ponto' : 'pontos'}
                                        ${agent.evidencias_hoje > 0 ? ` · ${agent.evidencias_hoje} evid.` : ''}
                                    </span>
                                </div>
                            </button>
                            ${extra.telefone_digitos ? `<a class="btn btn-sm ${extra.celular_desligado ? 'btn-danger' : 'btn-outline-secondary'} nf-fr-ev-btn" href="tel:${esc(extra.telefone_digitos)}" title="Ligar para ${esc(agent.nome)}"><i class="fa-solid fa-phone" aria-hidden="true"></i></a>` : ''}
                            <button type="button" class="btn btn-sm btn-outline-secondary nf-fr-ev-btn" data-nf-fr-evidences="${agent.id}" title="Ver comprovações fotográficas">
                                <i class="fa-solid fa-camera" aria-hidden="true"></i>
                            </button>
                        </div>
                    `;
                }).join('');
            }
        }

        if (!engine || !markerLayer) return;
        markerLayer.clearLayers();
        markerById.clear();

        const bounds: Array<[number, number]> = [];

        // Ordens de serviço ativas com coordenadas reais
        orders.forEach((ord) => {
            bounds.push([ord.lat, ord.lng]);
            const ordIcon = L.divIcon({
                className: 'nf-fr-order-pin',
                html: `<i class="fa-solid fa-wrench" aria-hidden="true"></i>`,
                iconSize: [28, 28],
                iconAnchor: [14, 14],
            });
            L.marker([ord.lat, ord.lng], { icon: ordIcon })
                .bindPopup(
                    `<div class="nf-gps-popup">`
                    + `<strong>${esc(ord.numero)} — ${esc(ord.cliente)}</strong>`
                    + `<div class="small">${esc(ord.titulo)}</div>`
                    + `<div><strong>Status:</strong> ${esc(ord.status_label)}</div>`
                    + `${ord.tecnico_nome ? `<div><strong>Técnico:</strong> ${esc(ord.tecnico_nome)}</div>` : ''}`
                    + `${ord.endereco ? `<div class="small mt-1">${esc(ord.endereco)}</div>` : ''}`
                    + `<div class="mt-2"><a class="btn btn-sm btn-primary rounded-pill py-0 px-2" href="${esc(ord.url)}">Abrir ordem</a></div>`
                    + `</div>`,
                )
                .addTo(markerLayer!);
        });

        agents.forEach((agent, idx) => {
            const color = ROUTE_COLORS[idx % ROUTE_COLORS.length];
            const path = agent.rota.map((pt) => [pt.lat, pt.lng] as [number, number]);
            if (path.length > 1) {
                L.polyline(path, { color, weight: 3.5, opacity: 0.9, dashArray: '6 4' }).addTo(markerLayer!);
            }
            agent.rota.forEach((pt) => {
                bounds.push([pt.lat, pt.lng]);
                L.circleMarker([pt.lat, pt.lng], {
                    radius: pt.offline_sync ? 4.5 : 3,
                    color: pt.offline_sync ? '#f59e0b' : color,
                    weight: 2,
                    fillOpacity: 0.55,
                })
                    .bindPopup(
                        `<div class="nf-gps-popup"><strong>${esc(agent.nome)}</strong>`
                        + `<div><strong>Registro:</strong> ${esc(pt.tipo)} (${esc(pt.ordem)})</div>`
                        + `${pt.bateria !== null && pt.bateria !== undefined ? `<div><strong>Bateria:</strong> ${esc(pt.bateria)}%</div>` : ''}`
                        + `${pt.hora ? `<div><strong>Horário:</strong> ${esc(new Date(pt.hora).toLocaleString('pt-BR'))}</div>` : ''}`
                        + `</div>`,
                    )
                    .addTo(markerLayer!);
            });

            const pos = agent.posicao ?? (path.length > 0 ? { lat: path[path.length - 1][0], lng: path[path.length - 1][1] } : null);
            if (!pos) return;
            bounds.push([pos.lat, pos.lng]);

            const extra = agent as FieldAgent & { celular_desligado?: boolean };
            const pinStateClass = extra.celular_desligado ? 'is-alert' : 'is-live';
            const innerContent = agent.avatar
                ? `<img src="${esc(agent.avatar)}" alt="${esc(agent.nome)}">`
                : `<span>${esc(initials(agent.nome))}</span>`;
            const icon = L.divIcon({
                className: `nf-fr-map-pin ${pinStateClass}`,
                html: `<span class="nf-fr-map-pin-pulse" aria-hidden="true"></span>`
                    + `<span class="nf-fr-map-pin-core">${innerContent}</span>`
                    + `<span class="nf-fr-map-pin-status" aria-hidden="true"></span>`,
                iconSize: [34, 34],
                iconAnchor: [17, 17],
            });

            const marker = L.marker([pos.lat, pos.lng], { icon })
                .bindPopup(
                    `<div class="nf-gps-popup">`
                    + `<div class="d-flex align-items-center gap-2 mb-1">${avatarHtml(agent, 'is-sm')}<strong>${esc(agent.nome)}</strong></div>`
                    + `<div><strong>Aparelho:</strong> ${esc(agent.aparelho || 'Não informado')}</div>`
                    + `<div><strong>Telefone:</strong> ${esc(agent.telefone || 'Não cadastrado')}</div>`
                    + `<div><strong>Bateria:</strong> ${agent.bateria !== null && agent.bateria !== undefined ? `${esc(agent.bateria)}%` : 'N/D'}</div>`
                    + `<div><strong>Sinal:</strong> ${esc(signalLabel(agent.sinal))}</div>`
                    + `<div class="mt-1 small nf-text-muted-2" data-nf-popup-addr>Carregando endereço real…</div>`
                    + `</div>`,
                )
                .on('click', () => {
                    void engine?.resolveAddress(pos.lat, pos.lng).then((addr) => {
                        if (!addr) return;
                        engine?.showHudAddress(addr);
                        const el = marker.getPopup()?.getElement()?.querySelector('[data-nf-popup-addr]');
                        if (el) {
                            el.textContent = addr.endereco_completo;
                        }
                    });
                })
                .addTo(markerLayer!);

            markerById.set(agent.id, { lat: pos.lat, lng: pos.lng, marker });
        });

        if (emptyHintEl) {
            emptyHintEl.hidden = bounds.length > 0;
        }

        if (bounds.length > 0 && !hasFittedOnce) {
            hasFittedOnce = true;
            engine.map.fitBounds(L.latLngBounds(bounds).pad(0.22), { maxZoom: 17 });
        }
    };

    const loadLive = async () => {
        try {
            const snap = await service.fetchSnapshot();
            if (Array.isArray(snap.tecnicos)) {
                renderAgents(snap.tecnicos, Array.isArray(snap.ordens_ativas) ? snap.ordens_ativas : []);
            }
        } catch {
            // Mantém último estado visível sem poluir o console.
        }
    };

    root.querySelectorAll<HTMLButtonElement>('[data-nf-radar-mode]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.dataset.nfRadarMode;
            root.querySelectorAll<HTMLButtonElement>('[data-nf-radar-mode]').forEach((other) => {
                const active = other === btn;
                other.classList.toggle('btn-primary', active);
                other.classList.toggle('btn-outline-secondary', !active);
                other.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            if (tacticPane) tacticPane.hidden = mode !== 'tactic';
            if (satPane) satPane.hidden = mode !== 'satellite';
            if (mode === 'satellite') {
                ensureMap();
                renderAgents(lastAgents, lastOrders);
                engine?.invalidate();
            }
        });
    });

    root.addEventListener('click', async (e) => {
        const focusBtn = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-nf-fr-focus]');
        if (focusBtn) {
            const id = Number(focusBtn.dataset.nfFrFocus);
            const satBtn = root.querySelector<HTMLButtonElement>('[data-nf-radar-mode="satellite"]');
            satBtn?.click();
            const target = markerById.get(id);
            if (target && engine) {
                engine.flyToCoords(target.lat, target.lng, 18);
                target.marker.openPopup();
                const addr = await engine.resolveAddress(target.lat, target.lng);
                if (addr) {
                    engine.showHudAddress(addr);
                    const el = target.marker.getPopup()?.getElement()?.querySelector('[data-nf-popup-addr]');
                    if (el) el.textContent = addr.endereco_completo;
                }
            }
            return;
        }
        const evBtn = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-nf-fr-evidences]');
        if (evBtn) {
            const id = Number(evBtn.dataset.nfFrEvidences);
            const agent = lastAgents.find((a) => a.id === id);
            if (!agent) return;
            try {
                const data = await service.fetchAgentEvidences(agent.evidencias_url);
                openEvidenceModal(agent.nome, data.evidencias || []);
            } catch {
                openEvidenceModal(agent.nome, []);
            }
        }
    });

    // Inicializa o mapa imediatamente somente se a aba Mapa ao Vivo já estiver visível.
    if (satPane && !satPane.hidden) {
        ensureMap();
    }

    void loadLive();
    window.setInterval(() => {
        if (!document.hidden) void loadLive();
    }, 15000);
}

function initFieldApp(root: HTMLElement): void {
    const tracker = document.getElementById('nf-field-tracker');
    const toggleBtn = document.getElementById('nf-field-gps-toggle');
    const stateEl = document.getElementById('nf-field-gps-state');
    const countEl = document.getElementById('nf-field-gps-count');
    const lastEl = document.getElementById('nf-field-gps-last');
    const batteryEl = document.getElementById('nf-field-battery');
    const queueEl = document.getElementById('nf-field-offline-queue');
    const ordemEl = document.getElementById('nf-field-ordem') as HTMLSelectElement | null;
    const stopsList = document.getElementById('nf-field-stops-list');

    const radius = Number(root.dataset.nfGeofenceRadius || GEOFENCE_RADIUS_METERS);
    const techName = root.dataset.nfTechName || 'Colaborador';
    const deviceModel = detectDeviceModel();

    const service = createFieldRadarService({
        companyId: root.dataset.nfCompanyId ? Number(root.dataset.nfCompanyId) : null,
        csrfToken: root.dataset.nfToken || '',
        locationUrl: root.dataset.nfLocationUrl || '/gps/localizacao',
        syncUrl: root.dataset.nfSyncUrl || '/gps/sincronizar',
        evidenceBaseUrl: root.dataset.nfEvidenceBase || '/campo/ordens',
        liveUrl: root.dataset.nfLiveUrl || '/gps/ao-vivo',
        geofenceRadiusMeters: radius,
    });

    let stops: RouteStop[] = [];
    try {
        stops = JSON.parse(root.dataset.nfStops || '[]') as RouteStop[];
    } catch {
        stops = [];
    }

    let currentCoords: GeolocationCoordinates | null = null;
    let watchId: number | null = null;
    let lastSentAt = 0;

    // PWA Install prompt
    let deferredPrompt: { prompt: () => Promise<void>; userChoice: Promise<unknown> } | null = null;
    const installBtn = document.getElementById('nf-pwa-install-btn');
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event as unknown as { prompt: () => Promise<void>; userChoice: Promise<unknown> };
        if (installBtn) installBtn.hidden = false;
    });
    installBtn?.addEventListener('click', async () => {
        if (!deferredPrompt) return;
        await deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        installBtn.hidden = true;
    });

    const updateQueueBadge = () => {
        if (!queueEl) return;
        const size = service.getOfflineQueueSize();
        queueEl.textContent = size === 0 ? 'Sincronizado' : `${size} pendente(s)`;
    };

    const refreshBattery = async () => {
        const bat = await readDeviceBattery();
        if (batteryEl) {
            batteryEl.textContent = bat.level !== null ? `${bat.level}%${bat.charging ? ' (carregando)' : ''}` : 'Não informado';
        }
        return bat;
    };

    const renderStops = () => {
        if (!stopsList) return;
        if (stops.length === 0) {
            stopsList.innerHTML = '<p class="small nf-text-muted-2 mb-0">Nenhuma parada sequencial atribuída agora.</p>';
            return;
        }
        stopsList.innerHTML = stops.map((stop) => {
            const lock = evaluateRouteSequenceLock(stops, stop.ordem_id);
            const geo = currentCoords
                ? validateGeofencePresence(currentCoords.latitude, currentCoords.longitude, stop.latitude, stop.longitude, radius)
                : null;
            const canOpen = lock.unlocked && (geo ? geo.inside : true);
            const badgeText = stop.evidencia_id
                ? 'Comprovada'
                : (stop.bloqueada ? 'Bloqueada (ordem)' : (geo ? (geo.inside ? 'No raio' : `${geo.distanceMeters.toFixed(0)} m`) : 'Aguardando GPS'));
            const badgeCls = stop.evidencia_id
                ? 'nf-status-done'
                : (stop.bloqueada || (geo && !geo.inside) ? 'nf-status-canceled' : 'nf-status-progress');

            return `
                <article class="nf-fr-stop${stop.bloqueada ? ' is-locked' : ''}">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <span class="nf-mono small fw-bold">#${stop.sequencia} · ${esc(stop.numero)}</span>
                            <div class="fw-semibold">${esc(stop.cliente)}</div>
                            <div class="small nf-text-muted-2">${esc(stop.titulo)}</div>
                            ${stop.motivo_bloqueio ? `<div class="small text-danger mt-1"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>${esc(stop.motivo_bloqueio)}</div>` : ''}
                            ${geo && !stop.bloqueada && !stop.evidencia_id ? `<div class="small mt-1 ${geo.inside ? 'text-success' : 'text-warning'}">${esc(geo.message)}</div>` : ''}
                        </div>
                        <span class="nf-status ${badgeCls}">${esc(badgeText)}</span>
                    </div>
                    ${stop.evidencia_id ? '' : `
                        <div class="mt-2 d-flex justify-content-end">
                            <button type="button" class="btn btn-sm ${canOpen ? 'btn-primary' : 'btn-outline-secondary'} rounded-pill"
                                data-nf-open-evidence="${stop.ordem_id}"
                                ${lock.unlocked ? '' : 'disabled'}>
                                <i class="fa-solid fa-camera me-1" aria-hidden="true"></i>
                                Registrar Entrega (2 fotos)
                            </button>
                        </div>
                    `}
                </article>
            `;
        }).join('');
    };

    const pushTelemetry = async (coords: GeolocationCoordinates, force = false) => {
        currentCoords = coords;
        renderStops();
        const now = Date.now();
        if (!force && now - lastSentAt < TRACKING_MIN_INTERVAL_MS) return;
        lastSentAt = now;

        const bat = await refreshBattery();
        const result = await service.sendTelemetry({
            latitude: Number(coords.latitude.toFixed(7)),
            longitude: Number(coords.longitude.toFixed(7)),
            accuracy: coords.accuracy ? Math.round(coords.accuracy) : null,
            speed: coords.speed && coords.speed >= 0 ? Number(coords.speed.toFixed(2)) : null,
            battery_level: bat.level,
            battery_charging: bat.charging,
            event_status: navigator.onLine ? 'online' : 'offline_buffered',
            device_model: deviceModel,
            service_order_id: ordemEl && ordemEl.value ? Number(ordemEl.value) : null,
            recorded_at: new Date().toISOString(),
        });

        updateQueueBadge();
        if (stateEl) {
            stateEl.textContent = result.buffered
                ? `Buffer offline · ${result.queueSize} pendente(s)`
                : `Ativo · ±${coords.accuracy ? Math.round(coords.accuracy) : 0}m`;
        }
        if (lastEl) lastEl.textContent = new Date().toLocaleTimeString('pt-BR');
        if (!result.buffered && countEl) {
            countEl.textContent = String((parseInt(countEl.textContent || '0', 10) || 0) + 1);
        }
        if (result.alertaAtivo) {
            void openRouteBatteryAlertModal(result.alertaAtivo);
        }
    };

    // Reconexão automática do buffer offline.
    window.addEventListener('online', async () => {
        const syncRes = await service.flushOfflineQueueWithAlert();
        updateQueueBadge();
        if (syncRes.sincronizados > 0 && stateEl) {
            stateEl.textContent = `Reconectado · ${syncRes.sincronizados} ponto(s) sincronizado(s)`;
        }
        if (syncRes.alertaAtivo) {
            void openRouteBatteryAlertModal(syncRes.alertaAtivo);
        }
    });

    // Evento de desligamento/fechamento: guarda último ponto no buffer local.
    window.addEventListener('pagehide', () => {
        if (!currentCoords) return;
        void service.sendTelemetry({
            latitude: Number(currentCoords.latitude.toFixed(7)),
            longitude: Number(currentCoords.longitude.toFixed(7)),
            accuracy: currentCoords.accuracy ? Math.round(currentCoords.accuracy) : null,
            event_status: 'power_off',
            device_model: deviceModel,
            recorded_at: new Date().toISOString(),
        });
    });

    // Modal de Câmera Exclusiva (BLOQUEIA galeria: zero <input type="file">).
    const openCameraEvidenceModal = async (stop: RouteStop) => {
        const lock = evaluateRouteSequenceLock(stops, stop.ordem_id);
        if (!lock.unlocked) {
            window.alert(lock.reason || 'Finalize a parada anterior primeiro.');
            return;
        }

        if (!currentCoords && navigator.geolocation) {
            currentCoords = await new Promise<GeolocationCoordinates | null>((resolve) => {
                navigator.geolocation.getCurrentPosition(
                    (pos) => resolve(pos.coords),
                    () => resolve(null),
                    { enableHighAccuracy: true, timeout: 12000 },
                );
            });
        }

        if (!currentCoords) {
            window.alert('Não foi possível obter sua localização GPS via satélite. Ative o GPS e tente novamente.');
            return;
        }

        const geo = validateGeofencePresence(
            currentCoords.latitude,
            currentCoords.longitude,
            stop.latitude,
            stop.longitude,
            radius,
        );
        if (!geo.inside) {
            window.alert(geo.message);
            return;
        }

        const bat = await refreshBattery();
        let facadeData = '';
        let productData = '';
        let stream: MediaStream | null = null;

        const modal = document.createElement('div');
        modal.className = 'nf-fr-modal-backdrop';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.innerHTML = `
            <div class="nf-fr-modal nf-fr-camera-modal">
                <div class="nf-fr-modal-head">
                    <div>
                        <h4 class="h6 fw-bold mb-0">Comprovação Obrigatória — ${esc(stop.numero)}</h4>
                        <small class="nf-text-muted-2">Câmera integrada exclusiva (galeria bloqueada). Fotos carimbadas via satélite e enviadas direto ao perfil.</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-cam-close>Fechar</button>
                </div>
                <div class="nf-fr-modal-body">
                    <div class="nf-fr-geo-banner mb-3">${esc(geo.message)}</div>
                    <div class="nf-fr-video-wrap mb-3">
                        <video autoplay playsinline muted data-cam-video></video>
                        <canvas hidden data-cam-canvas></canvas>
                        <p class="small text-warning mb-0 mt-1" data-cam-error hidden></p>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill flex-fill" data-cam-snap="facade">
                            <i class="fa-solid fa-building me-1" aria-hidden="true"></i>Capturar 1. Fachada
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill flex-fill" data-cam-snap="product">
                            <i class="fa-solid fa-box-open me-1" aria-hidden="true"></i>Capturar 2. Produto
                        </button>
                    </div>
                    <div class="nf-fr-ev-photos mb-3">
                        <figure class="m-0"><img data-cam-prev="facade" alt="Fachada" hidden><figcaption>1. Fachada do local <span data-cam-ok="facade" hidden>✓</span></figcaption></figure>
                        <figure class="m-0"><img data-cam-prev="product" alt="Produto" hidden><figcaption>2. Produto entregue <span data-cam-ok="product" hidden>✓</span></figcaption></figure>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-12 col-sm-7">
                            <label class="form-label small fw-semibold">Nome de quem recebeu *</label>
                            <input type="text" class="form-control" data-cam-receiver placeholder="Nome completo do recebedor" required>
                        </div>
                        <div class="col-12 col-sm-5">
                            <label class="form-label small fw-semibold">Vínculo obrigatório *</label>
                            <select class="form-select" data-cam-role required>
                                <option value="">Selecione…</option>
                                <option value="employee">Funcionário da empresa recebedora</option>
                                <option value="owner">Proprietário</option>
                            </select>
                        </div>
                    </div>
                    <p class="small text-danger mb-2" data-cam-submit-err hidden></p>
                    <button type="button" class="btn btn-primary w-100 rounded-pill" data-cam-submit disabled>
                        <i class="fa-solid fa-cloud-arrow-up me-1" aria-hidden="true"></i>Enviar Comprovação e Liberar Próxima Rota
                    </button>
                </div>
            </div>
        `;

        const stopStream = () => {
            if (stream) {
                stream.getTracks().forEach((t) => t.stop());
                stream = null;
            }
        };

        const closeModal = () => {
            stopStream();
            modal.remove();
        };

        const video = modal.querySelector<HTMLVideoElement>('[data-cam-video]')!;
        const canvas = modal.querySelector<HTMLCanvasElement>('[data-cam-canvas]')!;
        const camErr = modal.querySelector<HTMLElement>('[data-cam-error]')!;
        const receiverInput = modal.querySelector<HTMLInputElement>('[data-cam-receiver]')!;
        const roleSelect = modal.querySelector<HTMLSelectElement>('[data-cam-role]')!;
        const submitBtn = modal.querySelector<HTMLButtonElement>('[data-cam-submit]')!;
        const submitErr = modal.querySelector<HTMLElement>('[data-cam-submit-err]')!;

        const updateSubmitState = () => {
            submitBtn.disabled = !(
                facadeData &&
                productData &&
                receiverInput.value.trim().length >= 3 &&
                (roleSelect.value === 'employee' || roleSelect.value === 'owner')
            );
        };

        receiverInput.addEventListener('input', updateSubmitState);
        roleSelect.addEventListener('change', updateSubmitState);

        modal.querySelectorAll<HTMLButtonElement>('[data-cam-snap]').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (!video.videoWidth || !currentCoords) {
                    camErr.textContent = 'Câmera ainda não está pronta. Aguarde a imagem ao vivo.';
                    camErr.hidden = false;
                    return;
                }
                const kind = btn.dataset.camSnap as 'facade' | 'product';
                const targetW = Math.min(960, video.videoWidth);
                const targetH = Math.round((video.videoHeight / video.videoWidth) * targetW);
                canvas.width = targetW;
                canvas.height = targetH;
                const ctx = canvas.getContext('2d');
                if (!ctx) return;
                ctx.drawImage(video, 0, 0, targetW, targetH);

                // Carimbo automático via satélite/GPS gravado na imagem.
                const now = new Date();
                const stampLines = [
                    `NEXUS-FIELD · ${kind === 'facade' ? 'FACHADA' : 'PRODUTO ENTREGUE'}`,
                    `${techName} · ${now.toLocaleDateString('pt-BR')} ${now.toLocaleTimeString('pt-BR')}`,
                    `GPS: ${currentCoords.latitude.toFixed(6)}, ${currentCoords.longitude.toFixed(6)} (±${Math.round(currentCoords.accuracy || 0)}m)`,
                    stop.endereco ? stop.endereco : `${stop.cliente} · ${stop.numero}`,
                ];
                const barH = Math.max(76, stampLines.length * 19 + 14);
                ctx.fillStyle = 'rgba(4, 20, 10, 0.78)';
                ctx.fillRect(0, targetH - barH, targetW, barH);
                ctx.fillStyle = '#e7f8eb';
                ctx.font = 'bold 14px Inter, sans-serif';
                stampLines.forEach((line, i) => {
                    ctx.fillText(line, 12, targetH - barH + 22 + i * 18, targetW - 24);
                });

                const dataUrl = canvas.toDataURL('image/jpeg', 0.78);
                if (kind === 'facade') facadeData = dataUrl;
                else productData = dataUrl;

                const prev = modal.querySelector<HTMLImageElement>(`[data-cam-prev="${kind}"]`)!;
                const ok = modal.querySelector<HTMLElement>(`[data-cam-ok="${kind}"]`)!;
                prev.src = dataUrl;
                prev.hidden = false;
                ok.hidden = false;
                updateSubmitState();
            });
        });

        submitBtn.addEventListener('click', async () => {
            if (!currentCoords) return;
            submitBtn.disabled = true;
            submitErr.hidden = true;
            try {
                const response = await service.submitDeliveryEvidence({
                    service_order_id: stop.ordem_id,
                    receiver_name: receiverInput.value.trim(),
                    receiver_role: roleSelect.value as ReceiverRole,
                    facade_photo_data: facadeData,
                    product_photo_data: productData,
                    latitude: Number(currentCoords.latitude.toFixed(7)),
                    longitude: Number(currentCoords.longitude.toFixed(7)),
                    address_snapshot: stop.endereco || `${stop.cliente} — ${stop.numero}`,
                    battery_level: bat.level,
                    device_model: deviceModel,
                    captured_at: new Date().toISOString(),
                });
                stops = response.paradas || stops;
                renderStops();
                closeModal();
            } catch (err) {
                submitErr.textContent = err instanceof Error ? err.message : 'Erro ao enviar comprovação.';
                submitErr.hidden = false;
                updateSubmitState();
            }
        });

        modal.addEventListener('click', (e) => {
            if (e.target === modal || (e.target as HTMLElement).closest('[data-cam-close]')) {
                closeModal();
            }
        });

        document.body.appendChild(modal);

        try {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                throw new Error('Câmera integrada indisponível neste navegador.');
            }
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false,
            });
            video.srcObject = stream;
        } catch (err) {
            camErr.textContent = err instanceof Error
                ? `${err.message} Permita o acesso à câmera para concluir a entrega (upload da galeria bloqueado).`
                : 'Permita o acesso à câmera integrada.';
            camErr.hidden = false;
        }
    };

    stopsList?.addEventListener('click', (e) => {
        const btn = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-nf-open-evidence]');
        if (!btn) return;
        const orderId = Number(btn.dataset.nfOpenEvidence);
        const stop = stops.find((s) => s.ordem_id === orderId);
        if (stop) void openCameraEvidenceModal(stop);
    });

    if (tracker && toggleBtn && navigator.geolocation) {
        toggleBtn.addEventListener('click', () => {
            if (watchId !== null) {
                navigator.geolocation.clearWatch(watchId);
                watchId = null;
                toggleBtn.setAttribute('aria-pressed', 'false');
                toggleBtn.textContent = 'Ativar rastreamento GPS ao vivo';
                if (stateEl) stateEl.textContent = 'Pausado';
                return;
            }
            if (stateEl) stateEl.textContent = 'Obtendo localização...';
            toggleBtn.setAttribute('aria-pressed', 'true');
            toggleBtn.textContent = 'Pausar rastreamento GPS';
            watchId = navigator.geolocation.watchPosition(
                (pos) => void pushTelemetry(pos.coords),
                () => {
                    if (stateEl) stateEl.textContent = 'Permissão de GPS negada';
                },
                { enableHighAccuracy: true, maximumAge: 10000, timeout: 15000 },
            );
        });
    }

    renderStops();
    updateQueueBadge();
    void refreshBattery();
    void service.flushOfflineQueue().then(updateQueueBadge);

    // ------------------------------------------------------------------ *
    // Monitoramento Rigoroso: Modal de Saída de Rota + Bateria ≤ 30%
    // com som, vibração ou toque personalizado e justificativa auditável
    // ------------------------------------------------------------------ *
    const ALERT_MODE_KEY = 'nf_field_alert_mode_v1';
    const JUST_QUEUE_KEY = 'nf_field_alert_justifications_offline_v1';
    const alertsBase = (root.dataset.nfAlertsBase || '/campo/alertas').replace(/\/$/, '');
    const alertModeSelect = document.getElementById('nf-field-alert-mode') as HTMLSelectElement | null;
    const alertTestBtn = document.getElementById('nf-field-alert-test');
    const alertTestStatus = document.getElementById('nf-field-alert-test-status');
    const monthlyAlertsList = document.getElementById('nf-field-monthly-alerts');
    const monthlyAlertTotal = document.getElementById('nf-field-alert-total');

    let alertConfig: { limite_bateria: number; tolerancia_metros: number; toque: SoundProfile } = {
        limite_bateria: 30,
        tolerancia_metros: 250,
        toque: 'sirene',
    };
    try {
        alertConfig = { ...alertConfig, ...JSON.parse(root.dataset.nfAlertConfig || '{}') };
    } catch {
        // Mantém configuração padrão.
    }

    const readAlertMode = (): DeviceAlertMode => {
        try {
            const saved = window.localStorage.getItem(ALERT_MODE_KEY);
            if (saved === 'sound_vibrate' || saved === 'custom_vibrate' || saved === 'vibrate_only' || saved === 'visual_only') {
                return saved;
            }
        } catch {
            // Ignora indisponibilidade de storage.
        }
        return 'sound_vibrate';
    };

    if (alertModeSelect) {
        alertModeSelect.value = readAlertMode();
        alertModeSelect.addEventListener('change', () => {
            unlockAlertAudio();
            try {
                window.localStorage.setItem(ALERT_MODE_KEY, alertModeSelect.value);
            } catch {
                // Ignora indisponibilidade de storage.
            }
        });
    }

    alertTestBtn?.addEventListener('click', async () => {
        unlockAlertAudio();
        const mode = readAlertMode();
        const channels = await playCustomAlert(alertConfig.toque, mode, 'Teste de aviso de rota e bateria crítica.');
        if (alertTestStatus) {
            const nomes = channels.map((c) => (c === 'sound' ? 'Som' : c === 'vibration' ? 'Vibração' : c === 'custom_tone' ? 'Toque personalizado' : 'Modal'));
            alertTestStatus.className = 'small text-success mb-3';
            alertTestStatus.textContent = `Alerta testado com sucesso (${nomes.join(' + ')}). Áudio autorizado para este turno.`;
        }
    });

    const postAlertJson = async (url: string, payload: Record<string, unknown>): Promise<{ ok: boolean; json: Record<string, unknown> }> => {
        try {
            const resp = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': root.dataset.nfToken || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });
            const json = (await resp.json().catch(() => ({}))) as Record<string, unknown>;
            return { ok: resp.ok, json };
        } catch {
            return { ok: false, json: {} };
        }
    };

    const readJustQueue = (): Array<{ alertId: number; payload: Record<string, unknown> }> => {
        try {
            const raw = window.localStorage.getItem(JUST_QUEUE_KEY);
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    };

    const writeJustQueue = (items: Array<{ alertId: number; payload: Record<string, unknown> }>) => {
        try {
            window.localStorage.setItem(JUST_QUEUE_KEY, JSON.stringify(items.slice(-30)));
        } catch {
            // Sem bloqueio caso storage falhe.
        }
    };

    const upsertAlertCard = (alerta: FieldRouteAlertPayload) => {
        if (!monthlyAlertsList) return;
        const emptyHint = monthlyAlertsList.querySelector('p');
        if (emptyHint && !monthlyAlertsList.querySelector('[data-nf-alert-id]')) {
            emptyHint.remove();
        }
        const existing = monthlyAlertsList.querySelector<HTMLElement>(`[data-nf-alert-id="${alerta.id}"]`);
        const isJustified = alerta.status === 'justified';
        const dataJson = esc(JSON.stringify(alerta));
        const html = `
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-1">
                <div>
                    <span class="nf-mono small fw-bold">${esc(alerta.protocol)}</span>
                    <span class="small nf-text-muted-2 ms-1">${alerta.triggered_at ? esc(new Date(alerta.triggered_at).toLocaleString('pt-BR')) : ''}</span>
                </div>
                <span class="nf-status ${isJustified ? 'nf-status-done' : 'nf-status-canceled'}">${esc(alerta.status_label)}</span>
            </div>
            <p class="small mb-1">${esc(alerta.custom_message)}</p>
            <div class="small nf-text-muted-2 d-flex flex-wrap gap-2 mb-1">
                <span><i class="fa-solid fa-battery-quarter me-1" aria-hidden="true"></i>Bateria: <strong>${esc(alerta.battery_level)}%</strong></span>
                <span><i class="fa-solid fa-route me-1" aria-hidden="true"></i>Desvio: <strong>${esc(Math.round(alerta.distance_meters).toLocaleString('pt-BR'))} m</strong></span>
                ${alerta.alert_channel_labels && alerta.alert_channel_labels.length > 0 ? `<span>Canais: ${esc(alerta.alert_channel_labels.join(', '))}</span>` : ''}
            </div>
            ${isJustified && alerta.justification
                ? `<div class="nf-fr-justification-box small"><strong>Motivo informado:</strong> ${esc(alerta.justification)}${alerta.charger_confirmed ? '<span class="d-block text-success mt-1"><i class="fa-solid fa-bolt me-1" aria-hidden="true"></i>Carregador confirmado</span>' : ''}</div>`
                : `<div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-sm btn-danger rounded-pill" data-nf-open-route-alert="${alerta.id}" data-nf-route-alert-json="${dataJson}"><i class="fa-solid fa-comment-dots me-1" aria-hidden="true"></i>Responder justificativa</button></div>`}
        `;

        if (existing) {
            existing.className = `nf-fr-alert-item${isJustified ? '' : ' is-pending'}`;
            existing.innerHTML = html;
        } else {
            const card = document.createElement('article');
            card.className = `nf-fr-alert-item${isJustified ? '' : ' is-pending'}`;
            card.dataset.nfAlertId = String(alerta.id);
            card.innerHTML = html;
            monthlyAlertsList.prepend(card);
            if (monthlyAlertTotal) {
                monthlyAlertTotal.textContent = String((parseInt(monthlyAlertTotal.textContent || '0', 10) || 0) + 1);
            }
        }
    };

    const flushJustQueue = async () => {
        if (!navigator.onLine) return;
        const queue = readJustQueue();
        if (queue.length === 0) return;
        const remaining: Array<{ alertId: number; payload: Record<string, unknown> }> = [];
        for (const item of queue) {
            const res = await postAlertJson(`${alertsBase}/${item.alertId}/justificar`, item.payload);
            if (res.ok && res.json.alerta) {
                upsertAlertCard(res.json.alerta as FieldRouteAlertPayload);
            } else {
                remaining.push(item);
            }
        }
        writeJustQueue(remaining);
    };

    let activeAlertModalId: number | null = null;
    async function openRouteBatteryAlertModal(alerta: FieldRouteAlertPayload): Promise<void> {
        if (activeAlertModalId === alerta.id) return;
        const old = document.getElementById('nf-fr-route-battery-modal');
        if (old) old.remove();
        activeAlertModalId = alerta.id;

        upsertAlertCard(alerta);

        const mode = readAlertMode();
        const channels = await playCustomAlert(alerta.sound_profile || alertConfig.toque, mode, alerta.custom_message);

        // Registra no servidor a prova de exibição do modal e dos canais acionados.
        if (navigator.onLine) {
            void postAlertJson(`${alertsBase}/${alerta.id}/exibido`, { channels }).then((res) => {
                if (res.ok && res.json.alerta) {
                    upsertAlertCard(res.json.alerta as FieldRouteAlertPayload);
                }
            });
        }

        const modal = document.createElement('div');
        modal.id = 'nf-fr-route-battery-modal';
        modal.className = 'nf-fr-modal-backdrop';
        modal.setAttribute('role', 'alertdialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'nf-fr-alert-modal-title');
        modal.innerHTML = `
            <div class="nf-fr-modal nf-fr-alert-modal">
                <div class="nf-fr-modal-head nf-fr-alert-modal-head">
                    <div>
                        <span class="nf-gps-state-pill is-offline mb-1">PROTOCOLO ${esc(alerta.protocol)}</span>
                        <h4 class="h6 fw-bold mb-0" id="nf-fr-alert-modal-title">Fora de rota + Bateria em ${esc(alerta.battery_level)}%</h4>
                        <small class="nf-text-muted-2">Aviso registrado na garantia mensal de monitoramento da empresa.</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" data-alert-replay title="Repetir som e vibração">
                        <i class="fa-solid fa-volume-high me-1" aria-hidden="true"></i>Repetir
                    </button>
                </div>
                <form class="nf-fr-modal-body" id="nf-fr-alert-justify-form">
                    <div class="nf-fr-alert-rules">
                        <span class="nf-fr-battery is-low"><i class="fa-solid fa-battery-quarter" aria-hidden="true"></i> ${esc(alerta.battery_level)}% (limite ${esc(alerta.battery_threshold)}%)</span>
                        <span class="nf-fr-rule-pill"><i class="fa-solid fa-route" aria-hidden="true"></i> Desvio: ${esc(Math.round(alerta.distance_meters).toLocaleString('pt-BR'))} m</span>
                        ${alerta.order_number ? `<span class="nf-fr-rule-pill">Ordem ${esc(alerta.order_number)}</span>` : ''}
                    </div>
                    <div class="nf-fr-justification-box">
                        <p class="mb-0 fw-semibold">${esc(alerta.custom_message)}</p>
                    </div>
                    <div>
                        <span class="small fw-semibold d-block mb-1">Atalhos rápidos de motivo:</span>
                        <div class="nf-fr-alert-chips">
                            <button type="button" class="nf-fr-alert-chip" data-alert-chip="Desvio de trânsito / obra na via">Desvio de trânsito</button>
                            <button type="button" class="nf-fr-alert-chip" data-alert-chip="Parada para recarregar o celular">Parada para recarga</button>
                            <button type="button" class="nf-fr-alert-chip" data-alert-chip="Atendimento emergencial solicitado pelo cliente">Emergência de cliente</button>
                            <button type="button" class="nf-fr-alert-chip" data-alert-chip="Abastecimento ou problema no veículo">Abastecimento / veículo</button>
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold" for="nf-fr-alert-reason">Informe o motivo da saída de rota *</label>
                        <textarea class="form-control" id="nf-fr-alert-reason" rows="3" minlength="5" maxlength="1000" required
                            placeholder="Descreva claramente por que você está fora da rota e onde vai recarregar o aparelho..."></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="nf-fr-alert-charger">
                        <label class="form-check-label small fw-semibold" for="nf-fr-alert-charger">
                            Confirmo que vou conectar o carregador / bateria portátil agora.
                        </label>
                    </div>
                    <p class="small text-danger mb-0" data-alert-err hidden></p>
                    <button type="submit" class="btn btn-danger w-100 rounded-pill fw-bold" data-alert-submit>
                        <i class="fa-solid fa-shield-halved me-1" aria-hidden="true"></i>Enviar Justificativa e Confirmar Ciência
                    </button>
                </form>
            </div>
        `;

        modal.querySelector('[data-alert-replay]')?.addEventListener('click', () => {
            unlockAlertAudio();
            void playCustomAlert(alerta.sound_profile || alertConfig.toque, readAlertMode(), alerta.custom_message);
        });

        const reasonInput = modal.querySelector<HTMLTextAreaElement>('#nf-fr-alert-reason')!;
        const chargerInput = modal.querySelector<HTMLInputElement>('#nf-fr-alert-charger')!;
        const errEl = modal.querySelector<HTMLElement>('[data-alert-err]')!;
        const submitBtn = modal.querySelector<HTMLButtonElement>('[data-alert-submit]')!;

        modal.querySelectorAll<HTMLButtonElement>('[data-alert-chip]').forEach((chip) => {
            chip.addEventListener('click', () => {
                reasonInput.value = chip.dataset.alertChip || '';
                reasonInput.focus();
            });
        });

        modal.querySelector('#nf-fr-alert-justify-form')?.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const justification = reasonInput.value.trim();
            if (justification.length < 5) {
                errEl.textContent = 'Descreva o motivo com pelo menos 5 caracteres.';
                errEl.hidden = false;
                return;
            }
            submitBtn.disabled = true;
            errEl.hidden = true;
            const bat = await refreshBattery();
            const payload: Record<string, unknown> = {
                justification,
                charger_confirmed: chargerInput.checked,
                latitude: currentCoords ? Number(currentCoords.latitude.toFixed(7)) : null,
                longitude: currentCoords ? Number(currentCoords.longitude.toFixed(7)) : null,
                battery_level: bat.level,
            };

            if (!navigator.onLine) {
                const q = readJustQueue();
                q.push({ alertId: alerta.id, payload });
                writeJustQueue(q);
                upsertAlertCard({
                    ...alerta,
                    status: 'justified',
                    status_label: 'Justificado (fila offline)',
                    justification,
                    charger_confirmed: chargerInput.checked,
                });
                activeAlertModalId = null;
                modal.remove();
                return;
            }

            const res = await postAlertJson(`${alertsBase}/${alerta.id}/justificar`, payload);
            if (res.ok && res.json.alerta) {
                upsertAlertCard(res.json.alerta as FieldRouteAlertPayload);
                activeAlertModalId = null;
                modal.remove();
            } else {
                const msg = typeof res.json.message === 'string' ? res.json.message : 'Não foi possível enviar agora. Verifique o texto e tente novamente.';
                errEl.textContent = msg;
                errEl.hidden = false;
                submitBtn.disabled = false;
            }
        });

        document.body.appendChild(modal);
    }

    monthlyAlertsList?.addEventListener('click', (e) => {
        const btn = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-nf-open-route-alert]');
        if (!btn) return;
        try {
            const payload = JSON.parse(btn.dataset.nfRouteAlertJson || '{}') as FieldRouteAlertPayload;
            if (payload && payload.id) {
                unlockAlertAudio();
                void openRouteBatteryAlertModal(payload);
            }
        } catch {
            // Ignora JSON inválido.
        }
    });

    try {
        const initialPending = JSON.parse(root.dataset.nfPendingAlerts || '[]') as FieldRouteAlertPayload[];
        if (Array.isArray(initialPending) && initialPending.length > 0) {
            void openRouteBatteryAlertModal(initialPending[0]);
        }
    } catch {
        // Ignora parse inicial.
    }

    window.addEventListener('online', () => {
        void flushJustQueue();
    });
    void flushJustQueue();

    // Mensagens bidirecionais com fila offline automática (zero perda de informação).
    const MSG_QUEUE_KEY = 'nf_field_messages_offline_v1';
    const msgUrl = root.dataset.nfMessageUrl || '/campo/mensagens';
    const msgForm = document.getElementById('nf-field-msg-form') as HTMLFormElement | null;
    const msgText = document.getElementById('nf-field-msg-text') as HTMLInputElement | null;
    const msgOrder = document.getElementById('nf-field-msg-order') as HTMLSelectElement | null;
    const msgFeedback = document.getElementById('nf-field-msg-feedback');
    const msgList = document.getElementById('nf-field-msg-list');

    const readMsgQueue = (): Array<Record<string, unknown>> => {
        try {
            const raw = window.localStorage.getItem(MSG_QUEUE_KEY);
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    };

    const writeMsgQueue = (items: Array<Record<string, unknown>>) => {
        try {
            window.localStorage.setItem(MSG_QUEUE_KEY, JSON.stringify(items.slice(-50)));
        } catch {
            // Sem bloqueio caso storage falhe.
        }
    };

    const sendMsgPayload = async (payload: Record<string, unknown>): Promise<boolean> => {
        try {
            const resp = await fetch(msgUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': root.dataset.nfToken || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });
            return resp.ok;
        } catch {
            return false;
        }
    };

    const flushMsgQueue = async () => {
        if (!navigator.onLine) return;
        const queue = readMsgQueue();
        if (queue.length === 0) return;
        const remaining: Array<Record<string, unknown>> = [];
        for (const item of queue) {
            const ok = await sendMsgPayload(item);
            if (!ok) remaining.push(item);
        }
        writeMsgQueue(remaining);
        if (remaining.length < queue.length && msgFeedback) {
            msgFeedback.textContent = 'Mensagens pendentes sincronizadas com a Central!';
        }
    };

    msgForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const message = (msgText?.value || '').trim();
        if (message.length < 3) return;
        const bat = await refreshBattery();
        const payload: Record<string, unknown> = {
            message,
            service_order_id: msgOrder && msgOrder.value ? Number(msgOrder.value) : null,
            latitude: currentCoords ? Number(currentCoords.latitude.toFixed(6)) : null,
            longitude: currentCoords ? Number(currentCoords.longitude.toFixed(6)) : null,
            battery_level: bat.level,
            recorded_at: new Date().toISOString(),
        };

        const sent = navigator.onLine ? await sendMsgPayload(payload) : false;
        if (msgText) msgText.value = '';

        if (msgList) {
            const card = document.createElement('article');
            card.className = 'nf-fr-stop';
            card.innerHTML = `<div class="d-flex justify-content-between align-items-center gap-2 mb-1"><strong class="small">Você</strong><span class="nf-status ${sent ? 'nf-status-done' : 'nf-status-waiting'}">${sent ? 'Salvo na Central' : 'Na fila offline'}</span></div><p class="small mb-1">${esc(message)}</p><small class="nf-text-muted-2 nf-mono">${esc(new Date().toLocaleString('pt-BR'))}</small>`;
            msgList.prepend(card);
        }

        if (sent) {
            if (msgFeedback) {
                msgFeedback.className = 'small text-success';
                msgFeedback.textContent = 'Mensagem registrada com segurança na Central da empresa.';
            }
        } else {
            const q = readMsgQueue();
            q.push(payload);
            writeMsgQueue(q);
            if (msgFeedback) {
                msgFeedback.className = 'small text-warning';
                msgFeedback.textContent = 'Sem sinal: mensagem salva localmente e será enviada automaticamente ao reconectar.';
            }
        }
    });

    window.addEventListener('online', () => {
        void flushMsgQueue();
    });
    void flushMsgQueue();
}

export function init(): void {
    const dashRadar = document.querySelector<HTMLElement>('[data-nf-field-radar]');
    if (dashRadar) {
        initDashboardRadar(dashRadar);
    }

    const fieldApp = document.querySelector<HTMLElement>('[data-nf-field-app]');
    if (fieldApp) {
        initFieldApp(fieldApp);
    }
}
