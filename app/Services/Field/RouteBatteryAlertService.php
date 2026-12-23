<?php

namespace App\Services\Field;

use App\Models\FieldRouteAlert;
use App\Models\Notification;
use App\Models\ServiceOrder;
use App\Models\Technician;
use App\Models\User;
use App\Support\Auditor;
use App\Support\Distancia;
use App\Support\NotificationBadge;
use App\Support\SchemaCache;
use App\Support\Settings;
use App\Support\SettingsCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Monitoramento rigoroso de saída de rota combinada com bateria crítica (≤ 30%).
 *
 * Gera protocolo mensal único (MON-YYYYMM-NNNN), aciona notificações para o
 * funcionário e para a gestão interna, e mantém o registro auditável pelo mês
 * inteiro como garantia de ciência, entrega do modal e justificativa do colaborador.
 */
final class RouteBatteryAlertService
{
    public const LIMITE_BATERIA_PADRAO = 30;

    public const TOLERANCIA_ROTA_PADRAO = 250;

    public const COOLDOWN_MINUTOS = 15;

    public const JANELA_PENDENTE_HORAS = 4;

    public static function limiteBateria(?int $companyId = null): int
    {
        try {
            $valor = Settings::valor(SettingsCatalog::ALERTA_BATERIA_LIMITE, $companyId);
            if ($valor !== null && is_numeric($valor)) {
                return max(10, min(50, (int) $valor));
            }
        } catch (\Throwable) {
            // Fallback seguro para o padrão da casa.
        }

        return self::LIMITE_BATERIA_PADRAO;
    }

    public static function toleranciaDesvioMetros(?int $companyId = null): int
    {
        try {
            $valor = Settings::valor(SettingsCatalog::ALERTA_DESVIO_ROTA_METROS, $companyId);
            if ($valor !== null && is_numeric($valor)) {
                return max(50, min(10000, (int) $valor));
            }
        } catch (\Throwable) {
            // Fallback seguro para o padrão da casa.
        }

        return self::TOLERANCIA_ROTA_PADRAO;
    }

    public static function toqueConfigurado(?int $companyId = null): string
    {
        try {
            $valor = (string) Settings::valor(SettingsCatalog::ALERTA_ROTA_BATERIA_TOQUE, $companyId);
            if (array_key_exists($valor, FieldRouteAlert::SOUND_PROFILES)) {
                return $valor;
            }
        } catch (\Throwable) {
            // Fallback seguro.
        }

        return 'sirene';
    }

    public static function mensagemModelo(?int $companyId = null): string
    {
        $padrao = (string) SettingsCatalog::PREFERENCIAS[SettingsCatalog::ALERTA_ROTA_BATERIA_MENSAGEM]['padrao'];

        try {
            $valor = trim((string) Settings::valor(SettingsCatalog::ALERTA_ROTA_BATERIA_MENSAGEM, $companyId));
            if ($valor !== '') {
                return $valor;
            }
        } catch (\Throwable) {
            // Fallback seguro.
        }

        return $padrao;
    }

    public static function renderizarMensagem(
        Technician $tecnico,
        int $bateria,
        float $distanciaMetros,
        ?string $ordemNumero,
        ?int $companyId = null,
    ): string {
        $modelo = self::mensagemModelo($companyId ?? $tecnico->company_id);

        return strtr($modelo, [
            '{nome}' => $tecnico->name,
            '{bateria}' => (string) $bateria,
            '{distancia}' => number_format($distanciaMetros, 0, ',', '.'),
            '{ordem}' => $ordemNumero ?: 'em atendimento',
        ]);
    }

