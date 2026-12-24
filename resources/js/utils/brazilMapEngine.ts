/*
 * Motor compartilhado de mapa interativo em tempo real para todo o Brasil
 * (com destaque inicial no Rio de Janeiro, estados vizinhos e cobertura nacional).
 *
 * Camadas cartográficas 100% reais (maxNativeZoom 19 / maxZoom 22):
 * - hybrid:    Satélite Esri + malha viária + nomes de bairros/comunidades
 * - streets:   OpenStreetMap Brasil (ruas, avenidas, vielas, becos, escadarias, corredores)
 * - satellite: Esri World Imagery puro (inspeção limpa de telhados e fachadas)
 * - clean:     Carto Voyager (claro) / Dark Matter (escuro) sincronizado com o tema
 *
 * Recursos em tempo real via backend (/gps/geo/buscar e /gps/geo/reverso):
 * - Busca de rua, avenida, travessa, viela, beco, corredor, bairro, comunidade e CEP
 * - Clique em qualquer ponto do mapa para descobrir o endereço real exato
 * - Cache client-side de reverse geocoding para enriquecer popups e inspetores
 * - Tela cheia (Esc fecha), Zoom com roda, Minha localização e Enquadrar equipe
 */
import L from 'leaflet';

export type BrazilMapLayerMode = 'hybrid' | 'streets' | 'satellite' | 'clean';

export interface GeocodedAddress {
    disponivel?: boolean;
    nome?: string;
    logradouro?: string | null;
    tipo_via: string;
    numero?: string | null;
    sub_bairro?: string | null;
    bairro?: string | null;
    cidade?: string | null;
    estado?: string | null;
    uf?: string | null;
    cep?: string | null;
    endereco_completo: string;
    lat: number;
    lng: number;
    boundingbox?: number[] | null;
    fonte?: string;
    google_maps_url: string;
    street_view_url: string;
}

export interface BrazilMapEngineOptions {
    mapElement: HTMLElement;
    hostElement?: HTMLElement | null;
    searchUrl?: string;
    reverseUrl?: string;
    defaultLayer?: BrazilMapLayerMode;
    initialCenter?: [number, number];
    initialZoom?: number;
    onAddressInspected?: (addr: GeocodedAddress) => void;
    onFitTeam?: () => void;
}

export interface BrazilMapEngine {
    map: L.Map;
    setLayer: (mode: BrazilMapLayerMode) => void;
    getLayer: () => BrazilMapLayerMode;
    resolveAddress: (lat: number, lng: number) => Promise<GeocodedAddress | null>;
    inspectPoint: (lat: number, lng: number, openPopup?: boolean) => Promise<GeocodedAddress | null>;
    showHudAddress: (addr: GeocodedAddress | null, loadingText?: string) => void;
    setFullscreen: (enabled: boolean) => void;
    flyToCoords: (lat: number, lng: number, zoom?: number) => void;
    invalidate: () => void;
}

const DEFAULT_CENTER_RJ: [number, number] = [-22.9068, -43.1729];

function esc(value: string | number | null | undefined): string {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function isDarkTheme(): boolean {
    return document.documentElement.getAttribute('data-bs-theme') === 'dark';
}

function buildCleanTileUrl(): string {
    return isDarkTheme()
        ? 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png'
        : 'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png';
}

function buildLayers(): Record<BrazilMapLayerMode, L.Layer> {
    const imagery = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        {
            attribution: 'Satélite &copy; Esri',
            maxNativeZoom: 19,
            maxZoom: 22,
        },
    );

    const hybridImagery = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        {
            attribution: 'Satélite &copy; Esri',
            maxNativeZoom: 19,
            maxZoom: 22,
        },
    );

    const hybridRoads = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}',
        {
            maxNativeZoom: 19,
            maxZoom: 22,
            opacity: 0.92,
        },
    );

    const hybridPlaces = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
        {
            maxNativeZoom: 19,
            maxZoom: 22,
            opacity: 0.95,
        },
    );

    const streets = L.tileLayer(
        'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        {
            attribution: '&copy; OpenStreetMap Brasil',
            maxNativeZoom: 19,
            maxZoom: 22,
        },
    );

    const clean = L.tileLayer(buildCleanTileUrl(), {
        attribution: '&copy; OpenStreetMap &copy; CARTO',
        subdomains: 'abcd',
        maxNativeZoom: 19,
        maxZoom: 22,
    });

    return {
        hybrid: L.layerGroup([hybridImagery, hybridRoads, hybridPlaces]),
        streets,
        satellite: imagery,
        clean,
    };
}

