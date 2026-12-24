/**
 * Contratos TypeScript estritos do módulo Radar de Atividade em Campo & Validação de Rotas.
 */

export type ReceiverRole = 'employee' | 'owner';

export type SignalStatus = 'online' | 'offline_buffered' | 'reconnected' | 'power_off';

export type FieldRadarProvider = 'api' | 'firebase';

export interface GeoCoordinate {
    lat: number;
    lng: number;
}

export interface RoutePoint {
    lat: number;
    lng: number;
    hora: string | null;
    ordem: string;
    tipo: string;
    bateria?: number | null;
    carregando?: boolean | null;
    status?: SignalStatus;
    offline_sync?: boolean;
}

export interface RouteStop {
    ordem_id: number;
    sequencia: number;
    numero: string;
    titulo: string;
    cliente: string;
    endereco: string | null;
    latitude: number | null;
    longitude: number | null;
    status: string;
    agendada_para: string | null;
    evidencia_id: number | null;
    bloqueada: boolean;
    motivo_bloqueio: string | null;
}

export interface DeliveryEvidence {
    id?: number;
    service_order_id: number;
    order_number?: string | null;
    order_title?: string | null;
    receiver_name: string;
    receiver_role: ReceiverRole;
    receiver_role_label?: string;
    facade_photo_data: string;
    product_photo_data: string;
    latitude: number;
    longitude: number;
    address_snapshot?: string | null;
    distance_meters?: number | null;
    geofence_radius_meters?: number;
    battery_level?: number | null;
    device_model?: string | null;
    captured_at: string;
    server_recorded_at?: string | null;
    synced_from_offline?: boolean;
}

export interface FieldAgent {
    id: number;
    nome: string;
    funcao: string;
    situacao: string;
    telefone: string | null;
    aparelho: string | null;
    avatar: string | null;
    bateria: number | null;
    carregando: boolean | null;
    sinal: SignalStatus;
    evidencias_hoje: number;
    evidencias_url: string;
    posicao: GeoCoordinate | null;
    atualizado_em: string | null;
    rota: RoutePoint[];
}

export interface GeofenceCheckResult {
    inside: boolean;
    distanceMeters: number;
    radiusMeters: number;
    message: string;
}

export interface OfflineTelemetryEvent {
    latitude: number;
    longitude: number;
    accuracy?: number | null;
    speed?: number | null;
    battery_level?: number | null;
    battery_charging?: boolean | null;
    event_status: SignalStatus;
    device_model?: string | null;
    service_order_id?: number | null;
    recorded_at: string;
}

export interface MapActiveOrder {
    id: number;
    numero: string;
    titulo: string;
    cliente: string;
    endereco: string | null;
    status: string;
    status_label: string;
    tecnico_nome: string | null;
    lat: number;
    lng: number;
    url: string;
}

export interface FieldRadarSnapshot {
    atualizado_em: string;
    company_id: number | null;
    geofence_radius_meters: number;
    resumo_alertas?: {
        total_ativos: number;
        online_agora: number;
        com_alerta: number;
    };
    tecnicos: FieldAgent[];
    ordens_ativas?: MapActiveOrder[];
    total_pontos: number;
}

export interface FieldRouteAlertPayload {
    id: number;
    protocol: string;
    reference_month: string;
    alert_type: string;
    status: 'pending' | 'justified';
    status_label: string;
    technician_id: number;
    technician_name: string;
    technician_phone: string | null;
    technician_phone_digits: string;
    technician_avatar: string | null;
    service_order_id: number | null;
    order_number: string | null;
    battery_level: number;
    battery_threshold: number;
    distance_meters: number;
    route_tolerance_meters: number;
    latitude: number;
    longitude: number;
    device_model: string | null;
    custom_message: string;
    sound_profile: 'sirene' | 'radar' | 'chime' | 'vibracao';
    sound_profile_label: string;
    alert_channels: string[];
    alert_channel_labels: string[];
    justification: string | null;
    charger_confirmed: boolean;
    triggered_at: string | null;
    modal_displayed_at: string | null;
    responded_at: string | null;
}

export interface SubmitEvidenceResponse {
    status: string;
    evidencia: DeliveryEvidence;
    paradas: RouteStop[];
}

export interface FieldRadarServiceConfig {
    provider?: FieldRadarProvider;
    companyId?: number | null;
    csrfToken?: string;
    liveUrl?: string;
    locationUrl?: string;
    syncUrl?: string;
    evidenceBaseUrl?: string;
    geofenceRadiusMeters?: number;
    firebase?: {
        apiKey?: string;
        projectId?: string;
        storageBucket?: string;
        authDomain?: string;
        appId?: string;
    };
}