    /**
     * Avalia a telemetria recebida do aparelho e dispara (ou devolve) o alerta
     * pendente quando o técnico estiver fora da rota e com bateria crítica.
     */
    public static function avaliarTelemetria(
        Technician $tecnico,
        float $latitude,
        float $longitude,
        ?int $batteryLevel,
        ?bool $charging,
        ?int $serviceOrderId = null,
        ?string $deviceModel = null,
    ): ?FieldRouteAlert {
        if (! SchemaCache::hasTable('field_route_alerts')) {
            return null;
        }

        $agora = now();

        // Se já houver aviso pendente recente, devolve o mesmo protocolo para
        // garantir que o modal permaneça visível até o colaborador justificar.
        $pendente = FieldRouteAlert::query()
            ->anyCompany()
            ->with(['technician:id,name,phone,avatar_data', 'serviceOrder:id,number'])
            ->where('company_id', $tecnico->company_id)
            ->where('technician_id', $tecnico->id)
            ->where('status', FieldRouteAlert::STATUS_PENDING)
            ->where('triggered_at', '>=', $agora->copy()->subHours(self::JANELA_PENDENTE_HORAS))
            ->latest('triggered_at')
            ->first();

        if ($pendente !== null) {
            return $pendente;
        }

        $limiteBateria = self::limiteBateria($tecnico->company_id);
        if ($batteryLevel === null || $batteryLevel > $limiteBateria || $charging === true) {
            return null;
        }

        $alvo = self::alvoRotaAtiva($tecnico, $serviceOrderId, $latitude, $longitude);
        if ($alvo === null) {
            return null;
        }

        $tolerancia = self::toleranciaDesvioMetros($tecnico->company_id);
        $distancia = Distancia::metros($latitude, $longitude, $alvo['latitude'], $alvo['longitude']);

        if ($distancia === null || $distancia <= $tolerancia) {
            return null;
        }

        // Evita disparo imediato repetido após o funcionário justificar.
        $recenteJustificado = FieldRouteAlert::query()
            ->anyCompany()
            ->where('company_id', $tecnico->company_id)
            ->where('technician_id', $tecnico->id)
            ->where('status', FieldRouteAlert::STATUS_JUSTIFIED)
            ->where('responded_at', '>=', $agora->copy()->subMinutes(self::COOLDOWN_MINUTOS))
            ->exists();

        if ($recenteJustificado) {
            return null;
        }

        $mesReferencia = $agora->format('Y-m');
        $toque = self::toqueConfigurado($tecnico->company_id);
        $mensagem = self::renderizarMensagem($tecnico, $batteryLevel, $distancia, $alvo['numero'], $tecnico->company_id);

        $alerta = DB::transaction(function () use (
            $tecnico,
            $alvo,
            $mesReferencia,
            $batteryLevel,
            $limiteBateria,
            $distancia,
            $tolerancia,
            $latitude,
            $longitude,
            $deviceModel,
            $mensagem,
            $toque,
            $agora,
        ): FieldRouteAlert {
            $protocolo = self::gerarProtocolo($tecnico->company_id, $mesReferencia);

            return FieldRouteAlert::query()->create([
                'company_id' => $tecnico->company_id,
                'technician_id' => $tecnico->id,
                'service_order_id' => $alvo['ordem_id'],
                'protocol' => $protocolo,
                'reference_month' => $mesReferencia,
                'alert_type' => FieldRouteAlert::TYPE_ROUTE_BATTERY,
                'status' => FieldRouteAlert::STATUS_PENDING,
                'battery_level' => $batteryLevel,
                'battery_threshold' => $limiteBateria,
                'distance_meters' => round($distancia, 2),
                'route_tolerance_meters' => $tolerancia,
                'latitude' => round($latitude, 7),
                'longitude' => round($longitude, 7),
                'device_model' => $deviceModel !== null && trim($deviceModel) !== '' ? trim($deviceModel) : $tecnico->device_model,
                'custom_message' => $mensagem,
                'sound_profile' => $toque,
                'alert_channels' => ['notification'],
                'triggered_at' => $agora,
            ]);
        });

        self::notificarDisparo($alerta, $tecnico, $alvo['numero']);

        Auditor::gravar(
            'alerta fora de rota e bateria baixa',
            $alerta,
            [],
            sprintf(
                'Protocolo %s: %s fora da rota (%s m) com bateria em %d%%.',
                $alerta->protocol,
                $tecnico->name,
                number_format($distancia, 0, ',', '.'),
                $batteryLevel,
            ),
        );

        return $alerta->load(['technician:id,name,phone,avatar_data', 'serviceOrder:id,number']);
    }

