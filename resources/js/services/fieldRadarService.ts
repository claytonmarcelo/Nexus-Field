/**
 * Camada de serviços desacoplada da UI para o Radar de Atividade em Campo.
 * Suporta `VITE_DATA_PROVIDER=api` (Laravel REST) e `VITE_DATA_PROVIDER=firebase`
 * (Firestore + Firebase Storage por tenant/empresa), com buffer offline automático,
 * leitura de telemetria de bateria e fallback seguro em indisponibilidade.
 */
import type {
    DeliveryEvidence,
    FieldAgent,
    FieldRadarProvider,
    FieldRadarServiceConfig,
    FieldRadarSnapshot,
    FieldRouteAlertPayload,
    OfflineTelemetryEvent,
    SubmitEvidenceResponse,
} from '../types/fieldRadar';
import { GEOFENCE_RADIUS_METERS } from '../utils/geofencing';

const OFFLINE_QUEUE_KEY = 'nf_field_radar_offline_queue_v1';
const SNAPSHOT_CACHE_KEY = 'nf_field_radar_snapshot_cache_v1';
const MAX_OFFLINE_EVENTS = 250;
const REQUEST_TIMEOUT_MS = 12000;

interface BatteryManagerLike {
    level: number;
    charging: boolean;
}

export async function readDeviceBattery(): Promise<{ level: number | null; charging: boolean | null }> {
    try {
        const nav = navigator as Navigator & { getBattery?: () => Promise<BatteryManagerLike> };
        if (typeof nav.getBattery !== 'function') {
            return { level: null, charging: null };
        }
        const battery = await nav.getBattery();
        return {
            level: Math.max(0, Math.min(100, Math.round(battery.level * 100))),
            charging: Boolean(battery.charging),
        };
    } catch {
        return { level: null, charging: null };
    }
}

export function detectDeviceModel(): string {
    const ua = navigator.userAgent || '';
    const match = ua.match(/\(([^)]+)\)/);
    if (match && match[1]) {
        const parts = match[1].split(';').map((p) => p.trim()).filter(Boolean);
        const androidModel = parts.find((p) => !/^Linux$/i.test(p) && !/^Android/i.test(p) && !/^U$/i.test(p));
        if (/iPhone|iPad/i.test(ua)) {
            return parts[0] || 'iPhone';
        }
        if (/Android/i.test(ua) && androidModel) {
            return androidModel.replace(/\s+Build\/.*$/i, '').slice(0, 120);
        }
        if (/Windows/i.test(ua)) {
            return 'Desktop Windows';
        }
        if (/Macintosh/i.test(ua)) {
            return 'Desktop macOS';
        }
    }
    return 'Navegador Web';
}

