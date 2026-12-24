<?php

namespace App\Services\Field;

use App\Models\DeliveryEvidence;
use App\Models\ServiceOrder;
use App\Models\Technician;
use App\Services\Recusa;
use App\Support\Distancia;
use App\Support\SchemaCache;
use App\Support\Settings;
use App\Support\SettingsCatalog;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fonte da verdade no servidor para a trava sequencial de rota e validação de
 * geofencing via fórmula de Haversine (padrão configurável: 50 metros).
 */
final class RouteSequenceValidator
{
    public const RAIO_PADRAO_METROS = 50;

    public static function raioConfigurado(): int
    {
        try {
            $valor = Settings::valor(SettingsCatalog::RAIO_GEOFENCE_ROTA);
            if ($valor !== null && is_numeric($valor) && (int) $valor > 0) {
                return (int) $valor;
            }
        } catch (\Throwable) {
            // Fallback seguro para configuração de ambiente/arquivo.
        }

        $envVal = (int) config('field_radar.geofence_radius_meters', self::RAIO_PADRAO_METROS);

        return $envVal > 0 ? $envVal : self::RAIO_PADRAO_METROS;
    }

    /**
     * Lista as paradas ativas da rota do técnico com indicador de trava sequencial.
     *
     * @return list<array<string, mixed>>
     */
    public static function paradasDaRota(Technician $tecnico): array
    {
        $ordens = ServiceOrder::query()
            ->with(['client:id,name'])
            ->where(function (Builder $q) use ($tecnico): void {
                $q->where('technician_id', $tecnico->id)
                    ->orWhereHas('assignments', fn (Builder $a) => $a
                        ->where('technician_id', $tecnico->id)
                        ->whereNull('released_at'));
            })
            ->whereIn('status', ['open', 'in_progress', 'on_hold'])
            ->orderByRaw('CASE WHEN scheduled_starts_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('scheduled_starts_at')
            ->orderBy('id')
            ->limit(25)
            ->get();

        $evidenciasPorOrdem = collect();
        if ($ordens->isNotEmpty() && SchemaCache::hasTable('delivery_evidences')) {
            $evidenciasPorOrdem = DeliveryEvidence::query()
                ->where('technician_id', $tecnico->id)
                ->whereIn('service_order_id', $ordens->pluck('id'))
                ->pluck('id', 'service_order_id');
        }

        $paradas = [];
        $paradaAnteriorPendente = null;

        foreach ($ordens as $indice => $ordem) {
            $evidenciaId = $evidenciasPorOrdem->get($ordem->id);
            $concluida = $evidenciaId !== null;
            $bloqueada = $paradaAnteriorPendente !== null && ! $concluida;

            $paradas[] = [
                'ordem_id' => $ordem->id,
                'sequencia' => $indice + 1,
                'numero' => $ordem->number,
                'titulo' => $ordem->title,
                'cliente' => $ordem->client?->name ?? 'Cliente',
                'endereco' => $ordem->address_line ?? null,
                'latitude' => $ordem->latitude !== null ? (float) $ordem->latitude : null,
                'longitude' => $ordem->longitude !== null ? (float) $ordem->longitude : null,
                'status' => $ordem->status,
                'agendada_para' => $ordem->scheduled_starts_at?->toIso8601String(),
                'evidencia_id' => $evidenciaId !== null ? (int) $evidenciaId : null,
                'bloqueada' => $bloqueada,
                'motivo_bloqueio' => $bloqueada
                    ? sprintf('Finalize primeiro a parada %s (%s).', $paradaAnteriorPendente['numero'], $paradaAnteriorPendente['cliente'])
                    : null,
            ];

            if (! $concluida && $paradaAnteriorPendente === null) {
                $paradaAnteriorPendente = [
                    'ordem_id' => $ordem->id,
                    'numero' => $ordem->number,
                    'cliente' => $ordem->client?->name ?? 'Cliente',
                ];
            }
        }

        return $paradas;
    }

    /**
     * Garante (anti-IDOR/BOLA) que a ordem de serviço pertence diretamente ao
     * técnico informado ou possui atribuição ativa (`released_at IS NULL`).
     */
    public static function ordemPertenceAoTecnico(Technician $tecnico, ServiceOrder $ordem): bool
    {
        if ((int) $ordem->company_id !== (int) $tecnico->company_id) {
            return false;
        }

        if ((int) $ordem->technician_id === (int) $tecnico->id) {
            return true;
        }

        return $ordem->assignments()
            ->where('technician_id', $tecnico->id)
            ->whereNull('released_at')
            ->exists();
    }

    /**
     * Valida no servidor: (0) propriedade/atribuição da ordem (anti-IDOR),
     * (1) sequência obrigatória da rota e (2) presença física via fórmula de
     * Haversine dentro do raio configurável (50m padrão).
     *
     * @return array{distancia_metros: ?float, raio_metros: int}
     *
     * @throws Recusa
     */
    public static function validarPresencaESequencia(
        Technician $tecnico,
        ServiceOrder $ordem,
        float $latitude,
        float $longitude,
    ): array {
        $raio = self::raioConfigurado();

        if (! self::ordemPertenceAoTecnico($tecnico, $ordem)) {
            throw new Recusa(sprintf(
                'A ordem %s não está atribuída a este técnico.',
                $ordem->number,
            ));
        }

        if (! in_array($ordem->status, ['open', 'in_progress', 'on_hold'], true)) {
            throw new Recusa(sprintf(
                'A ordem %s não está aberta para comprovação em campo.',
                $ordem->number,
            ));
        }

        $paradas = self::paradasDaRota($tecnico);
        $alvo = collect($paradas)->firstWhere('ordem_id', $ordem->id);

        if ($alvo !== null && ! empty($alvo['bloqueada'])) {
            throw new Recusa((string) ($alvo['motivo_bloqueio'] ?? 'Conclua a parada anterior antes de abrir esta rota.'));
        }

        $distancia = null;
        if ($ordem->latitude !== null && $ordem->longitude !== null) {
            $distancia = Distancia::metros(
                $latitude,
                $longitude,
                $ordem->latitude,
                $ordem->longitude,
            );

            if ($distancia !== null && $distancia > $raio) {
                throw new Recusa(sprintf(
                    'Você está a %s m do endereço da ordem %s (raio permitido: %d m). Aproxime-se do local para liberar esta entrega.',
                    number_format($distancia, 1, ',', '.'),
                    $ordem->number,
                    $raio,
                ));
            }
        }

        return [
            'distancia_metros' => $distancia,
            'raio_metros' => $raio,
        ];
    }
}
