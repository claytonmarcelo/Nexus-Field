<x-layouts.app
    title="CMS & Site Público"
    subtitle="Controle visual do Preloader com 12 animações, telas de acesso, vitrine, preços e identidade da plataforma."
    :trilha="['Administração & Sistema' => route('platform.cms.index'), $abas[$aba] => null]"
    modulo="governanca"
>
    <div class="nf-cms-shell" data-nf-cms-root data-nf-cms-tab="{{ $aba }}" data-nf-default-logo="{{ asset('img/logo-nexus-480.png') }}">
        <header class="nf-cms-head">
            <div class="nf-cms-head-copy">
                <p class="nf-cms-eyebrow mb-0">Administração · CMS &amp; Identidade</p>
                <h2 class="nf-cms-title">Gerenciador do Site e Telas de Acesso</h2>
                <p class="nf-cms-sub mb-0">Personalize boas-vindas, apresentação, planos de preços, rodapé e as telas de login, cadastro e recuperação com preview ao vivo.</p>
            </div>
            <div class="nf-cms-actions">
                <span class="nf-cms-sync" id="nf-cms-sync-badge" data-state="clean" role="status" aria-live="polite">
                    <span class="nf-cms-sync-dot" aria-hidden="true"></span>
                    <span id="nf-cms-sync-text">Sincronizado com o banco</span>
                </span>
                <form method="POST" action="{{ route('platform.cms.restore', $aba) }}" class="m-0" data-nf-cms-restore>
                    @csrf
                    <button class="btn btn-link nf-cms-restore-btn" type="submit">Restaurar padrão</button>
                </form>
                <button class="btn btn-primary rounded-pill px-4" type="submit" form="nf-cms-form" id="nf-cms-save-top">
                    <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                    Salvar alterações
                </button>
            </div>
        </header>

        <nav aria-label="Seções do CMS">
            <ul class="nav nav-pills nf-cms-tabs" role="tablist">
                @foreach ($abas as $chave => $rotulo)
                    <li class="nav-item" role="presentation">
                        <a class="nav-link{{ $aba === $chave ? ' active' : '' }}"
                            href="{{ route('platform.cms.index', ['aba' => $chave]) }}"
                            role="tab"
                            aria-selected="{{ $aba === $chave ? 'true' : 'false' }}">
                            {{ $rotulo }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        @if ($aba === 'preloader')
            <form id="nf-cms-form" method="POST" action="{{ route('platform.cms.preloader.update') }}" data-nf-guard data-nf-cms-form novalidate>
                @csrf
                @method('PUT')
                @include('platform.cms.preloader')
            </form>
        @else
            <form id="nf-cms-form" method="POST" action="{{ route('platform.cms.section.update', $aba) }}" enctype="multipart/form-data" data-nf-guard data-nf-cms-form novalidate>
                @csrf
                @method('PUT')
                @if ($aba === 'acesso')
                    @include('platform.cms.acesso')
                @elseif ($aba === 'boas-vindas')
                    @include('platform.cms.boas-vindas')
                @elseif ($aba === 'precos')
                    @include('platform.cms.precos')
                @elseif ($aba === 'rodape')
                    @include('platform.cms.rodape')
                @endif
            </form>
        @endif

        <div class="nf-cms-dirty-bar" id="nf-cms-dirty-bar" role="region" aria-label="Alterações pendentes" hidden>
            <div class="nf-cms-dirty-info">
                <span class="nf-cms-dirty-dot" aria-hidden="true"></span>
                <span>Alterações pendentes prontas para salvar no banco de dados</span>
            </div>
            <div class="nf-cms-dirty-actions">
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="nf-cms-discard-btn">Descartar</button>
                <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3" form="nf-cms-form">
                    <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                    Salvar agora
                </button>
            </div>
        </div>
    </div>
</x-layouts.app>