function zoomForWayType(tipoVia: string, bbox?: number[] | null): number {
    if (Array.isArray(bbox) && bbox.length === 4) {
        const spanLat = Math.abs(bbox[1] - bbox[0]);
        const spanLng = Math.abs(bbox[3] - bbox[2]);
        const maxSpan = Math.max(spanLat, spanLng);
        if (maxSpan > 0.25) return 11;
        if (maxSpan > 0.08) return 13;
        if (maxSpan > 0.02) return 15;
    }
    const lower = tipoVia.toLowerCase();
    if (lower.includes('viela') || lower.includes('beco') || lower.includes('escadaria') || lower.includes('corredor')) {
        return 19;
    }
    if (lower.includes('rua') || lower.includes('avenida') || lower.includes('travessa') || lower.includes('via')) {
        return 18;
    }
    if (lower.includes('comunidade') || lower.includes('sub-bairro') || lower.includes('bairro')) {
        return 16;
    }
    if (lower.includes('município') || lower.includes('localidade')) {
        return 12;
    }
    return 17;
}

function formatLocationSubtitle(addr: GeocodedAddress): string {
    const parts = [
        addr.sub_bairro,
        addr.bairro && addr.bairro !== addr.sub_bairro ? addr.bairro : null,
        addr.cidade ? (addr.uf ? `${addr.cidade} - ${addr.uf}` : addr.cidade) : addr.estado,
        addr.cep ? `CEP ${addr.cep}` : null,
    ].filter((v): v is string => Boolean(v && v.trim()));
    return parts.join(' · ') || addr.endereco_completo;
}

function buildInspectPopupHtml(addr: GeocodedAddress): string {
    const title = addr.logradouro || addr.nome || addr.endereco_completo;
    const numero = addr.numero ? `, nº ${addr.numero}` : '';
    const sub = formatLocationSubtitle(addr);

    return `
        <div class="nf-gps-popup">
            <div class="mb-1">
                <span class="nf-map-via-badge">${esc(addr.tipo_via || 'Local')}</span>
            </div>
            <strong class="d-block">${esc(title)}${esc(numero)}</strong>
            ${sub ? `<div class="small mt-1">${esc(sub)}</div>` : ''}
            <div class="small nf-mono mt-1 opacity-75">${esc(Number(addr.lat).toFixed(6))}, ${esc(Number(addr.lng).toFixed(6))}</div>
            ${addr.fonte ? `<div class="small opacity-75 mt-1">Fonte: ${esc(addr.fonte)}</div>` : ''}
            <div class="d-flex flex-wrap gap-1 mt-2">
                <a class="btn btn-sm btn-primary rounded-pill py-0 px-2" href="${esc(addr.street_view_url)}" target="_blank" rel="noopener">
                    <i class="fa-solid fa-street-view me-1" aria-hidden="true"></i>Street View
                </a>
                <a class="btn btn-sm btn-outline-secondary rounded-pill py-0 px-2" href="${esc(addr.google_maps_url)}" target="_blank" rel="noopener">
                    <i class="fa-solid fa-diamond-turn-right me-1" aria-hidden="true"></i>Google Maps
                </a>
            </div>
        </div>
    `;
}

