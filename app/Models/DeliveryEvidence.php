<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comprovação fotográfica obrigatória de entrega vinculada diretamente ao perfil
 * do técnico e da ordem de serviço (sem armazenamento na galeria do celular).
 */
class DeliveryEvidence extends Model
{
    use Auditable, BelongsToCompany;

    protected $table = 'delivery_evidences';

    public const ROLE_EMPLOYEE = 'employee';

    public const ROLE_OWNER = 'owner';

    /** @var array<string, string> */
    public const ROLE_LABELS = [
        self::ROLE_EMPLOYEE => 'Funcionário da empresa recebedora',
        self::ROLE_OWNER => 'Proprietário',
    ];

    protected $fillable = [
        'company_id',
        'technician_id',
        'service_order_id',
        'receiver_name',
        'receiver_role',
        'facade_photo_data',
        'product_photo_data',
        'latitude',
        'longitude',
        'address_snapshot',
        'distance_meters',
        'geofence_radius_meters',
        'battery_level',
        'device_model',
        'captured_at',
        'server_recorded_at',
        'synced_from_offline',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'distance_meters' => 'float',
            'geofence_radius_meters' => 'integer',
            'battery_level' => 'integer',
            'captured_at' => 'datetime',
            'server_recorded_at' => 'datetime',
            'synced_from_offline' => 'boolean',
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

    public function receiverRoleLabel(): string
    {
        return self::ROLE_LABELS[$this->receiver_role] ?? $this->receiver_role;
    }
}
