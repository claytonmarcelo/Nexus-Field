<?php

namespace App\Services\Field;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Serviço server-side de geocodificação real para todo o Brasil (com foco em
 * ruas, avenidas, travessas, vielas, becos, corredores, escadarias, bairros,
 * sub-bairros, comunidades e CEPs).
 *
 * Opera somente contra hosts HTTPS oficiais em allowlist fixa (anti-SSRF),
 * com timeout curto, cache e fallback automático entre provedores reais.
 * Nunca inventa endereços fictícios quando os provedores estão indisponíveis.
 */
final class BrazilGeocodingService
{
    private const USER_AGENT = 'NexusField-GPS/1.0 (+https://nexus-field-dun.vercel.app)';

    private const TIMEOUT_SECONDS = 6;

    /** @var array<string, string> */
    private const ESTADOS_UF = [
        'acre' => 'AC',
        'alagoas' => 'AL',
        'amapá' => 'AP',
        'amapa' => 'AP',
        'amazonas' => 'AM',
        'bahia' => 'BA',
        'ceará' => 'CE',
        'ceara' => 'CE',
        'distrito federal' => 'DF',
        'espírito santo' => 'ES',
        'espirito santo' => 'ES',
        'goiás' => 'GO',
        'goias' => 'GO',
        'maranhão' => 'MA',
        'maranhao' => 'MA',
        'mato grosso' => 'MT',
        'mato grosso do sul' => 'MS',
        'minas gerais' => 'MG',
        'pará' => 'PA',
        'para' => 'PA',
        'paraíba' => 'PB',
        'paraiba' => 'PB',
        'paraná' => 'PR',
        'parana' => 'PR',
        'pernambuco' => 'PE',
        'piauí' => 'PI',
        'piaui' => 'PI',
        'rio de janeiro' => 'RJ',
        'rio grande do norte' => 'RN',
        'rio grande do sul' => 'RS',
        'rondônia' => 'RO',
        'rondonia' => 'RO',
        'roraima' => 'RR',
        'santa catarina' => 'SC',
        'são paulo' => 'SP',
        'sao paulo' => 'SP',
        'sergipe' => 'SE',
        'tocantins' => 'TO',
    ];

    /**
     * Busca real de endereços, ruas, vielas, becos, corredores, comunidades, bairros e CEPs no Brasil.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $query, ?float $latBias = null, ?float $lngBias = null, int $limit = 8): array
    {
        $consulta = trim($query);
        if (mb_strlen($consulta) < 2) {
            return [];
        }

        $limite = max(1, min(12, $limit));
        $biasKey = ($latBias !== null && $lngBias !== null)
            ? round($latBias, 2).','.round($lngBias, 2)
            : 'br';
        $cacheKey = 'geo:search:v1:'.md5(mb_strtolower($consulta).'|'.$biasKey.'|'.$limite);

        return Cache::remember($cacheKey, now()->addHours(6), function () use ($consulta, $latBias, $lngBias, $limite): array {
            $termoBusca = $consulta;
            $viaCepDados = null;
            $fonteCep = false;

            // Se for CEP brasileiro (ex.: 22451-263 ou 22451263), resolve primeiro no ViaCEP.
            if (preg_match('/^\d{5}-?\d{3}$/', $consulta) === 1) {
                $cepLimpo = str_replace('-', '', $consulta);
                $viaCepDados = $this->lookupViaCep($cepLimpo);
                if ($viaCepDados !== null) {
                    $partes = array_filter([
                        $viaCepDados['logradouro'] ?? '',
                        $viaCepDados['bairro'] ?? '',
                        $viaCepDados['localidade'] ?? '',
                        $viaCepDados['uf'] ?? '',
                        'Brasil',
                    ], static fn ($v) => trim((string) $v) !== '');
                    if ($partes !== []) {
                        $termoBusca = implode(', ', $partes);
                        $fonteCep = true;
                    }
                }
            }

            $resultados = $this->searchNominatim($termoBusca, $latBias, $lngBias, $limite);
            if ($resultados !== []) {
                if ($fonteCep && $viaCepDados !== null) {
                    return array_map(
                        fn (array $item): array => $this->enrichWithViaCep($item, $viaCepDados),
                        $resultados,
                    );
                }

                return $resultados;
            }

            $fallback = $this->searchPhoton($termoBusca, $latBias, $lngBias, $limite);
            if ($fallback !== [] && $fonteCep && $viaCepDados !== null) {
                return array_map(
                    fn (array $item): array => $this->enrichWithViaCep($item, $viaCepDados),
                    $fallback,
                );
            }

            return $fallback;
        });
    }

    /**
     * Geocodificação reversa em tempo real (zoom 18: número, rua, viela, beco, sub-bairro/comunidade).
     *
     * @return array<string, mixed>
     */
    public function reverse(float $lat, float $lng): array
    {
        $latFix = round($lat, 6);
        $lngFix = round($lng, 6);
        $cacheKey = 'geo:reverse:v1:'.round($lat, 5).','.round($lng, 5);

        return Cache::remember($cacheKey, now()->addHours(24), function () use ($latFix, $lngFix): array {
            $nom = $this->reverseNominatim($latFix, $lngFix);
            if ($nom !== null) {
                return $nom;
            }

            $ph = $this->reversePhoton($latFix, $lngFix);
            if ($ph !== null) {
                return $ph;
            }

            return [
                'disponivel' => false,
                'logradouro' => null,
                'tipo_via' => 'Coordenada GPS',
                'numero' => null,
                'sub_bairro' => null,
                'bairro' => null,
                'cidade' => null,
                'estado' => null,
                'uf' => null,
                'cep' => null,
                'endereco_completo' => sprintf('%.6f, %.6f', $latFix, $lngFix),
                'lat' => $latFix,
                'lng' => $lngFix,
                'fonte' => 'GPS direto (provedor indisponível)',
                'google_maps_url' => $this->googleMapsUrl($latFix, $lngFix),
                'street_view_url' => $this->streetViewUrl($latFix, $lngFix),
            ];
        });
    }

