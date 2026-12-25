@use('App\Support\StatusCatalog')

@php
    // O quadro é desenhado pelo JavaScript a partir do JSON do banco, mas nada aqui
    // depende dele para estar certo: sem script a tela continua dizendo o alcance,
    // os filtros seguem sendo um FORM GET de verdade e o botão de marcar continua
    // levando ao formulário que grava.
    $rotuloAlcance = $restrito
        ? 'Sua escala operacional: exibe apenas os compromissos e ordens de serviço atribuídos a você.'
        : 'Escala unificada da empresa: compromissos registrados pelo escritório e janelas previstas das ordens de serviço.';
@endphp

<x-layouts.app
    title="Agenda"
    :subtitle="$rotuloAlcance"
    :trilha="['Operação' => null, 'Agenda' => null]"
    modulo="operacao"
>
    <div class="nf-list-head">
        <p class="nf-list-head-titulo">
            Compromissos e ordens agendadas
            @if ($restrito)
                · sua escala
            @else
                · toda a empresa
            @endif
        </p>

        <div class="nf-list-acoes">
            @can('agenda.create')
                <x-ui.button variant="primary" size="sm" :href="route('agenda.create')" icon="fa-solid fa-plus">
                    Novo compromisso
                </x-ui.button>
            @endcan
        </div>
    </div>

    @unless ($restrito)
        <x-ui.filters :rota="route('agenda.index')" :limpar="route('agenda.index')">
            <x-ui.select label="Técnico" name="tecnico" :opcoes="$tecnicos" :value="$tecnico"
                placeholder="Todos os técnicos" data-nf-autosubmit
                hint="Aplica o filtro diretamente na consulta ao servidor." />

            <x-ui.select label="Tipo" name="tipo" :opcoes="$tipos" :value="$tipo"
                placeholder="Todos os tipos" data-nf-autosubmit />

            <div class="nf-filters-largo">
                <p class="nf-text-muted-2 small mb-0">
                    O calendário carrega apenas o período visível. Ao alternar entre mês, semana ou dia, os dados são atualizados automaticamente com os filtros aplicados.
                </p>
            </div>
        </x-ui.filters>
    @endunless

    <x-ui.card :title="$restrito ? 'Sua agenda' : 'Agenda da operação'"
        :subtitle="$podeMover
            ? 'Arraste um compromisso para reagendar o horário. Ordens de serviço devem ser reagendadas na própria ficha, onde o motivo fica registrado.'
            : 'Modo leitura: o reagendamento de janelas é realizado pelo escritório ou pela gestão da escala.'">
        {{-- A janela é buscada no servidor a cada navegação de mês, semana ou
             dia. Esta faixa é o esqueleto daquele intervalo: as linhas que o
             quadro vai preencher, com o shimmer da folha de componentes. Ela
             mora fora do `.nf-agenda` porque é lá dentro que o FullCalendar
             escreve, e um filho sobrevivente seria apagado na montagem. --}}
        <div class="nf-agenda-esqueleto" data-nf-esqueleto hidden>
            <span class="nf-skeleton"></span>
            <span class="nf-skeleton"></span>
            <span class="nf-skeleton"></span>
            <span class="nf-skeleton"></span>
            <span class="nf-skeleton"></span>
        </div>

        <div class="nf-agenda" data-nf-agenda
            data-feed="{{ $rotaFeed }}"
            data-nova="{{ $rotaNovo }}"
            data-criar="{{ $podeCriar ? '1' : '0' }}"
            data-mover="{{ $podeMover ? '1' : '0' }}"
            data-csrf="{{ csrf_token() }}"
            data-filtro="{{ json_encode((object) array_filter(['tecnico' => $tecnico, 'tipo' => $tipo], fn ($v) => $v !== null && $v !== '')) }}"
            role="application"
            aria-label="Calendário da agenda, com os compromissos e as ordens agendadas"
        >
            {{-- O quadro substitui este bloco quando o script monta. Sem ele a frase
                 abaixo é a verdade da tela, e não um calendário vazio fingindo. --}}
            <x-ui.state tone="empty" title="A agenda não se desenha sem JavaScript"
                text="Os números continuam no banco: o painel mostra a agenda de hoje, e cada compromisso tem ficha própria pelo menu de Ordens e Chamados." />
        </div>
    </x-ui.card>

    <div class="row g-3 mt-3">
        <div class="col-12 col-lg-5">
            <x-ui.card class="h-100" title="O que cada cor significa" subtitle="Rótulos e cores definidos no catálogo de estados do sistema.">
                <ul class="nf-legenda mb-0">
                    @foreach ($tipos as $slug => $rotulo)
                        <li>
                            <span class="nf-legenda-marca nf-fc-t--{{ StatusCatalog::tone('appointment_type', $slug) }}"></span>
                            {{ $rotulo }}
                        </li>
                    @endforeach

                    <li>
                        <span class="nf-legenda-marca nf-fc-event--ordem"></span>
                        Ordem de serviço agendada — somente leitura
                    </li>
                </ul>

                <p class="nf-text-muted-2 small mb-0 mt-3">
                    Compromissos concluídos ou cancelados permanecem no calendário para manter o histórico completo da operação.
                </p>
            </x-ui.card>
        </div>

        <div class="col-12 col-lg-7">
            <x-ui.card class="h-100" title="Como a agenda é lida" subtitle="Todos os dados exibidos são consultados diretamente do banco de dados em tempo real.">
                <dl class="nf-dl mb-0">
                    <div class="pb-2 border-bottom">
                        <dt>Janela</dt>
                        <dd class="nf-text-muted-2 small">Início e fim registrados no banco de dados no horário oficial da operação.</dd>
                    </div>
                    <div class="py-2 border-bottom">
                        <dt>Responsável</dt>
                        <dd class="nf-text-muted-2 small">Técnico escalado no atendimento; sem técnico definido, o compromisso fica visível apenas para o escritório.</dd>
                    </div>
                    <div class="py-2 border-bottom">
                        <dt>Ordem agendada</dt>
                        <dd class="nf-text-muted-2 small">Exibida automaticamente a partir da data e hora previstas na própria ordem de serviço.</dd>
                    </div>
                    <div class="pt-2">
                        <dt>Reagendamento</dt>
                        <dd class="nf-text-muted-2 small">Ao arrastar um compromisso, a nova janela é enviada ao servidor, que valida alcance e situação antes de gravar.</dd>
                    </div>
                </dl>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