export function createBrazilMapEngine(options: BrazilMapEngineOptions): BrazilMapEngine {
    const host = options.hostElement ?? options.mapElement.parentElement;
    const searchUrl = options.searchUrl || host?.dataset.nfGeoSearchUrl || '/gps/geo/buscar';
    const reverseUrl = options.reverseUrl || host?.dataset.nfGeoReverseUrl || '/gps/geo/reverso';

    const map = L.map(options.mapElement, {
        scrollWheelZoom: false,
        maxZoom: 22,
        zoomControl: true,
    }).setView(options.initialCenter ?? DEFAULT_CENTER_RJ, options.initialZoom ?? 12);

    const layers = buildLayers();
    let currentLayer: BrazilMapLayerMode = options.defaultLayer ?? 'hybrid';
    layers[currentLayer].addTo(map);

    const inspectLayer = L.layerGroup().addTo(map);
    const reverseCache = new Map<string, GeocodedAddress>();
    let inspectMarker: L.CircleMarker | null = null;
    let wheelEnabled = false;
    let fullscreen = false;
    let searchTimer: number | null = null;
    let activeAbort: AbortController | null = null;

    const hudEl = host?.querySelector<HTMLElement>('[data-nf-map-hud]') ?? null;
    const searchInput = host?.querySelector<HTMLInputElement>('[data-nf-map-search-input]') ?? null;
    const searchBtn = host?.querySelector<HTMLButtonElement>('[data-nf-map-search-btn]') ?? null;
    const searchClearBtn = host?.querySelector<HTMLButtonElement>('[data-nf-map-search-clear]') ?? null;
    const resultsBox = host?.querySelector<HTMLElement>('[data-nf-map-search-results]') ?? null;
    const wheelBtn = host?.querySelector<HTMLButtonElement>('[data-nf-map-wheel]') ?? null;
    const fsBtn = host?.querySelector<HTMLButtonElement>('[data-nf-map-fullscreen]') ?? null;
    const locateBtn = host?.querySelector<HTMLButtonElement>('[data-nf-map-locate]') ?? null;
    const fitBtn = host?.querySelector<HTMLButtonElement>('[data-nf-map-fit]') ?? null;

    const invalidate = () => {
        window.setTimeout(() => map.invalidateSize(), 90);
    };

    const setLayer = (mode: BrazilMapLayerMode) => {
        if (!layers[mode]) return;
        (Object.keys(layers) as BrazilMapLayerMode[]).forEach((key) => {
            if (map.hasLayer(layers[key])) {
                map.removeLayer(layers[key]);
            }
        });
        if (mode === 'clean') {
            (layers.clean as L.TileLayer).setUrl(buildCleanTileUrl());
        }
        layers[mode].addTo(map);
        currentLayer = mode;

        host?.querySelectorAll<HTMLButtonElement>('[data-nf-map-layer]').forEach((btn) => {
            const active = btn.dataset.nfMapLayer === mode;
            btn.classList.toggle('btn-primary', active);
            btn.classList.toggle('btn-outline-secondary', !active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    };

    const showHudAddress = (addr: GeocodedAddress | null, loadingText?: string) => {
        if (!hudEl) return;
        if (loadingText) {
            hudEl.innerHTML = `<span class="small nf-text-muted-2"><i class="fa-solid fa-spinner fa-spin me-1" aria-hidden="true"></i>${esc(loadingText)}</span>`;
            hudEl.hidden = false;
            return;
        }
        if (!addr) {
            hudEl.hidden = true;
            return;
        }
        const title = addr.logradouro || addr.nome || addr.endereco_completo;
        const numero = addr.numero ? `, nº ${addr.numero}` : '';
        const sub = formatLocationSubtitle(addr);

        hudEl.innerHTML = `
            <div class="nf-map-hud-body">
                <span class="nf-map-via-badge">${esc(addr.tipo_via || 'Local')}</span>
                <div class="min-w-0 flex-grow-1">
                    <strong class="d-block text-truncate">${esc(title)}${esc(numero)}</strong>
                    <small class="nf-text-muted-2 d-block text-truncate">${esc(sub)}</small>
                </div>
            </div>
            <div class="nf-map-hud-actions">
                <a class="btn btn-sm btn-outline-secondary rounded-pill" href="${esc(addr.street_view_url)}" target="_blank" rel="noopener" title="Abrir Street View 360°">
                    <i class="fa-solid fa-street-view me-1" aria-hidden="true"></i>Street View
                </a>
                <a class="btn btn-sm btn-outline-primary rounded-pill" href="${esc(addr.google_maps_url)}" target="_blank" rel="noopener" title="Abrir no Google Maps">
                    <i class="fa-solid fa-diamond-turn-right me-1" aria-hidden="true"></i>Maps
                </a>
            </div>
        `;
        hudEl.hidden = false;
    };

    const placeInspectPin = (lat: number, lng: number, html: string, openPopup = true) => {
        if (inspectMarker) {
            inspectLayer.removeLayer(inspectMarker);
        }
        inspectMarker = L.circleMarker([lat, lng], {
            radius: 7.5,
            color: '#22c55e',
            weight: 3,
            fillColor: '#052e16',
            fillOpacity: 0.72,
        })
            .bindPopup(html)
            .addTo(inspectLayer);

        if (openPopup) {
            inspectMarker.openPopup();
        }
    };

    const resolveAddress = async (lat: number, lng: number): Promise<GeocodedAddress | null> => {
        const key = `${lat.toFixed(5)},${lng.toFixed(5)}`;
        if (reverseCache.has(key)) {
            return reverseCache.get(key) ?? null;
        }
        try {
            const url = `${reverseUrl}?lat=${encodeURIComponent(lat.toFixed(6))}&lng=${encodeURIComponent(lng.toFixed(6))}`;
            const resp = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!resp.ok) return null;
            const data = (await resp.json()) as GeocodedAddress;
            reverseCache.set(key, data);
            return data;
        } catch {
            return null;
        }
    };

    const inspectPoint = async (lat: number, lng: number, openPopup = true): Promise<GeocodedAddress | null> => {
        showHudAddress(null, 'Consultando rua, viela, beco e comunidade em tempo real…');
        placeInspectPin(
            lat,
            lng,
            `<div class="nf-gps-popup"><div class="small"><i class="fa-solid fa-spinner fa-spin me-1"></i>Identificando endereço real…</div></div>`,
            openPopup,
        );

        const addr = await resolveAddress(lat, lng);
        if (!addr) {
            const fallback: GeocodedAddress = {
                disponivel: false,
                tipo_via: 'Coordenada GPS',
                endereco_completo: `${lat.toFixed(6)}, ${lng.toFixed(6)}`,
                lat,
                lng,
                google_maps_url: `https://www.google.com/maps?q=${lat.toFixed(6)},${lng.toFixed(6)}`,
                street_view_url: `https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=${lat.toFixed(6)},${lng.toFixed(6)}`,
            };
            showHudAddress(fallback);
            placeInspectPin(lat, lng, buildInspectPopupHtml(fallback), openPopup);
            return null;
        }

        showHudAddress(addr);
        placeInspectPin(lat, lng, buildInspectPopupHtml(addr), openPopup);
        options.onAddressInspected?.(addr);
        return addr;
    };

    const setWheelZoom = (enabled: boolean) => {
        wheelEnabled = enabled;
        if (enabled) map.scrollWheelZoom.enable();
        else map.scrollWheelZoom.disable();
        if (wheelBtn) {
            wheelBtn.classList.toggle('btn-primary', enabled);
            wheelBtn.classList.toggle('btn-outline-secondary', !enabled);
            wheelBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        }
    };

    const setFullscreen = (enabled: boolean) => {
        fullscreen = enabled;
        host?.classList.toggle('is-fullscreen', enabled);
        document.body.classList.toggle('nf-map-lock-scroll', enabled);
        if (fsBtn) {
            fsBtn.classList.toggle('btn-primary', enabled);
            fsBtn.classList.toggle('btn-outline-secondary', !enabled);
            fsBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            fsBtn.innerHTML = enabled
                ? '<i class="fa-solid fa-compress me-1" aria-hidden="true"></i><span>Sair</span>'
                : '<i class="fa-solid fa-expand me-1" aria-hidden="true"></i><span>Tela cheia</span>';
        }
        if (enabled) {
            setWheelZoom(true);
        }
        invalidate();
        window.setTimeout(() => map.invalidateSize(), 260);
    };

    const closeResults = () => {
        if (resultsBox) {
            resultsBox.hidden = true;
            resultsBox.innerHTML = '';
        }
    };

    const selectSearchResult = (item: GeocodedAddress) => {
        closeResults();
        if (searchInput) {
            searchInput.value = item.nome || item.endereco_completo;
        }
        if (searchClearBtn) searchClearBtn.hidden = false;
        const zoom = zoomForWayType(item.tipo_via || '', item.boundingbox);
        map.flyTo([item.lat, item.lng], zoom, { duration: 0.7 });
        showHudAddress(item);
        placeInspectPin(item.lat, item.lng, buildInspectPopupHtml(item), true);
        options.onAddressInspected?.(item);
    };

    const runSearch = async (rawQuery: string) => {
        const q = rawQuery.trim();
        if (!resultsBox) return;
        if (q.length < 2) {
            closeResults();
            return;
        }

        activeAbort?.abort();
        activeAbort = new AbortController();
        const center = map.getCenter();

        resultsBox.innerHTML = '<div class="nf-map-search-status"><i class="fa-solid fa-spinner fa-spin me-1" aria-hidden="true"></i>Buscando endereço real no Brasil…</div>';
        resultsBox.hidden = false;

        try {
            const url = `${searchUrl}?q=${encodeURIComponent(q)}&lat=${encodeURIComponent(center.lat.toFixed(4))}&lng=${encodeURIComponent(center.lng.toFixed(4))}&limit=8`;
            const resp = await fetch(url, {
                signal: activeAbort.signal,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!resp.ok) {
                throw new Error(`HTTP ${resp.status}`);
            }
            const json = (await resp.json()) as { resultados?: GeocodedAddress[] };
            const items = Array.isArray(json.resultados) ? json.resultados : [];

            if (items.length === 0) {
                resultsBox.innerHTML = '<div class="nf-map-search-status">Nenhum endereço encontrado. Tente incluir bairro, cidade ou UF (ex.: "Viela da Paz, Rocinha, RJ").</div>';
                return;
            }

            resultsBox.innerHTML = items.map((item, idx) => `
                <button type="button" class="nf-map-search-item" data-nf-geo-idx="${idx}">
                    <span class="nf-map-via-badge">${esc(item.tipo_via || 'Local')}</span>
                    <span class="min-w-0 flex-grow-1 text-start">
                        <strong class="d-block text-truncate">${esc(item.nome || item.endereco_completo)}${item.numero ? `, ${esc(item.numero)}` : ''}</strong>
                        <small class="nf-text-muted-2 d-block text-truncate">${esc(formatLocationSubtitle(item))}</small>
                    </span>
                </button>
            `).join('');

            resultsBox.querySelectorAll<HTMLButtonElement>('[data-nf-geo-idx]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const idx = Number(btn.dataset.nfGeoIdx);
                    const picked = items[idx];
                    if (picked) selectSearchResult(picked);
                });
            });
        } catch (err) {
            if (err instanceof DOMException && err.name === 'AbortError') return;
            resultsBox.innerHTML = '<div class="nf-map-search-status text-danger">Serviço de busca temporariamente indisponível. Tente novamente.</div>';
        }
    };

    // Eventos de busca real (debounce 350ms + Enter imediato)
    searchInput?.addEventListener('input', () => {
        const val = searchInput.value;
        if (searchClearBtn) searchClearBtn.hidden = val.length === 0;
        if (searchTimer !== null) window.clearTimeout(searchTimer);
        if (val.trim().length < 2) {
            closeResults();
            return;
        }
        searchTimer = window.setTimeout(() => void runSearch(val), 350);
    });

    searchInput?.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter') {
            ev.preventDefault();
            if (searchTimer !== null) window.clearTimeout(searchTimer);
            void runSearch(searchInput.value);
        } else if (ev.key === 'Escape') {
            closeResults();
        }
    });

    searchBtn?.addEventListener('click', () => {
        if (searchInput) void runSearch(searchInput.value);
    });

    searchClearBtn?.addEventListener('click', () => {
        if (searchInput) {
            searchInput.value = '';
            searchInput.focus();
        }
        searchClearBtn.hidden = true;
        closeResults();
    });

    document.addEventListener('click', (ev) => {
        if (host && !host.contains(ev.target as Node)) {
            closeResults();
        }
    });

    // Alternância das 4 camadas reais
    host?.querySelectorAll<HTMLButtonElement>('[data-nf-map-layer]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.dataset.nfMapLayer as BrazilMapLayerMode;
            if (mode) setLayer(mode);
        });
    });

    wheelBtn?.addEventListener('click', () => setWheelZoom(!wheelEnabled));
    fsBtn?.addEventListener('click', () => setFullscreen(!fullscreen));
    fitBtn?.addEventListener('click', () => options.onFitTeam?.());

    locateBtn?.addEventListener('click', () => {
        if (!navigator.geolocation) return;
        showHudAddress(null, 'Obtendo sua localização atual via GPS…');
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                map.flyTo([pos.coords.latitude, pos.coords.longitude], 18, { duration: 0.7 });
                void inspectPoint(pos.coords.latitude, pos.coords.longitude, true);
            },
            () => {
                showHudAddress(null);
            },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    });

    // Clique livre em qualquer rua, viela, beco ou comunidade -> endereço real.
    map.on('click', (ev: L.LeafletMouseEvent) => {
        closeResults();
        void inspectPoint(ev.latlng.lat, ev.latlng.lng, true);
    });

    // Esc fecha o modo tela cheia.
    document.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape' && fullscreen) {
            setFullscreen(false);
        }
    });

    // Observa troca de tema claro/escuro para atualizar a camada `clean`.
    const observer = new MutationObserver(() => {
        if (currentLayer === 'clean') {
            (layers.clean as L.TileLayer).setUrl(buildCleanTileUrl());
        }
    });
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });

    invalidate();

    return {
        map,
        setLayer,
        getLayer: () => currentLayer,
        resolveAddress,
        inspectPoint,
        showHudAddress,
        setFullscreen,
        flyToCoords: (lat: number, lng: number, zoom = 18) => map.flyTo([lat, lng], zoom, { duration: 0.65 }),
        invalidate,
    };
}