    /** @return array<string, string>|null */
    private function lookupViaCep(string $cepLimpo): ?array
    {
        try {
            $resp = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'application/json',
                ])
                ->get("https://viacep.com.br/ws/{$cepLimpo}/json/");

            if (! $resp->successful()) {
                return null;
            }

            $data = $resp->json();
            if (! is_array($data) || ! empty($data['erro'])) {
                return null;
            }

            return [
                'cep' => (string) ($data['cep'] ?? $cepLimpo),
                'logradouro' => trim((string) ($data['logradouro'] ?? '')),
                'bairro' => trim((string) ($data['bairro'] ?? '')),
                'localidade' => trim((string) ($data['localidade'] ?? '')),
                'uf' => mb_strtoupper(trim((string) ($data['uf'] ?? ''))),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return list<array<string, mixed>> */
    private function searchNominatim(string $query, ?float $latBias, ?float $lngBias, int $limit): array
    {
        $params = [
            'q' => $query,
            'format' => 'jsonv2',
            'addressdetails' => 1,
            'namedetails' => 1,
            'extratags' => 1,
            'countrycodes' => 'br',
            'accept-language' => 'pt-BR',
            'limit' => $limit,
            'bounded' => 0,
        ];

        if ($latBias !== null && $lngBias !== null) {
            $dLng = 0.65;
            $dLat = 0.45;
            $params['viewbox'] = sprintf(
                '%.5f,%.5f,%.5f,%.5f',
                max(-180, $lngBias - $dLng),
                min(90, $latBias + $dLat),
                min(180, $lngBias + $dLng),
                max(-90, $latBias - $dLat),
            );
        }

        try {
            $resp = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'application/json',
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                ])
                ->get('https://nominatim.openstreetmap.org/search', $params);

            if (! $resp->successful()) {
                return [];
            }

            $rows = $resp->json();
            if (! is_array($rows)) {
                return [];
            }

            $out = [];
            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['lat'], $row['lon'])) {
                    continue;
                }
                $out[] = $this->normalizeNominatim($row, 'OpenStreetMap Brasil');
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return list<array<string, mixed>> */
    private function searchPhoton(string $query, ?float $latBias, ?float $lngBias, int $limit): array
    {
        $params = [
            'q' => $query,
            'limit' => $limit,
            'lang' => 'default',
            'bbox' => '-74.0,-33.8,-34.7,5.3',
        ];
        if ($latBias !== null && $lngBias !== null) {
            $params['lat'] = round($latBias, 5);
            $params['lon'] = round($lngBias, 5);
        }

        try {
            $resp = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'application/json',
                ])
                ->get('https://photon.komoot.io/api', $params);

            if (! $resp->successful()) {
                return [];
            }

            $features = $resp->json('features');
            if (! is_array($features)) {
                return [];
            }

            $out = [];
            foreach ($features as $feature) {
                if (! is_array($feature)) {
                    continue;
                }
                $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
                $country = mb_strtoupper((string) ($props['countrycode'] ?? ''));
                if ($country !== '' && $country !== 'BR') {
                    continue;
                }
                $coords = $feature['geometry']['coordinates'] ?? null;
                if (! is_array($coords) || count($coords) < 2) {
                    continue;
                }
                $out[] = $this->normalizePhoton($props, (float) $coords[1], (float) $coords[0]);
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string, mixed>|null */
    private function reverseNominatim(float $lat, float $lng): ?array
    {
        try {
            $resp = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'application/json',
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                ])
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'lat' => $lat,
                    'lon' => $lng,
                    'zoom' => 18,
                    'format' => 'jsonv2',
                    'addressdetails' => 1,
                    'namedetails' => 1,
                    'extratags' => 1,
                    'accept-language' => 'pt-BR',
                ]);

            if (! $resp->successful()) {
                return null;
            }

            $row = $resp->json();
            if (! is_array($row) || ! empty($row['error'])) {
                return null;
            }

            $normalizado = $this->normalizeNominatim($row, 'OpenStreetMap Brasil');

            return [
                'disponivel' => true,
                'logradouro' => $normalizado['nome'],
                'tipo_via' => $normalizado['tipo_via'],
                'numero' => $normalizado['numero'],
                'sub_bairro' => $normalizado['sub_bairro'],
                'bairro' => $normalizado['bairro'],
                'cidade' => $normalizado['cidade'],
                'estado' => $normalizado['estado'],
                'uf' => $normalizado['uf'],
                'cep' => $normalizado['cep'],
                'endereco_completo' => $normalizado['endereco_completo'],
                'lat' => $lat,
                'lng' => $lng,
                'fonte' => $normalizado['fonte'],
                'google_maps_url' => $normalizado['google_maps_url'],
                'street_view_url' => $normalizado['street_view_url'],
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed>|null */
    private function reversePhoton(float $lat, float $lng): ?array
    {
        try {
            $resp = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'application/json',
                ])
                ->get('https://photon.komoot.io/reverse', [
                    'lat' => $lat,
                    'lon' => $lng,
                ]);

            if (! $resp->successful()) {
                return null;
            }

            $features = $resp->json('features');
            if (! is_array($features) || $features === [] || ! is_array($features[0])) {
                return null;
            }

            $props = is_array($features[0]['properties'] ?? null) ? $features[0]['properties'] : [];
            $item = $this->normalizePhoton($props, $lat, $lng);

            return [
                'disponivel' => true,
                'logradouro' => $item['nome'],
                'tipo_via' => $item['tipo_via'],
                'numero' => $item['numero'],
                'sub_bairro' => $item['sub_bairro'],
                'bairro' => $item['bairro'],
                'cidade' => $item['cidade'],
                'estado' => $item['estado'],
                'uf' => $item['uf'],
                'cep' => $item['cep'],
                'endereco_completo' => $item['endereco_completo'],
                'lat' => $lat,
                'lng' => $lng,
                'fonte' => $item['fonte'],
                'google_maps_url' => $item['google_maps_url'],
                'street_view_url' => $item['street_view_url'],
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeNominatim(array $row, string $fonte): array
    {
        $addr = is_array($row['address'] ?? null) ? $row['address'] : [];
        $category = (string) ($row['category'] ?? $row['class'] ?? '');
        $osmType = (string) ($row['type'] ?? $row['addresstype'] ?? '');

        $logradouro = $this->firstNonEmpty([
            $addr['road'] ?? null,
            $addr['pedestrian'] ?? null,
            $addr['footway'] ?? null,
            $addr['path'] ?? null,
            $addr['alley'] ?? null,
            $addr['square'] ?? null,
            $addr['amenity'] ?? null,
            $row['name'] ?? null,
        ]);

        $numero = $this->firstNonEmpty([$addr['house_number'] ?? null]);
        $subBairro = $this->firstNonEmpty([
            $addr['quarter'] ?? null,
            $addr['neighbourhood'] ?? null,
            $addr['residential'] ?? null,
            $addr['hamlet'] ?? null,
            $addr['isolated_dwelling'] ?? null,
            $addr['allotments'] ?? null,
        ]);
        $bairro = $this->firstNonEmpty([
            $addr['suburb'] ?? null,
            $addr['city_district'] ?? null,
            $addr['borough'] ?? null,
        ]);
        $cidade = $this->firstNonEmpty([
            $addr['city'] ?? null,
            $addr['town'] ?? null,
            $addr['municipality'] ?? null,
            $addr['village'] ?? null,
        ]);
        $estado = $this->firstNonEmpty([$addr['state'] ?? null]);
        $uf = $this->resolveUf($estado, $addr['ISO3166-2-lvl4'] ?? null);
        $cep = $this->firstNonEmpty([$addr['postcode'] ?? null]);

        $nomePrincipal = $logradouro ?? $subBairro ?? $bairro ?? $cidade ?? trim((string) ($row['display_name'] ?? 'Local no Brasil'));
        $tipoVia = $this->classifyWayType($nomePrincipal, $category, $osmType);

        $lat = round((float) $row['lat'], 6);
        $lng = round((float) $row['lon'], 6);

        $bbox = null;
        if (is_array($row['boundingbox'] ?? null) && count($row['boundingbox']) === 4) {
            $bbox = array_map(static fn ($v) => (float) $v, array_values($row['boundingbox']));
        }

        $display = trim((string) ($row['display_name'] ?? ''));
        if ($display === '') {
            $display = implode(', ', array_filter([$nomePrincipal, $subBairro, $bairro, $cidade, $uf, $cep]));
        }

        return [
            'nome' => $nomePrincipal,
            'tipo_via' => $tipoVia,
            'numero' => $numero,
            'sub_bairro' => $subBairro,
            'bairro' => $bairro,
            'cidade' => $cidade,
            'estado' => $estado,
            'uf' => $uf,
            'cep' => $cep,
            'endereco_completo' => $display,
            'lat' => $lat,
            'lng' => $lng,
            'boundingbox' => $bbox,
            'fonte' => $fonte,
            'google_maps_url' => $this->googleMapsUrl($lat, $lng),
            'street_view_url' => $this->streetViewUrl($lat, $lng),
        ];
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function normalizePhoton(array $props, float $lat, float $lng): array
    {
        $nome = $this->firstNonEmpty([
            $props['street'] ?? null,
            $props['name'] ?? null,
            $props['district'] ?? null,
            $props['locality'] ?? null,
            $props['city'] ?? null,
        ]) ?? 'Local no Brasil';

        $numero = $this->firstNonEmpty([$props['housenumber'] ?? null]);
        $subBairro = $this->firstNonEmpty([$props['locality'] ?? null]);
        $bairro = $this->firstNonEmpty([$props['district'] ?? null]);
        $cidade = $this->firstNonEmpty([$props['city'] ?? null, $props['county'] ?? null]);
        $estado = $this->firstNonEmpty([$props['state'] ?? null]);
        $uf = $this->resolveUf($estado, null);
        $cep = $this->firstNonEmpty([$props['postcode'] ?? null]);

        $tipoVia = $this->classifyWayType(
            $nome,
            (string) ($props['osm_key'] ?? ''),
            (string) ($props['osm_value'] ?? ($props['type'] ?? '')),
        );

        $partes = array_filter([
            $numero ? "{$nome}, {$numero}" : $nome,
            $subBairro !== $nome ? $subBairro : null,
            ($bairro !== $nome && $bairro !== $subBairro) ? $bairro : null,
            $cidade ? ($uf ? "{$cidade} - {$uf}" : $cidade) : $estado,
            $cep,
        ], static fn ($v) => is_string($v) && trim($v) !== '');

        $latFix = round($lat, 6);
        $lngFix = round($lng, 6);

        return [
            'nome' => $nome,
            'tipo_via' => $tipoVia,
            'numero' => $numero,
            'sub_bairro' => $subBairro,
            'bairro' => $bairro,
            'cidade' => $cidade,
            'estado' => $estado,
            'uf' => $uf,
            'cep' => $cep,
            'endereco_completo' => $partes !== [] ? implode(', ', $partes) : sprintf('%.6f, %.6f', $latFix, $lngFix),
            'lat' => $latFix,
            'lng' => $lngFix,
            'boundingbox' => null,
            'fonte' => 'Photon OSM Brasil',
            'google_maps_url' => $this->googleMapsUrl($latFix, $lngFix),
            'street_view_url' => $this->streetViewUrl($latFix, $lngFix),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, string>  $viaCep
     * @return array<string, mixed>
     */
    private function enrichWithViaCep(array $item, array $viaCep): array
    {
        if (! empty($viaCep['cep'])) {
            $item['cep'] = $viaCep['cep'];
        }
        if (empty($item['bairro']) && ! empty($viaCep['bairro'])) {
            $item['bairro'] = $viaCep['bairro'];
        }
        if (empty($item['cidade']) && ! empty($viaCep['localidade'])) {
            $item['cidade'] = $viaCep['localidade'];
        }
        if (empty($item['uf']) && ! empty($viaCep['uf'])) {
            $item['uf'] = $viaCep['uf'];
        }
        $item['fonte'] = 'ViaCEP + OpenStreetMap';

        return $item;
    }

    private function classifyWayType(string $name, string $category, string $osmType): string
    {
        $n = mb_strtolower(trim($name));
        $t = mb_strtolower(trim($osmType));
        $c = mb_strtolower(trim($category));

        return match (true) {
            str_starts_with($n, 'escadaria') || $t === 'steps' => 'Escadaria',
            str_starts_with($n, 'viela') || str_starts_with($n, 'passagem') || $t === 'footway' || $t === 'pedestrian' || $t === 'path' => 'Viela / Passagem',
            str_starts_with($n, 'beco') || str_starts_with($n, 'servidão') || str_starts_with($n, 'servidao') || $t === 'alley' || $t === 'service' => 'Beco / Servidão',
            str_starts_with($n, 'corredor') || str_starts_with($n, 'acesso') || $t === 'corridor' => 'Corredor / Acesso',
            str_starts_with($n, 'travessa') || str_starts_with($n, 'tv.') => 'Travessa',
            str_starts_with($n, 'avenida') || str_starts_with($n, 'av.') => 'Avenida',
            str_starts_with($n, 'estrada') || str_starts_with($n, 'rodovia') || str_starts_with($n, 'br-') || str_starts_with($n, 'rj-') || in_array($t, ['motorway', 'trunk', 'primary'], true) => 'Estrada / Rodovia',
            str_starts_with($n, 'rua') || str_starts_with($n, 'r.') || in_array($t, ['residential', 'secondary', 'tertiary', 'unclassified', 'living_street'], true) => 'Rua',
            str_starts_with($n, 'comunidade') || str_starts_with($n, 'favela') || str_starts_with($n, 'morro') || str_starts_with($n, 'complexo') || in_array($t, ['quarter', 'neighbourhood', 'hamlet', 'isolated_dwelling', 'allotments'], true) => 'Comunidade / Sub-bairro',
            in_array($t, ['suburb', 'city_district', 'borough'], true) => 'Bairro',
            in_array($t, ['city', 'town', 'municipality', 'village'], true) => 'Município',
            $c === 'highway' => 'Via / Logradouro',
            $c === 'place' => 'Localidade',
            default => 'Local',
        };
    }

    private function resolveUf(?string $state, mixed $isoCode): ?string
    {
        if (is_string($isoCode) && preg_match('/^BR-([A-Z]{2})$/i', trim($isoCode), $m) === 1) {
            return mb_strtoupper($m[1]);
        }
        if ($state === null) {
            return null;
        }
        $key = mb_strtolower(trim($state));
        if (isset(self::ESTADOS_UF[$key])) {
            return self::ESTADOS_UF[$key];
        }
        if (mb_strlen($key) === 2) {
            return mb_strtoupper($key);
        }

        return null;
    }

    /** @param  list<mixed>  $candidates */
    private function firstNonEmpty(array $candidates): ?string
    {
        foreach ($candidates as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function googleMapsUrl(float $lat, float $lng): string
    {
        return sprintf('https://www.google.com/maps?q=%.6f,%.6f', $lat, $lng);
    }

    private function streetViewUrl(float $lat, float $lng): string
    {
        return sprintf('https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=%.6f,%.6f', $lat, $lng);
    }
}