    /**
     * Registra a ciência técnica de que o modal e os canais sonoros/vibratórios foram acionados no aparelho.
     *
     * @param  array<int, string>  $channels
     */
    public static function registrarExibicaoModal(FieldRouteAlert $alerta, array $channels = []): FieldRouteAlert
    {
        $validos = array_keys(FieldRouteAlert::CHANNEL_LABELS);
        $atuais = is_array($alerta->alert_channels) ? $alerta->alert_channels : [];
        $filtrados = array_filter($channels, static fn (mixed $c): bool => is_string($c) && in_array($c, $validos, true));
        $mesclados = array_values(array_unique(array_merge($atuais, ['modal'], $filtrados)));

        $alerta->forceFill([
            'modal_displayed_at' => $alerta->modal_displayed_at ?? now(),
            'alert_channels' => $mesclados,
        ])->save();

        return $alerta->fresh(['technician:id,name,phone,avatar_data', 'serviceOrder:id,number']);
    }

    /**
     * Grava a justificativa do motivo da saída de rota e a confirmação de recarga do aparelho.
     */
    public static function registrarJustificativa(
        FieldRouteAlert $alerta,
        string $justificativa,
        bool $chargerConfirmed,
        ?float $latitude = null,
        ?float $longitude = null,
        ?int $batteryLevel = null,
    ): FieldRouteAlert {
        $agora = now();
        $texto = trim($justificativa);

        $alerta->forceFill([
            'status' => FieldRouteAlert::STATUS_JUSTIFIED,
            'justification' => $texto,
            'charger_confirmed' => $chargerConfirmed,
            'modal_displayed_at' => $alerta->modal_displayed_at ?? $agora,
            'responded_at' => $agora,
            'response_latitude' => $latitude !== null ? round($latitude, 7) : null,
            'response_longitude' => $longitude !== null ? round($longitude, 7) : null,
            'response_battery_level' => $batteryLevel,
        ])->save();

        $alerta->load(['technician:id,name,phone,avatar_data', 'serviceOrder:id,number']);

        if (SchemaCache::hasTable('notifications')) {
            $gestores = User::query()
                ->where('company_id', $alerta->company_id)
                ->whereNull('deleted_at')
                ->whereHas('roles', fn (Builder $r) => $r->whereIn('slug', ['administrator', 'supervisor']))
                ->pluck('id')
                ->unique()
                ->values();

            $nome = $alerta->technician?->name ?? 'Colaborador';
            $titulo = sprintf('Justificativa registrada · %s (%s)', $nome, $alerta->protocol);
            $corpo = sprintf(
                '%s informou o motivo da saída de rota: "%s".%s',
                $nome,
                $texto,
                $chargerConfirmed ? ' Confirmou que está colocando o aparelho para carregar.' : ' Recarga ainda não confirmada.',
            );

            $rows = [];
            foreach ($gestores as $userId) {
                $rows[] = [
                    'company_id' => $alerta->company_id,
                    'user_id' => $userId,
                    'type' => 'route_battery_justified',
                    'title' => $titulo,
                    'body' => $corpo,
                    'link' => route('gps.index').'#garantia-mensal',
                    'data' => json_encode([
                        'alert_id' => $alerta->id,
                        'protocol' => $alerta->protocol,
                        'technician_id' => $alerta->technician_id,
                        'charger_confirmed' => $chargerConfirmed,
                    ], JSON_UNESCAPED_UNICODE),
                    'created_at' => $agora,
                    'updated_at' => $agora,
                ];
            }

            if ($rows !== []) {
                Notification::query()->insert($rows);
                NotificationBadge::invalidate();
            }
        }

        Auditor::gravar(
            'justificativa de saída de rota registrada',
            $alerta,
            [],
            sprintf(
                'Protocolo %s justificado por %s%s.',
                $alerta->protocol,
                $alerta->technician?->name ?? 'Colaborador',
                $chargerConfirmed ? ' (carregador confirmado)' : '',
            ),
        );

        return $alerta;
    }

    /**
     * Resumo mensal completo (garantia interna e ciência do funcionário) respeitando tenant e perfil.
     *
     * @return array<string, mixed>
     */
    public static function resumoMensal(User $usuario, ?string $mes = null): array
    {
        $mesValido = is_string($mes) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) === 1
            ? $mes
            : now()->format('Y-m');