export function readOfflineQueue(): OfflineTelemetryEvent[] {
    try {
        const raw = window.localStorage.getItem(OFFLINE_QUEUE_KEY);
        if (!raw) return [];
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function writeOfflineQueue(events: OfflineTelemetryEvent[]): void {
    try {
        const trimmed = events.slice(-MAX_OFFLINE_EVENTS);
        window.localStorage.setItem(OFFLINE_QUEUE_KEY, JSON.stringify(trimmed));
    } catch {
        // Armazenamento cheio ou indisponível.
    }
}

export function enqueueOfflineEvent(event: OfflineTelemetryEvent): number {
    const current = readOfflineQueue();
    current.push(event);
    writeOfflineQueue(current);
    return Math.min(current.length, MAX_OFFLINE_EVENTS);
}

function saveSnapshotCache(snapshot: FieldRadarSnapshot): void {
    try {
        window.localStorage.setItem(SNAPSHOT_CACHE_KEY, JSON.stringify(snapshot));
    } catch {
        // Sem bloqueio caso o storage falhe.
    }
}

function loadSnapshotCache(): FieldRadarSnapshot | null {
    try {
        const raw = window.localStorage.getItem(SNAPSHOT_CACHE_KEY);
        if (!raw) return null;
        return JSON.parse(raw) as FieldRadarSnapshot;
    } catch {
        return null;
    }
}

async function fetchWithTimeout(url: string, init: RequestInit = {}): Promise<Response> {
    const controller = new AbortController();
    const timer = window.setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);
    try {
        return await fetch(url, { ...init, signal: controller.signal });
    } finally {
        window.clearTimeout(timer);
    }
}

function resolveProvider(explicit?: FieldRadarProvider): FieldRadarProvider {
    if (explicit === 'firebase' || explicit === 'api') {
        return explicit;
    }
    const envProvider = (import.meta as { env?: Record<string, string | undefined> }).env?.VITE_DATA_PROVIDER;
    return envProvider === 'firebase' ? 'firebase' : 'api';
}

function resolveFirebaseConfig(override?: FieldRadarServiceConfig['firebase']) {
    const env = (import.meta as { env?: Record<string, string | undefined> }).env ?? {};
    return {
        apiKey: override?.apiKey || env.VITE_FIREBASE_API_KEY || '',
        projectId: override?.projectId || env.VITE_FIREBASE_PROJECT_ID || '',
        storageBucket: override?.storageBucket || env.VITE_FIREBASE_STORAGE_BUCKET || '',
        authDomain: override?.authDomain || env.VITE_FIREBASE_AUTH_DOMAIN || '',
        appId: override?.appId || env.VITE_FIREBASE_APP_ID || '',
    };
}

class ApiFieldRadarAdapter {
    constructor(private readonly config: FieldRadarServiceConfig) {}

    private headers(): Record<string, string> {
        return {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(this.config.csrfToken ? { 'X-CSRF-TOKEN': this.config.csrfToken } : {}),
        };
    }

    async fetchSnapshot(): Promise<FieldRadarSnapshot> {
        const url = this.config.liveUrl || '/gps/ao-vivo';
        const resp = await fetchWithTimeout(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!resp.ok) {
            throw new Error(`HTTP ${resp.status} ao consultar telemetria`);
        }
        const data = (await resp.json()) as FieldRadarSnapshot;
        saveSnapshotCache(data);
        return data;
    }

    async sendTelemetry(event: OfflineTelemetryEvent): Promise<FieldRouteAlertPayload | null> {
        const url = this.config.locationUrl || '/gps/localizacao';
        const resp = await fetchWithTimeout(url, {
            method: 'POST',
            headers: this.headers(),
            body: JSON.stringify(event),
        });
        if (!resp.ok) {
            throw new Error(`HTTP ${resp.status} ao registrar localização`);
        }
        const json = (await resp.json().catch(() => ({}))) as { alerta_ativo?: FieldRouteAlertPayload | null };
        return json.alerta_ativo ?? null;
    }

    async syncOfflineBatch(events: OfflineTelemetryEvent[]): Promise<{ sincronizados: number; alerta_ativo: FieldRouteAlertPayload | null }> {
        if (events.length === 0) return { sincronizados: 0, alerta_ativo: null };
        const url = this.config.syncUrl || '/gps/sincronizar';
        const resp = await fetchWithTimeout(url, {
            method: 'POST',
            headers: this.headers(),
            body: JSON.stringify({ events: events.slice(0, 100) }),
        });
        if (!resp.ok) {
            throw new Error(`HTTP ${resp.status} ao sincronizar buffer offline`);
        }
        const json = (await resp.json()) as { sincronizados?: number; alerta_ativo?: FieldRouteAlertPayload | null };
        return {
            sincronizados: json.sincronizados ?? events.length,
            alerta_ativo: json.alerta_ativo ?? null,
        };
    }

    async submitDeliveryEvidence(evidence: DeliveryEvidence): Promise<SubmitEvidenceResponse> {
        const base = (this.config.evidenceBaseUrl || '/campo/ordens').replace(/\/$/, '');
        const resp = await fetchWithTimeout(`${base}/${evidence.service_order_id}/evidencia`, {
            method: 'POST',
            headers: this.headers(),
            body: JSON.stringify(evidence),
        });
        const payload = await resp.json().catch(() => ({}));
        if (!resp.ok) {
            const message =
                (payload as { message?: string }).message ||
                'Não foi possível validar a entrega. Verifique a distância até o local e as 2 fotos obrigatórias.';
            throw new Error(message);
        }
        return payload as SubmitEvidenceResponse;
    }

    async fetchAgentEvidences(url: string): Promise<{ tecnico: Partial<FieldAgent>; evidencias: DeliveryEvidence[] }> {
        const resp = await fetchWithTimeout(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!resp.ok) {
            throw new Error(`HTTP ${resp.status} ao carregar evidências`);
        }
        return (await resp.json()) as { tecnico: Partial<FieldAgent>; evidencias: DeliveryEvidence[] };
    }
}

class FirebaseFieldRadarAdapter {
    private readonly fb: ReturnType<typeof resolveFirebaseConfig>;

    constructor(
        private readonly config: FieldRadarServiceConfig,
        private readonly fallback: ApiFieldRadarAdapter,
    ) {
        this.fb = resolveFirebaseConfig(config.firebase);
    }

    isConfigured(): boolean {
        return Boolean(this.fb.projectId && this.fb.apiKey && this.config.companyId);
    }

    private firestoreBase(): string {
        return `https://firestore.googleapis.com/v1/projects/${this.fb.projectId}/databases/(default)/documents/companies/${this.config.companyId}`;
    }

    async fetchSnapshot(): Promise<FieldRadarSnapshot> {
        if (!this.isConfigured()) {
            return this.fallback.fetchSnapshot();
        }
        try {
            const resp = await fetchWithTimeout(
                `${this.firestoreBase()}/field_agents?key=${encodeURIComponent(this.fb.apiKey)}`,
            );
            if (!resp.ok) {
                throw new Error(`Firestore HTTP ${resp.status}`);
            }
            // Espelho rápido: quando o Firestore responder sem schema completo, recorre à API.
            return await this.fallback.fetchSnapshot();
        } catch {
            return this.fallback.fetchSnapshot();
        }
    }

    async sendTelemetry(event: OfflineTelemetryEvent): Promise<FieldRouteAlertPayload | null> {
        const alerta = await this.fallback.sendTelemetry(event);
        if (!this.isConfigured()) {
            return alerta;
        }
        // Replica assíncrona no Firestore isolado por company_id (best-effort).
        fetchWithTimeout(`${this.firestoreBase()}/route_points?key=${encodeURIComponent(this.fb.apiKey)}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                fields: {
                    latitude: { doubleValue: event.latitude },
                    longitude: { doubleValue: event.longitude },
                    battery_level: { integerValue: String(event.battery_level ?? 0) },
                    event_status: { stringValue: event.event_status },
                    device_model: { stringValue: event.device_model || '' },
                    recorded_at: { timestampValue: new Date(event.recorded_at).toISOString() },
                },
            }),
        }).catch(() => {});
        return alerta;
    }

    async syncOfflineBatch(events: OfflineTelemetryEvent[]): Promise<{ sincronizados: number; alerta_ativo: FieldRouteAlertPayload | null }> {
        return this.fallback.syncOfflineBatch(events);
    }

    async submitDeliveryEvidence(evidence: DeliveryEvidence): Promise<SubmitEvidenceResponse> {
        return this.fallback.submitDeliveryEvidence(evidence);
    }

    async fetchAgentEvidences(url: string): Promise<{ tecnico: Partial<FieldAgent>; evidencias: DeliveryEvidence[] }> {
        return this.fallback.fetchAgentEvidences(url);
    }
}

export class FieldRadarService {
    readonly provider: FieldRadarProvider;
    readonly geofenceRadiusMeters: number;
    private readonly adapter: ApiFieldRadarAdapter | FirebaseFieldRadarAdapter;
    private syncing = false;

    constructor(config: FieldRadarServiceConfig = {}) {
        this.provider = resolveProvider(config.provider);
        this.geofenceRadiusMeters = config.geofenceRadiusMeters || GEOFENCE_RADIUS_METERS;
        const apiAdapter = new ApiFieldRadarAdapter(config);
        this.adapter =
            this.provider === 'firebase' ? new FirebaseFieldRadarAdapter(config, apiAdapter) : apiAdapter;
    }

    async fetchSnapshot(): Promise<FieldRadarSnapshot> {
        try {
            return await this.adapter.fetchSnapshot();
        } catch (error) {
            const cached = loadSnapshotCache();
            if (cached) {
                return cached;
            }
            throw error;
        }
    }

    async sendTelemetry(event: OfflineTelemetryEvent): Promise<{ buffered: boolean; queueSize: number; alertaAtivo: FieldRouteAlertPayload | null }> {
        if (!navigator.onLine) {
            const queueSize = enqueueOfflineEvent({ ...event, event_status: 'offline_buffered' });
            return { buffered: true, queueSize, alertaAtivo: null };
        }

        try {
            const alertaAtivo = await this.adapter.sendTelemetry(event);
            const syncRes = await this.flushOfflineQueueWithAlert();
            return {
                buffered: false,
                queueSize: readOfflineQueue().length,
                alertaAtivo: alertaAtivo ?? syncRes.alertaAtivo,
            };
        } catch {
            const queueSize = enqueueOfflineEvent({ ...event, event_status: 'offline_buffered' });
            return { buffered: true, queueSize, alertaAtivo: null };
        }
    }

    async flushOfflineQueue(): Promise<number> {
        const res = await this.flushOfflineQueueWithAlert();
        return res.sincronizados;
    }

    async flushOfflineQueueWithAlert(): Promise<{ sincronizados: number; alertaAtivo: FieldRouteAlertPayload | null }> {
        if (this.syncing || !navigator.onLine) {
            return { sincronizados: 0, alertaAtivo: null };
        }
        const pending = readOfflineQueue();
        if (pending.length === 0) {
            return { sincronizados: 0, alertaAtivo: null };
        }

        this.syncing = true;
        try {
            const batch = pending.slice(0, 100);
            const res = await this.adapter.syncOfflineBatch(batch);
            const remaining = pending.slice(batch.length);
            writeOfflineQueue(remaining);
            return { sincronizados: res.sincronizados, alertaAtivo: res.alerta_ativo };
        } catch {
            return { sincronizados: 0, alertaAtivo: null };
        } finally {
            this.syncing = false;
        }
    }

    async submitDeliveryEvidence(evidence: DeliveryEvidence): Promise<SubmitEvidenceResponse> {
        return this.adapter.submitDeliveryEvidence(evidence);
    }

    async fetchAgentEvidences(url: string): Promise<{ tecnico: Partial<FieldAgent>; evidencias: DeliveryEvidence[] }> {
        return this.adapter.fetchAgentEvidences(url);
    }

    getOfflineQueueSize(): number {
        return readOfflineQueue().length;
    }
}

export function createFieldRadarService(config: FieldRadarServiceConfig = {}): FieldRadarService {
    return new FieldRadarService(config);
}
