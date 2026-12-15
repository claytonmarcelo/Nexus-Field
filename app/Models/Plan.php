<?php

namespace App\Models;

use App\Support\PlanCatalog;
use App\Support\UserContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Plan extends Model
{
    protected $fillable = [
        'name', 'slug', 'description', 'max_users', 'max_technicians', 'max_clients',
        'max_service_orders_per_month', 'price_monthly', 'stars', 'icon', 'accent_tone',
        'sort_order', 'features', 'is_active',
    ];

    protected static function booted(): void
    {
        static::saved(static function (): void {
            Cache::forget(PlanCatalog::CACHE_KEY);
            Cache::forget('plans:public:v1');
            UserContext::invalidate();
        });
        static::deleted(static function (): void {
            Cache::forget(PlanCatalog::CACHE_KEY);
            Cache::forget('plans:public:v1');
            UserContext::invalidate();
        });
    }

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'is_active' => 'boolean',
            'price_monthly' => 'decimal:2',
            'stars' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function hasFeature(string $feature): bool
    {
        $features = $this->features;

        if (is_string($features)) {
            $decoded = json_decode($features, true);
            $features = is_array($decoded) ? $decoded : null;
        }

        // Plano legado da instalação raiz ou plano de fixture sem lista explícita.
        if ($this->slug === 'operacao' || ! is_array($features)) {
            return true;
        }

        if (in_array('*', $features, true)) {
            return true;
        }

        return in_array($feature, $features, true);
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }
}
