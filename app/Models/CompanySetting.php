<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class CompanySetting extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'key', 'value'];

    /** @var array<int, array<string, mixed>> */
    private static array $memo = [];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public static function valueFor(string $key, mixed $default = null, ?int $companyId = null): mixed
    {
        $companyId ??= TenantContext::id();

        if ($companyId === null) {
            return $default;
        }

        if (app()->runningUnitTests()) {
            $row = static::query()->anyCompany()
                ->where('company_id', $companyId)
                ->where('key', $key)
                ->first();

            return $row?->value['value'] ?? $default;
        }

        $mapa = self::mapForCompany($companyId);

        return array_key_exists($key, $mapa) ? $mapa[$key] : $default;
    }

    /** @return array<string, mixed> */
    public static function mapForCompany(int $companyId): array
    {
        if (isset(self::$memo[$companyId])) {
            return self::$memo[$companyId];
        }

        return self::$memo[$companyId] = Cache::remember(
            self::cacheKey($companyId),
            60,
            static function () use ($companyId): array {
                $rows = static::query()->anyCompany()
                    ->where('company_id', $companyId)
                    ->pluck('value', 'key')
                    ->all();

                $out = [];
                foreach ($rows as $k => $raw) {
                    $out[$k] = is_array($raw) ? ($raw['value'] ?? null) : $raw;
                }

                return $out;
            },
        );
    }

    public static function put(string $key, mixed $value): void
    {
        $companyId = TenantContext::id();
        static::query()->updateOrCreate(
            ['company_id' => $companyId, 'key' => $key],
            ['value' => ['value' => $value]],
        );
        self::flushCompanyCache($companyId);
    }

    public static function flushCompanyCache(?int $companyId): void
    {
        if ($companyId === null) {
            self::$memo = [];

            return;
        }
        unset(self::$memo[$companyId]);
        Cache::forget(self::cacheKey($companyId));
    }

    private static function cacheKey(int $companyId): string
    {
        return 'company_settings:map:v1:'.$companyId;
    }
}
