<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro auditável e mensal de aviso enviado ao funcionário externo quando ele
 * se encontra fora da rota e com bateria crítica (≤ 30% por padrão).
 */
class FieldRouteAlert extends Model
{
    use Auditable, BelongsToCompany;

    protected $table = 'field_route_alerts';

    public const TYPE_ROUTE_BATTERY = 'route_deviation_low_battery';

    public const STATUS_PENDING = 'pending';

    public const STATUS_JUSTIFIED = 'justified';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Aguardando justificativa',
        self::STATUS_JUSTIFIED => 'Justificado',
    ];

    /** @var array<string, string> */
    public const SOUND_PROFILES = [
        'sirene' => 'Sirene de atenção (alternada)',
        'radar' => 'Pulso de radar (bipes agudos)',
        'chime' => 'Toque corporativo (acorde)',
        'vibracao' => 'Somente vibração silenciosa',
    ];

    /** @var array<string, string> */
    public const CHANNEL_LABELS = [
        'modal' => 'Modal',
        'sound' => 'Som',
        'vibration' => 'Vibração',
        'custom_tone' => 'Toque personalizado',
        'notification' => 'Notificação',
    ];

    protected $fillable = [
        'company_id',
        'technician_id',
        'service_order_id',
        'protocol',
        'reference_month',
        'alert_type',
        'status',
        'battery_level',
        'battery_threshold',
        'distance_meters',
        'route_tolerance_meters',
        'latitude',
        'longitude',
        'device_model',
        'custom_message',
        'sound_profile',
        'alert_channels',
        'justification',
        'charger_confirmed',
        'triggered_at',
        'modal_displayed_at',
        'responded_at',
        'response_latitude',
        'response_longitude',
        'response_battery_level',
    ];

    protected function casts(): array
    {
        return [
            'battery_level' => 'integer',
            'battery_threshold' => 'integer',
            'distance_meters' => 'float',
            'route_tolerance_meters' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'alert_channels' => 'array',
            'charger_confirmed' => 'boolean',
            'triggered_at' => 'datetime',
            'modal_displayed_at' => 'datetime',
            'responded_at' => 'datetime',
            'response_latitude' => 'float',
            'response_longitude' => 'float',
            'response_battery_level' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function soundProfileLabel(): string
    {
        return self::SOUND_PROFILES[$this->sound_profile] ?? $this->sound_profile;
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        $telefoneDigitos = preg_replace('/\D+/', '', (string) ($this->technician?->phone ?? '')) ?: '';
        $channels = is_array($this->alert_channels) ? array_values(array_unique($this->alert_channels)) : [];

        return [
            'id' => $this->id,
            'protocol' => $this->protocol,
            'reference_month' => $this->reference_month,
            'alert_type' => $this->alert_type,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'technician_id' => $this->technician_id,
            'technician_name' => $this->technician?->name ?? 'Colaborador',
            'technician_phone' => $this->technician?->phone,
            'technician_phone_digits' => $telefoneDigitos,
            'technician_avatar' => $this->technician?->avatar_data ?? null,
            'service_order_id' => $this->service_order_id,
            'order_number' => $this->serviceOrder?->number,
            'battery_level' => $this->battery_level,
            'battery_threshold' => $this->battery_threshold,
            'distance_meters' => round((float) $this->distance_meters, 1),
            'route_tolerance_meters' => $this->route_tolerance_meters,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'device_model' => $this->device_model,
            'custom_message' => $this->custom_message,
            'sound_profile' => $this->sound_profile,
            'sound_profile_label' => $this->soundProfileLabel(),
            'alert_channels' => $channels,
            'alert_channel_labels' => array_map(
                static fn (string $c): string => self::CHANNEL_LABELS[$c] ?? $c,
                $channels,
            ),
            'justification' => $this->justification,
            'charger_confirmed' => (bool) $this->charger_confirmed,
            'triggered_at' => $this->triggered_at?->toIso8601String(),
            'modal_displayed_at' => $this->modal_displayed_at?->toIso8601String(),
            'responded_at' => $this->responded_at?->toIso8601String(),
            'response_latitude' => $this->response_latitude,
            'response_longitude' => $this->response_longitude,
            'response_battery_level' => $this->response_battery_level,
        ];
    }
}
