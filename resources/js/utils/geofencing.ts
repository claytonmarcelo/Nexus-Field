/**
 * Utilitários de Geofencing (fórmula de Haversine) e trava sequencial de rota.
 *
 * O raio padrão é 50 metros, facilmente ajustável via variável de ambiente
 * `VITE_GEOFENCE_RADIUS_METERS` ou pela configuração administrativa da empresa.
 */
import type { GeofenceCheckResult, RouteStop } from '../types/fieldRadar';

const EARTH_RADIUS_METERS = 6_371_000;

function readEnvRadius(): number {
    const raw = (import.meta as { env?: Record<string, string | undefined> }).env?.VITE_GEOFENCE_RADIUS_METERS;
    const parsed = raw ? Number(raw) : NaN;
    return Number.isFinite(parsed) && parsed > 0 ? Math.round(parsed) : 50;
}

export const GEOFENCE_RADIUS_METERS: number = readEnvRadius();

function toRadians(degrees: number): number {
    return (degrees * Math.PI) / 180;
}

/**
 * Calcula a distância sobre a superfície da Terra (em metros) entre duas coordenadas.
 */
export function calculateHaversineDistanceMeters(
    lat1: number,
    lng1: number,
    lat2: number,
    lng2: number,
): number {
    const dLat = toRadians(lat2 - lat1);
    const dLng = toRadians(lng2 - lng1);

    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(toRadians(lat1)) * Math.cos(toRadians(lat2)) * Math.sin(dLng / 2) ** 2;

    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));

    return Math.round(EARTH_RADIUS_METERS * c * 10) / 10;
}

/**
 * Valida se a coordenada atual do colaborador está dentro do raio de geofencing permitido.
 */
export function validateGeofencePresence(
    currentLat: number,
    currentLng: number,
    targetLat: number | null,
    targetLng: number | null,
    radiusMeters: number = GEOFENCE_RADIUS_METERS,
): GeofenceCheckResult {
    const safeRadius = Number.isFinite(radiusMeters) && radiusMeters > 0 ? radiusMeters : GEOFENCE_RADIUS_METERS;

    if (targetLat === null || targetLng === null) {
        return {
            inside: true,
            distanceMeters: 0,
            radiusMeters: safeRadius,
            message: 'Endereço sem coordenadas fixas; a comprovação registra a posição atual via satélite.',
        };
    }

    const distanceMeters = calculateHaversineDistanceMeters(currentLat, currentLng, targetLat, targetLng);
    const inside = distanceMeters <= safeRadius;

    return {
        inside,
        distanceMeters,
        radiusMeters: safeRadius,
        message: inside
            ? `Presença confirmada a ${distanceMeters.toFixed(1)} m do local (limite: ${safeRadius} m).`
            : `Fora do raio permitido: você está a ${distanceMeters.toFixed(1)} m do endereço (limite: ${safeRadius} m).`,
    };
}

/**
 * Verifica se a parada pode ser aberta respeitando a trava sequencial da rota.
 */
export function evaluateRouteSequenceLock(
    stops: RouteStop[],
    stopOrderId: number,
): { unlocked: boolean; reason: string | null } {
    const target = stops.find((stop) => stop.ordem_id === stopOrderId);
    if (!target) {
        return { unlocked: true, reason: null };
    }

    if (target.evidencia_id !== null) {
        return { unlocked: false, reason: 'Esta parada já foi comprovada e concluída.' };
    }

    if (target.bloqueada) {
        return {
            unlocked: false,
            reason: target.motivo_bloqueio ?? 'Conclua a parada anterior antes de liberar esta rota.',
        };
    }

    return { unlocked: true, reason: null };
}
