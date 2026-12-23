<?php

namespace App\Support;

use App\Models\CompanySetting;
use Illuminate\Support\Facades\Cache;

/**
 * Catálogo das 12 animações oficiais do Preloader do NEXUS-FIELD e persistência
 * otimizada em 1 único upsert na tabela `company_settings` (com cache curto).
 */
final class PreloaderCatalog
{
    public const CACHE_KEY = 'cms:preloader:config:v2';

    public const KEY_VARIANT = 'cms_preloader_variant';

    public const KEY_LABEL = 'cms_preloader_label';

    public const KEY_SHOW_BRAND = 'cms_preloader_show_brand';

    public const KEY_ENABLED = 'cms_preloader_enabled';

    public const KEY_SPEED = 'cms_preloader_speed';

    public const DEFAULTS = ['variant' => 'orbital-gold', 'label' => 'Carregando ambiente operacional…', 'show_brand' => true, 'enabled' => true, 'speed' => 100];

    /** @var array<string, array{nome: string, tag: string, descricao: string}> */
    public const VARIANTES = [
        'orbital-gold' => [
            'nome' => 'Órbita Esmeralda',
            'tag' => 'CLÁSSICO OPERACIONAL',
            'descricao' => 'Anel orbital contínuo girando ao redor da marca oficial.',
        ],
        'hex-pulse' => [
            'nome' => 'Pulso Hexagonal',
            'tag' => 'TELEMETRIA VIVA',
            'descricao' => 'Moldura geométrica pulsante de alta precisão.',
        ],
        'gold-bars' => [
            'nome' => 'Barras de Sinal',
            'tag' => 'RITMO DE CAMPO',
            'descricao' => 'Equalizador ritmado inspirado em telemetria de campo.',
        ],
        'prism-orbit' => [
            'nome' => 'Órbita Prisma',
            'tag' => 'ÓRBITA DUPLA',
            'descricao' => 'Dois arcos contrarrotativos com aceleração suave.',
        ],
        'shimmer-bar' => [
            'nome' => 'Barra Luminosa',
            'tag' => 'MINIMALISTA EXECUTIVO',
            'descricao' => 'Faixa de progresso contínua sob a marca transparente.',
        ],
        'morph-rings' => [
            'nome' => 'Anéis Dinâmicos',
            'tag' => 'ENGENHARIA ATIVA',
            'descricao' => 'Anéis concêntricos alternados com respiração orgânica.',
        ],
        'coin-flip' => [
            'nome' => 'Giro 3D da Marca',
            'tag' => 'EMBLEMA ESPACIAL',
            'descricao' => 'Rotação tridimensional suave do emblema NEXUS-FIELD.',
        ],
        'radar-sweep' => [
            'nome' => 'Varredura Radar GPS',
            'tag' => 'ESCUDO GPS 360°',
            'descricao' => 'Radar de rastreamento em tempo real para equipes externas.',
        ],
        'halo-breath' => [
            'nome' => 'Halo Respirante',
            'tag' => 'PRESENÇA ELEVADA',
            'descricao' => 'Brilho sutil de foco ao redor da marca sem distrações.',
        ],
        'gps-beacon' => [
            'nome' => 'Farol Satélite',
            'tag' => 'SINAL DE CAMPO',
            'descricao' => 'Ondas concêntricas de satélite irradiando da marca oficial.',
        ],
        'circuit-pulse' => [
            'nome' => 'Pulso de Circuito',
            'tag' => 'MATRIZ OPERACIONAL',
            'descricao' => 'Moldura octogonal técnica com varredura energética esmeralda.',
        ],
        'dual-helix' => [
            'nome' => 'Órbita Dupla 3D',
            'tag' => 'PRECISÃO CONTÍNUA',
            'descricao' => 'Dois anéis inclinados em rotação sincronizada ao redor da marca.',
        ],
    ];

    private static array $memo = [];

    public static function resolveCompanyId(?int $companyId = null): ?int
    {
        return $companyId ?? SiteContent::ownerCompanyId() ?? TenantContext::id() ?? auth()->user()?->company_id;
    }

    /** @return array{variant: string, label: string, show_brand: bool, enabled: bool, speed: int} */
    public static function current(?int $companyId = null, bool $fresh = false): array
    {
        $id = self::resolveCompanyId($companyId);
        $memoKey = $id ?? -1;

        if (! $fresh && isset(self::$memo[$memoKey])) {
            return self::$memo[$memoKey];
        }

        if ($id === null) {
            return self::$memo[$memoKey] = self::DEFAULTS;
        }

        $loader = static function () use ($id): array {
            $defaults = self::DEFAULTS;
            $chaves = [self::KEY_VARIANT, self::KEY_LABEL, self::KEY_SHOW_BRAND, self::KEY_ENABLED, self::KEY_SPEED];
            $rows = CompanySetting::query()
                ->anyCompany()
                ->where('company_id', $id)
                ->whereIn('key', $chaves)
                ->pluck('value', 'key')
                ->all();

            // Suporta tanto o formato ['value' => x] (array cast) quanto string crua legada.
            $valores = [];
            foreach ($rows as $chave => $raw) {
                $valores[$chave] = is_array($raw) ? ($raw['value'] ?? null) : $raw;
            }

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
        };

        try {
            if ($fresh || app()->runningUnitTests()) {
                return self::$memo[$memoKey] = $loader();
            }

            return self::$memo[$memoKey] = Cache::remember(self::CACHE_KEY.':'.$id, 60, $loader);
        } catch (\Throwable) {
            return self::$memo[$memoKey] = self::DEFAULTS;
        }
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

        $agora = now();
        $rows = [];
        foreach ($pares as $chave => $valor) {
            $rows[] = [
                'company_id' => $companyId,
                'key' => $chave,
                'value' => json_encode(['value' => $valor], JSON_UNESCAPED_UNICODE),
                'created_at' => $agora,
                'updated_at' => $agora,
            ];
        }

        // 1 único round-trip no TiDB/MySQL em vez de 10 queries separadas.
        CompanySetting::query()->anyCompany()->upsert($rows, ['company_id', 'key'], ['value', 'updated_at']);
        CompanySetting::flushCompanyCache($companyId);
        self::forgetCache($companyId);
    }

    public static function restore(int $companyId): void
    {
        $id = self::resolveCompanyId($companyId) ?? $companyId;
        CompanySetting::query()->anyCompany()->where('company_id', $id)
            ->whereIn('key', [self::KEY_VARIANT, self::KEY_LABEL, self::KEY_SHOW_BRAND, self::KEY_ENABLED, self::KEY_SPEED])
            ->delete();
        CompanySetting::flushCompanyCache($id);
        self::forgetCache($id);
    }

    private static function forgetCache(int $companyId): void
    {
        self::$memo = [];
        Cache::forget(self::CACHE_KEY.':'.$companyId);
        Cache::forget(self::CACHE_KEY.':global');
        $owner = SiteContent::ownerCompanyId();
        if ($owner !== null) {
            Cache::forget(self::CACHE_KEY.':'.$owner);
        }
        $tenant = TenantContext::id();
        if ($tenant !== null) {
            Cache::forget(self::CACHE_KEY.':'.$tenant);
        }
    }
}