        $mesLabel = self::rotuloMes($mesValido);

        if (! SchemaCache::hasTable('field_route_alerts')) {
            return [
                'mes' => $mesValido,
                'mes_label' => $mesLabel,
                'meses_disponiveis' => [['valor' => $mesValido, 'rotulo' => $mesLabel]],
                'total' => 0,
                'pendentes' => 0,
                'justificados' => 0,
                'taxa_resposta' => 0,
                'registros' => [],
            ];
        }

        $baseQuery = FieldRouteAlert::query()->where('company_id', $usuario->company_id);

        if ($usuario->technician !== null) {
            $baseQuery->where('technician_id', $usuario->technician->id);
        } elseif ($usuario->client_id !== null) {
            $baseQuery->whereHas('serviceOrder', fn (Builder $q) => $q->where('client_id', $usuario->client_id));
        }

        $mesesBanco = (clone $baseQuery)
            ->select('reference_month')
            ->distinct()
            ->orderByDesc('reference_month')
            ->limit(12)
            ->pluck('reference_month')
            ->all();

        $meses = collect(array_merge([$mesValido, now()->format('Y-m')], $mesesBanco))
            ->filter(static fn (mixed $m): bool => is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) === 1)
            ->unique()
            ->sortDesc()
            ->values()
            ->map(static fn (string $m): array => ['valor' => $m, 'rotulo' => self::rotuloMes($m)])
            ->all();

        $alertas = (clone $baseQuery)
            ->with(['technician:id,name,phone,avatar_data', 'serviceOrder:id,number'])
            ->where('reference_month', $mesValido)
            ->orderByDesc('triggered_at')
            ->limit(200)
            ->get();

        $total = $alertas->count();
        $pendentes = $alertas->where('status', FieldRouteAlert::STATUS_PENDING)->count();
        $justificados = $alertas->where('status', FieldRouteAlert::STATUS_JUSTIFIED)->count();
        $taxa = $total > 0 ? (int) round(($justificados / $total) * 100) : 100;

        return [
            'mes' => $mesValido,
            'mes_label' => $mesLabel,
            'meses_disponiveis' => $meses,
            'total' => $total,
            'pendentes' => $pendentes,
            'justificados' => $justificados,
            'taxa_resposta' => $taxa,
            'registros' => $alertas->map(static fn (FieldRouteAlert $a): array => $a->toPayload())->values()->all(),
        ];
    }

    /**
     * @return array{ordem_id: ?int, numero: ?string, latitude: float, longitude: float}|null
     */
    private static function alvoRotaAtiva(
        Technician $tecnico,
        ?int $serviceOrderId,
        float $latAtual,
        float $lngAtual,
    ): ?array {
        // 1) Se o celular informou a ordem em deslocamento com coordenadas, usa ela.
        if ($serviceOrderId !== null) {
            $ordem = ServiceOrder::query()
                ->where('company_id', $tecnico->company_id)
                ->whereKey($serviceOrderId)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->first(['id', 'number', 'latitude', 'longitude']);

            if ($ordem !== null) {
                return [
                    'ordem_id' => $ordem->id,
                    'numero' => $ordem->number,
                    'latitude' => (float) $ordem->latitude,
                    'longitude' => (float) $ordem->longitude,
                ];
            }
        }

        // 2) Primeira parada sequencial ainda não comprovada com coordenadas válidas.
        $paradas = RouteSequenceValidator::paradasDaRota($tecnico);
        foreach ($paradas as $parada) {
            if (empty($parada['evidencia_id']) && $parada['latitude'] !== null && $parada['longitude'] !== null) {
                return [
                    'ordem_id' => (int) $parada['ordem_id'],
                    'numero' => (string) $parada['numero'],
                    'latitude' => (float) $parada['latitude'],
                    'longitude' => (float) $parada['longitude'],
                ];
            }
        }

        // 3) Fallback: ordem aberta/em andamento mais próxima com coordenadas.
        $ordens = ServiceOrder::query()
            ->where('company_id', $tecnico->company_id)
            ->where('technician_id', $tecnico->id)
            ->whereIn('status', ['open', 'in_progress', 'on_hold'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->limit(15)
            ->get(['id', 'number', 'latitude', 'longitude']);

        $maisProxima = null;
        $menorDistancia = null;

        foreach ($ordens as $ordem) {
            $d = Distancia::metros($latAtual, $lngAtual, (float) $ordem->latitude, (float) $ordem->longitude);
            if ($d !== null && ($menorDistancia === null || $d < $menorDistancia)) {
                $menorDistancia = $d;
                $maisProxima = [
                    'ordem_id' => $ordem->id,
                    'numero' => $ordem->number,
                    'latitude' => (float) $ordem->latitude,
                    'longitude' => (float) $ordem->longitude,
                ];
            }
        }

        return $maisProxima;
    }

    private static function gerarProtocolo(int $companyId, string $mesReferencia): string
    {
        $prefixo = 'MON-'.str_replace('-', '', $mesReferencia).'-';
        $ultimo = FieldRouteAlert::query()
            ->anyCompany()
            ->where('company_id', $companyId)
            ->where('reference_month', $mesReferencia)
            ->where('protocol', 'like', $prefixo.'%')
            ->orderByDesc('protocol')
            ->lockForUpdate()
            ->value('protocol');

        $seq = 1;
        if (is_string($ultimo) && str_starts_with($ultimo, $prefixo)) {
            $seq = ((int) substr($ultimo, strlen($prefixo))) + 1;
        }

        return $prefixo.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private static function notificarDisparo(FieldRouteAlert $alerta, Technician $tecnico, ?string $ordemNumero): void
    {
        if (! SchemaCache::hasTable('notifications')) {
            return;
        }

        $destinos = User::query()
            ->where('company_id', $alerta->company_id)
            ->whereNull('deleted_at')
            ->where(function (Builder $q) use ($tecnico): void {
                $q->whereHas('roles', fn (Builder $r) => $r->whereIn('slug', ['administrator', 'supervisor']));
                if ($tecnico->user_id !== null) {
                    $q->orWhere('id', $tecnico->user_id);
                }
            })
            ->pluck('id')
            ->unique()
            ->values();

        if ($destinos->isEmpty()) {
            return;
        }

        $agora = now();
        $titulo = sprintf(
            'Alerta de rota e bateria (%d%%) · %s [%s]',
            $alerta->battery_level,
            $tecnico->name,
            $alerta->protocol,
        );
        $meta = json_encode([
            'alert_id' => $alerta->id,
            'protocol' => $alerta->protocol,
            'technician_id' => $tecnico->id,
            'service_order_id' => $alerta->service_order_id,
            'order_number' => $ordemNumero,
            'battery_level' => $alerta->battery_level,
            'distance_meters' => round((float) $alerta->distance_meters, 1),
        ], JSON_UNESCAPED_UNICODE);

        $rows = [];
        foreach ($destinos as $userId) {
            $rows[] = [
                'company_id' => $alerta->company_id,
                'user_id' => $userId,
                'type' => 'route_battery_alert',
                'title' => $titulo,
                'body' => $alerta->custom_message,
                'link' => $userId === $tecnico->user_id
                    ? route('field.app').'#monitoramento-mensal'
                    : route('gps.index').'#garantia-mensal',
                'data' => $meta,
                'created_at' => $agora,
                'updated_at' => $agora,
            ];
        }

        Notification::query()->insert($rows);
        NotificationBadge::invalidate();
    }

    private static function rotuloMes(string $ym): string
    {
        $meses = [
            '01' => 'Janeiro',
            '02' => 'Fevereiro',
            '03' => 'Março',
            '04' => 'Abril',
            '05' => 'Maio',
            '06' => 'Junho',
            '07' => 'Julho',
            '08' => 'Agosto',
            '09' => 'Setembro',
            '10' => 'Outubro',
            '11' => 'Novembro',
            '12' => 'Dezembro',
        ];

        $partes = explode('-', $ym);
        if (count($partes) !== 2) {
            return $ym;
        }

        try {
            Carbon::createFromFormat('Y-m', $ym);
        } catch (\Throwable) {
            return $ym;
        }

        return ($meses[$partes[1]] ?? $partes[1]).'/'.$partes[0];
    }
}
