{{--
    Faixa de indicadores contextual por domínio do módulo.
    Importante: usa classes .nf-mod-kpi* (nunca .nf-kpi-label / .nf-icon-tile)
    para manter a separação semântica em relação aos KPIs principais do Dashboard.
--}}
@props([
    'items' => [],
    'variant' => 'operational',
])

@php
    $variante = in_array($variant, ['operational', 'financial', 'catalog', 'governance'], true)
        ? $variant
        : 'operational';
@endphp

@if ($items !== [])
    <div {{ $attributes->merge(['class' => "nf-mod-kpis is-{$variante}"]) }}>
        @foreach ($items as $item)
            @php
                $tom = $item['tone'] ?? 'open';
                $href = $item['href'] ?? null;
                $valor = (string) ($item['value'] ?? '0');
                $numerico = ! empty($item['mono'])
                    || str_starts_with($valor, 'R$')
                    || preg_match('/^[\d.,%\s+−\-m]+(?:ms)?$/u', $valor) === 1;
            @endphp

            @if ($href)
                <a href="{{ $href }}" class="nf-mod-kpi nf-mod-kpi-link tone-{{ $tom }}">
            @else
                <article class="nf-mod-kpi tone-{{ $tom }}">
            @endif
                    <span class="nf-mod-kpi-icon" aria-hidden="true">
                        <i class="{{ $item['icon'] ?? 'fa-solid fa-circle-info' }}"></i>
                    </span>

                    <div class="nf-mod-kpi-body">
                        <p class="nf-mod-kpi-label">
                            @if ($variante === 'governance')
                                <span class="nf-mod-dot" aria-hidden="true"></span>
                            @endif
                            <span>{{ $item['label'] }}</span>
                        </p>

                        <div class="nf-mod-kpi-value-row">
                            <p class="nf-mod-kpi-value{{ $numerico ? ' nf-mono' : '' }}">{{ $valor }}</p>

                            @if (! empty($item['badge']))
                                <span class="nf-mod-kpi-badge">{{ $item['badge'] }}</span>
                            @endif
                        </div>

                        @if (! empty($item['hint']))
                            <p class="nf-mod-kpi-hint">{{ $item['hint'] }}</p>
                        @endif
                    </div>
            @if ($href)
                </a>
            @else
                </article>
            @endif
        @endforeach
    </div>
@endif
