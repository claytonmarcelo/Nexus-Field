@use('App\Support\Formatters')
@use('App\Support\PlanCatalog')

@props([
    'planos',
    'planoAtualId' => null,
    'modo' => 'publico',
])

@php
    $todosRecursos = PlanCatalog::FEATURES;
@endphp

<div class="row g-4 justify-content-center align-items-stretch">
    @foreach ($planos as $plano)
        @php
            $tom = in_array($plano->accent_tone, array_keys(PlanCatalog::ACCENT_TONES), true)
                ? $plano->accent_tone
                : 'core';
            $estrelas = max(1, min(5, (int) ($plano->stars ?: 3)));
            $icone = $plano->icon ?: 'fa-solid fa-layer-group';
            $preco = (float) $plano->price_monthly;
            $ehAtual = $planoAtualId !== null && (int) $planoAtualId === (int) $plano->id;
        @endphp

        <div class="col-12 col-md-6 col-xl-4">
            <article class="nf-tier-card nf-tier-tone--{{ $tom }}{{ $ehAtual ? ' is-current' : '' }}">
                <header class="nf-tier-top">
                    <h3 class="nf-tier-name">{{ $plano->name }}</h3>

                    <div class="nf-tier-stars" aria-label="Nível {{ $estrelas }} de 5">
                        @for ($s = 1; $s <= 5; $s++)
                            <i class="fa-solid fa-star{{ $s <= $estrelas ? ' is-filled' : '' }}" aria-hidden="true"></i>
                        @endfor
                    </div>
                </header>

                <div class="nf-tier-badge-wrap">
                    <div class="nf-tier-circle">
                        <i class="{{ $icone }} nf-tier-icon" aria-hidden="true"></i>
                        <strong class="nf-tier-price">
                            {{ $preco <= 0 ? 'Grátis' : Formatters::money($preco) }}
                        </strong>
                        <span class="nf-tier-period">{{ $preco <= 0 ? 'INICIAL' : 'POR MÊS' }}</span>
                    </div>
                </div>

                <div class="nf-tier-limits">
                    <span>{{ $plano->max_users ?? '∞' }} usuários</span>
                    <span>·</span>
                    <span>{{ $plano->max_technicians ?? '∞' }} técnicos</span>
                    <span>·</span>
                    <span>{{ $plano->max_service_orders_per_month ? number_format($plano->max_service_orders_per_month, 0, ',', '.') : '∞' }} OS/mês</span>
                </div>

                <ul class="nf-tier-list">
                    @foreach ($todosRecursos as $chave => $rotulo)
                        @php($incluido = $plano->hasFeature($chave))
                        <li class="nf-tier-row{{ $incluido ? ' is-included' : ' is-excluded' }}">
                            <span class="nf-tier-mark" aria-hidden="true">
                                <i class="fa-solid {{ $incluido ? 'fa-check' : 'fa-xmark' }}"></i>
                            </span>
                            <span>{{ $rotulo }}</span>
                        </li>
                    @endforeach
                </ul>

                <footer class="nf-tier-foot">
                    @if ($modo === 'checkout')
                        @if ($ehAtual)
                            <span class="nf-tier-pill is-active">
                                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                Plano atual
                            </span>
                        @else
                            <form method="POST" action="{{ route('billing.checkout') }}" class="nf-tier-form" data-nf-guard>
                                @csrf
                                <input type="hidden" name="plan_id" value="{{ $plano->id }}">
                                <input type="hidden" name="method" value="pix">
                                <button type="submit" class="nf-tier-pill">
                                    {{ $planoAtualId ? 'Mudar para este plano' : 'Contratar plano' }}
                                </button>
                            </form>
                        @endif
                    @elseif ($modo === 'publico')
                        @if ($ehAtual)
                            <a href="{{ route('dashboard') }}" class="nf-tier-pill is-active">Plano atual</a>
                        @else
                            <a href="{{ auth()->check() ? route('billing.index') : route('register') }}" class="nf-tier-pill">
                                {{ auth()->check() ? 'Escolher plano' : 'Começar agora' }}
                            </a>
                        @endif
                    @else
                        <span class="nf-tier-caption">
                            {{ $plano->description ?: 'Liberação imediata após confirmação de pagamento.' }}
                        </span>
                    @endif
                </footer>
            </article>
        </div>
    @endforeach
</div>
