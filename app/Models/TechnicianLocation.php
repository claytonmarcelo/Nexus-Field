<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ponto de percurso GPS registrado pelo aplicativo de campo do técnico.
 * Permite à empresa acompanhar a posição ao vivo e todo o trajeto percorrido
 * até o local de atendimento.
 */
class TechnicianLocation extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'technician_id',
        'service_order_id',
        'latitude',
        'longitude',
        'accuracy',
        'speed',
        'battery_level',
        'battery_charging',
        'event_status',
        'device_model',
        'is_offline_sync',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy' => 'integer',
            'speed' => 'float',
            'battery_level' => 'integer',
            'battery_charging' => 'boolean',
            'is_offline_sync' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }
}
