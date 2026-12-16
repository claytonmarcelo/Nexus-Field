<?php

namespace App\Support;

use App\Models\CompanySetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo das 9 animações oficiais do Preloader do NEXUS-FIELD e persistência
 * da configuração do CMS diretamente na tabela `company_settings` (com cache curto).
 */
final class PreloaderCatalog
{
    public const CACHE_KEY = 'cms:preloader:config:v1';

    public const KEY_VARIANT = 'cms_preloader_variant';

    public const KEY_LABEL = 'cms_preloader_label';

    public const KEY_SHOW_BRAND = 'cms_preloader_show_brand';

    public const KEY_ENABLED = 'cms_preloader_enabled';

    public const KEY_SPEED = 'cms_preloader_speed';

    public const DEFAULTS = ['variant'=>'orbital-gold','label'=>'Carregando ambiente operacional…','show_brand'=>true,'enabled'=>true,'speed'=>100];

    /** @var array<string, array{nome: string, descricao: string}> */
    public const VARIANTES = [
        'orbital-gold' => [
            'nome' => 'Órbita Esmeralda',
            'descricao' => 'Anel orbital contínuo girando ao redor da marca oficial.',
        ],
        'hex-pulse' => [
            'nome' => 'Pulso Hexagonal',
            'descricao' => 'Moldura geométrica pulsante de alta precisão.',
        ],
        'gold-bars' => [
            'nome' => 'Barras de Sinal',
            'descricao' => 'Equalizador ritmado inspirado em telemetria de campo.',
        ],
        'prism-orbit' => [
            'nome' => 'Órbita Prisma',
            'descricao' => 'Dois arcos contrarrotativos com aceleração suave.',
        ],
        'shimmer-bar' => [
            'nome' => 'Barra Luminosa',
            'descricao' => 'Faixa de progresso contínua sob a marca transparente.',
        ],
        'morph-rings' => [
            'nome' => 'Anéis Dinâmicos',
            'descricao' => 'Anéis concêntricos alternados com respiração orgânica.',
        ],
        'coin-flip' => [
            'nome' => 'Giro 3D da Marca',
            'descricao' => 'Rotação tridimensional suave do emblema NEXUS-FIELD.',
        ],
        'radar-sweep' => [
            'nome' => 'Varredura Radar GPS',
            'descricao' => 'Radar de rastreamento em tempo real para equipes externas.',
        ],
        'halo-breath' => [
            'nome' => 'Halo Respirante',
            'descricao' => 'Brilho sutil de foco ao redor da marca sem distrações.',
        ],
    ];

    /** @return array{variant: string, label: string, show_brand: bool, enabled: bool, speed: int} */
    public static function current(?int $companyId = null): array
    {
        $id = $companyId ?? SiteContent::ownerCompanyId() ?? TenantContext::id();
        $cacheKey = self::CACHE_KEY.':'.($id ?? 'global');

        return Cache::remember($cacheKey, 120, static function () use ($id): array {
            $defaults = self::DEFAULTS;

            if ($id === null) {
                return $defaults;
            }

            $chaves = [self::KEY_VARIANT, self::KEY_LABEL, self::KEY_SHOW_BRAND, self::KEY_ENABLED, self::KEY_SPEED];
            $valores = CompanySetting::query()
                ->anyCompany()
                ->where('company_id', $id)
                ->whereIn('key', $chaves)
                ->pluck('value', 'key')
                ->all();

            $variant = (string) ($valores[self::KEY_VARIANT] ?? $defaults['variant']);
            if (! array_key_exists($variant, self::VARIANTES)) {
                $variant = $defaults['variant'];
            }

            return [
                'variant' => $variant,
                'label' => trim((string) ($valores[self::KEY_LABEL] ?? '')) !== '' ? trim((string) $valores[self::KEY_LABEL]) : $defaults['label'],
                'show_brand' => isset($valores[self::KEY_SHOW_BRAND])
                    ? filter_var($valores[self::KEY_SHOW_BRAND], FILTER_VALIDATE_BOOLEAN)
                    : $defaults['show_brand'],
                'enabled' => isset($valores[self::KEY_ENABLED])
                    ? filter_var($valores[self::KEY_ENABLED], FILTER_VALIDATE_BOOLEAN)
                    : $defaults['enabled'],
                'speed' => max(25, min(200, (int) ($valores[self::KEY_SPEED] ?? $defaults['speed']))),
            ];
        });
    }

    public static function save(int $companyId, string $variant, string $label, bool $showBrand, bool $enabled, int $speed = 100): void
    {
        $pares = [
            self::KEY_VARIANT => array_key_exists($variant, self::VARIANTES) ? $variant : 'orbital-gold',
            self::KEY_LABEL => trim($label) !== '' ? trim($label) : 'Carregando ambiente operacional…',
            self::KEY_SHOW_BRAND => $showBrand ? '1' : '0',
            self::KEY_ENABLED => $enabled ? '1' : '0',
            self::KEY_SPEED => (string) max(25, min(200, $speed)),
        ];

        DB::transaction(static function () use ($companyId, $pares): void {
            foreach ($pares as $chave => $valor) {
                CompanySetting::query()->anyCompany()->updateOrCreate(
                    ['company_id' => $companyId, 'key' => $chave],
                    ['value' => $valor],
                );
            }
        });

        self::forgetCache($companyId);
    }

    public static function restore(int $companyId): void
    {
        CompanySetting::query()->anyCompany()->where('company_id', $companyId)
            ->whereIn('key', [self::KEY_VARIANT, self::KEY_LABEL, self::KEY_SHOW_BRAND, self::KEY_ENABLED, self::KEY_SPEED])
            ->delete();
        self::forgetCache($companyId);
    }

    private static function forgetCache(int $companyId): void
    {
        Cache::forget(self::CACHE_KEY.':'.$companyId);
        Cache::forget(self::CACHE_KEY.':global');
        $owner = SiteContent::ownerCompanyId();
        if ($owner !== null) { Cache::forget(self::CACHE_KEY.':'.$owner); }
        $tenant = TenantContext::id();
        if ($tenant !== null) { Cache::forget(self::CACHE_KEY.':'.$tenant); }
    }
}
