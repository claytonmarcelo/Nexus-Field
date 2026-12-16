<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\FinancialRecord;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderCheckin;
use App\Models\StockMovement;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Indicadores do painel, todos consultados no MySQL da empresa do contexto.
 *
 * Cada bloco só roda se o papel do usuário tem a permissão do módulo: sem
 * `financial.view` a consulta de financeiro não chega a ser feita — não é botão
 * escondido no HTML, é dado que não sai do banco para aquela sessão.
 */
class DashboardMetrics
{
    public function __construct(private readonly User $usuario) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $key = 'dashboard:metrics:'.($this->usuario->company_id ?? 0).':'.$this->usuario->id;
        return Cache::remember($key, 60, fn (): array => $this->compute());
    }

    private function compute(): array
    {
        $painel = [
            'kpis' => [],
            'ordens' => [],
            'agenda' => [],
            'chamados' => [],
            'financeiro' => [],
            'estoque' => [],
            'equipe' => [],
            'notificacoes' => [],
            'base' => [],
        ];

        if ($bloco = $this->ordens()) {
            $painel['ordens'] = $bloco['dados'];
            $painel['kpis'] = array_merge($painel['kpis'], $bloco['kpis']);
        }

        if ($bloco = $this->agenda()) {
            $painel['agenda'] = $bloco['dados'];
            $painel['kpis'] = array_merge($painel['kpis'], $bloco['kpis']);
        }

        if ($bloco = $this->chamados()) {
            $painel['chamados'] = $bloco['dados'];
            $painel['kpis'] = array_merge($painel['kpis'], $bloco['kpis']);
        }

        if ($bloco = $this->equipe()) {
            $painel['equipe'] = $bloco['dados'];
            $painel['kpis'] = array_merge($painel['kpis'], $bloco['kpis']);
        }

        if ($bloco = $this->clientes()) {
            $painel['kpis'] = array_merge($painel['kpis'], $bloco['kpis']);
        }

        if ($bloco = $this->estoque()) {
            $painel['estoque'] = $bloco['dados'];
            $painel['kpis'] = array_merge($painel['kpis'], $bloco['kpis']);
        }

        if ($bloco = $this->financeiro()) {
            $painel['financeiro'] = $bloco['dados'];
            $painel['kpis'] = array_merge($painel['kpis'], $bloco['kpis']);
        }

        if ($bloco = $this->notificacoes()) {
            $painel['notificacoes'] = $bloco['dados'];
            $painel['kpis'] = array_merge($painel['kpis'], $bloco['kpis']);
        }

        $painel['base'] = $this->base();

        return $painel;
    }

    /** @return array{kpis: array<int, array<string, mixed>>, dados: array<string, mixed>}|[] */
    private function ordens(): array
    {
        if (! $this->pode('orders.view')) {
            return [];
        }

        $agora = now();
        $inicioSete = $agora->copy()->startOfDay()->subDays(6);
        $inicioAnteriores = $agora->copy()->startOfDay()->subDays(13);
        $fimAnteriores = $agora->copy()->startOfDay()->subDays(7)->endOfDay();
        $inicioTrinta = $agora->copy()->startOfDay()->subDays(29);
        $fimHoje = $agora->copy()->endOfDay();

        // Consolida as sete contagens de ordens em uma única ida ao banco, evitando
        // múltiplos round-trips em conexões remotas (TiDB Cloud).
        $resumo = $this->ordensDoUsuario()
            ->selectRaw(
                "sum(case when status in ('open', 'in_progress', 'on_hold') then 1 else 0 end) as abertas, "
                ."sum(case when status = 'in_progress' then 1 else 0 end) as execucao, "
                ."sum(case when status in ('open', 'in_progress') and scheduled_ends_at is not null and scheduled_ends_at < ? then 1 else 0 end) as atrasadas, "
                ."sum(case when status = 'completed' and completed_at between ? and ? then 1 else 0 end) as concluidas_sete, "
                ."sum(case when status = 'completed' and completed_at between ? and ? then 1 else 0 end) as concluidas_anteriores, "
                ."sum(case when status = 'completed' and completed_at is not null and scheduled_ends_at is not null and completed_at between ? and ? then 1 else 0 end) as pontualidade_total, "
                ."sum(case when status = 'completed' and completed_at is not null and scheduled_ends_at is not null and completed_at between ? and ? and completed_at <= scheduled_ends_at then 1 else 0 end) as pontualidade_no_prazo",
                [
                    $agora,
                    $inicioSete, $agora,
                    $inicioAnteriores, $fimAnteriores,
                    $inicioTrinta, $fimHoje,
                    $inicioTrinta, $fimHoje,
                ],
            )
            ->first();

        $abertas = (int) ($resumo->abertas ?? 0);
        $execucao = (int) ($resumo->execucao ?? 0);
        $atrasadas = (int) ($resumo->atrasadas ?? 0);
        $concluidasSete = (int) ($resumo->concluidas_sete ?? 0);
        $concluidasAnteriores = (int) ($resumo->concluidas_anteriores ?? 0);

        $pontualidadeTotal = (int) ($resumo->pontualidade_total ?? 0);
        $pontualidadeNoPrazo = (int) ($resumo->pontualidade_no_prazo ?? 0);
        $pontualidade = null;

        if ($pontualidadeTotal > 0) {
            $percentual = (int) round($pontualidadeNoPrazo / $pontualidadeTotal * 100);
            $pontualidade = [
                'percentual' => $percentual,
                'no_prazo' => $pontualidadeNoPrazo,
                'total' => $pontualidadeTotal,
                'tom' => $percentual >= 80 ? 'done' : ($percentual >= 50 ? 'waiting' : 'canceled'),
            ];
        }

        // O traço embaixo do KPI é a mesma consulta do número, aberta dia a dia:
        // série e indicador têm de bater com o que o banco respondeu, nunca um
        // enfeite de forma parecida.
        $concluidasPorDia = $this->serieDiaria(
            $this->ordensDoUsuario()->completed(),
            'completed_at',
            14,
        );

        $distribuicao = $this->ordensDoUsuario()
            ->selectRaw('status, count(*) total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();
        $totalDistribuido = array_sum($distribuicao);

        return [
            'kpis' => [
                [
                    'label' => 'Ordens abertas',
                    'value' => $abertas,
                    'hint' => $execucao.' em execução',
                    'tone' => 'open',
                    'icon' => 'fa-solid fa-clipboard-list',
                ],
                [
                    'label' => 'Concluídas em 7 dias',
                    'value' => $concluidasSete,
                    'tone' => 'done',
                    'icon' => 'fa-solid fa-circle-check',
                    'delta' => $this->deltaInt($concluidasSete - $concluidasAnteriores, 'vs. 7 dias anteriores'),
                    'spark' => $concluidasPorDia + ['legenda' => 'Conclusões por dia, últimos 14 dias'],
                ],
                [
                    'label' => 'Com prazo vencido',
                    'value' => $atrasadas,
                    'hint' => 'Agendadas e ainda não concluídas',
                    'tone' => 'canceled',
                    'icon' => 'fa-solid fa-triangle-exclamation',
                ],
            ],
            'dados' => [
                'distribuicao' => $this->distribuicao($distribuicao, $totalDistribuido),
                'total_distribuido' => $totalDistribuido,
                'concluidas_por_dia' => $concluidasPorDia,
                'pontualidade' => $pontualidade,
                'proximas' => $this->ordensDoUsuario()
                    ->with(['client', 'technician'])
                    ->open()
                    ->scheduledBetween(now()->startOfDay(), now()->addDays(7)->endOfDay())
                    ->orderBy('scheduled_starts_at')
                    ->limit(6)
                    ->get(),
                'fila_atrasada' => $this->ordensDoUsuario()
                    ->with(['client'])
                    ->overdue()
                    ->orderBy('scheduled_ends_at')
                    ->limit(4)
                    ->get(),
            ],
        ];
    }

    /**
     * O painel conta ordem por ordem o que o usuário alcança: o técnico vê a
     * própria fila, a conta de cliente vê a carteira dela, e o escritório vê a
     * empresa. Sem este filtro, o KPI de quem está no campo responderia pela
     * operação inteira.
     */
    private function ordensDoUsuario(): Builder
    {
        return ServiceOrder::query()->visiveisPara($this->usuario);
    }

    /**
     * Mesma regra de alcance das ordens, aplicada aos chamados: o KPI "abertos" de
     * um técnico é a fila dele, não a fila da empresa.
     */
    private function chamadosDoUsuario(): Builder
    {
        return Ticket::query()->visiveisPara($this->usuario);
    }

    /**
     * Mesma regra de alcance da tela de agenda. O painel e o calendário precisam
     * responder o mesmo número para o mesmo usuário: um técnico que abre a agenda
     * e vê três janelas não pode ter lido "12" no painel.
     */
    private function compromissosDoUsuario(): Builder
    {
        return Appointment::query()->visiveisPara($this->usuario);
    }

    /** @return array{kpis: array<int, array<string, mixed>>, dados: array<string, mixed>}|[] */
    private function agenda(): array
    {
        if (! $this->pode('agenda.view')) {
            return [];
        }

        $hoje = $this->compromissosDoUsuario()
            ->with(['technician', 'client'])
            ->between(now()->startOfDay(), now()->endOfDay())
            ->orderBy('starts_at')
            ->get();

        $proximos = $this->compromissosDoUsuario()
            ->between(now()->startOfDay(), now()->addDays(7)->endOfDay())
            ->count();

        $compromissosPorDia = $this->serieJanelas($this->compromissosDoUsuario(), 14);

        return [
            'kpis' => [
                [
                    'label' => 'Agenda de hoje',
                    'value' => $hoje->count(),
                    'hint' => $proximos.' compromissos em 7 dias',
                    'tone' => 'waiting',
                    'icon' => 'fa-regular fa-calendar-check',
                    'spark' => $compromissosPorDia + ['legenda' => 'Janelas agendadas por dia, últimos 14 dias'],
                ],
            ],
            'dados' => [
                'hoje' => $hoje,
                'proximos' => $proximos,
            ],
        ];
    }

    /** @return array{kpis: array<int, array<string, mixed>>, dados: array<string, mixed>}|[] */
    private function chamados(): array
    {
        if (! $this->pode('tickets.view')) {
            return [];
        }

        $agora = now();
        $seteDias = $agora->copy()->subDays(7);
        $trintaDias = $agora->copy()->subDays(30);
        $diffHoras = SqlCompat::diferencaHoras('opened_at', 'resolved_at');

        $resumo = $this->chamadosDoUsuario()
            ->selectRaw(
                "sum(case when status in ('open', 'in_progress', 'waiting') then 1 else 0 end) as abertos, "
                ."sum(case when status in ('open', 'in_progress', 'waiting') and priority in ('high', 'urgent') then 1 else 0 end) as criticos, "
                .'sum(case when resolved_at between ? and ? then 1 else 0 end) as resolvidos, '
                ."avg(case when resolved_at is not null and resolved_at between ? and ? then {$diffHoras} else null end) as tempo_medio",
                [$seteDias, $agora, $trintaDias, $agora],
            )
            ->first();

        $abertos = (int) ($resumo->abertos ?? 0);
        $criticos = (int) ($resumo->criticos ?? 0);
        $resolvidos = (int) ($resumo->resolvidos ?? 0);
        $tempoMedio = $resumo->tempo_medio ?? null;

        return [
            'kpis' => [
                [
                    'label' => 'Chamados abertos',
                    'value' => $abertos,
                    'hint' => $criticos.' de prioridade alta ou urgente',
                    'tone' => $abertos > 0 ? 'progress' : 'draft',
                    'icon' => 'fa-regular fa-life-ring',
                ],
            ],
            'dados' => [
                'resolvidos' => $resolvidos,
                'tempo_medio' => $tempoMedio === null ? null : (float) $tempoMedio,
                'fila' => $this->chamadosDoUsuario()
                    ->with(['client'])
                    ->open()
                    ->orderByRaw(SqlCompat::ordemPrioridade())
                    ->orderBy('opened_at')
                    ->limit(6)
                    ->get(),
            ],
        ];
    }

    /** @return array{kpis: array<int, array<string, mixed>>, dados: array<string, mixed>}|[] */
    private function equipe(): array
    {
        if (! $this->pode('technicians.view')) {
            return [];
        }

        $totaisEquipe = Technician::query()
            ->selectRaw(
                "sum(case when status <> 'inactive' then 1 else 0 end) as total, "
                ."sum(case when status = 'available' then 1 else 0 end) as disponiveis"
            )
            ->first();
        $total = (int) ($totaisEquipe->total ?? 0);
        $disponiveis = (int) ($totaisEquipe->disponiveis ?? 0);
        // O mesmo alcance da tela de visitas: quem lê a própria escala conta a
        // própria presença em campo, não a empresa inteira num cartão que parece
        // ser dele.
        $emCampo = ServiceOrderCheckin::query()
            ->visiveisPara($this->usuario)
            ->open()
            ->distinct()
            ->count('technician_id');

        return [
            'kpis' => [
                [
                    'label' => 'Técnicos em campo agora',
                    'value' => $emCampo,
                    'hint' => $disponiveis.' disponíveis de '.$total,
                    'tone' => 'progress',
                    'icon' => 'fa-solid fa-helmet-safety',
                ],
            ],
            'dados' => [
                'total' => $total,
                'disponiveis' => $disponiveis,
                'em_campo' => $emCampo,
                'lista' => Technician::query()
                    ->withCount(['serviceOrders' => fn ($q) => $q->whereIn('status', ['open', 'in_progress'])])
                    ->active()
                    ->orderByDesc('service_orders_count')
                    ->limit(5)
                    ->get(),
            ],
        ];
    }

    /** @return array{kpis: array<int, array<string, mixed>>}|[] */
    private function clientes(): array
    {
        if (! $this->pode('clients.view')) {
            return [];
        }

        $resumoClientes = Client::query()
            ->selectRaw(
                "sum(case when status = 'active' then 1 else 0 end) as ativos, "
                .'sum(case when created_at >= ? then 1 else 0 end) as novos',
                [now()->subDays(30)],
            )
            ->first();
        $ativos = (int) ($resumoClientes->ativos ?? 0);
        $novos = (int) ($resumoClientes->novos ?? 0);

        return [
            'kpis' => [
                [
                    'label' => 'Clientes ativos',
                    'value' => $ativos,
                    'hint' => $novos.' novos nos últimos 30 dias',
                    'tone' => 'done',
                    'icon' => 'fa-solid fa-building',
                ],
            ],
        ];
    }

    /** @return array{kpis: array<int, array<string, mixed>>, dados: array<string, mixed>}|[] */
    private function estoque(): array
    {
        if (! $this->pode('stock.view')) {
            return [];
        }

        $abaixo = Product::query()->active()->belowReorderPoint()->get();

        // O livro-caixa do painel obedece ao mesmo alcance da listagem: quem tem ficha
        // e não responde pelo inventário vê as próprias cargas, não o movimento da empresa.
        $hoje = StockMovement::query()
            ->visiveisPara($this->usuario)
            ->whereDate('recorded_at', today())
            ->count();

        $movimentosPorDia = $this->serieDiaria(
            StockMovement::query()->visiveisPara($this->usuario),
            'recorded_at',
            14,
        );

        return [
            'kpis' => [
                [
                    'label' => 'Itens abaixo do ponto de reposição',
                    'value' => $abaixo->count(),
                    'hint' => 'Saldo central derivado das movimentações',
                    'tone' => $abaixo->isEmpty() ? 'done' : 'canceled',
                    'icon' => 'fa-solid fa-boxes-stacked',
                ],
                [
                    'label' => 'Movimentações de hoje',
                    'value' => $hoje,
                    'hint' => $hoje === 0
                        ? 'Nenhuma unidade entrou ou saiu do estoque hoje'
                        : 'Contado no servidor, no horário de cá',
                    'tone' => $hoje === 0 ? 'waiting' : 'progress',
                    'icon' => 'fa-solid fa-right-left',
                    'spark' => $movimentosPorDia + ['legenda' => 'Movimentações por dia, últimos 14 dias'],
                ],
            ],
            'dados' => [
                'reposicao' => $abaixo->sortBy('central_balance')->take(5)->values(),
                'movimentacoes' => StockMovement::query()
                    ->visiveisPara($this->usuario)
                    ->with(['product:id,name,unit', 'technician:id,name', 'serviceOrder:id,number'])
                    ->latest('recorded_at')
                    ->take(6)
                    ->get(),
            ],
        ];
    }

    /** @return array{kpis: array<int, array<string, mixed>>, dados: array<string, mixed>}|[] */
    private function financeiro(): array
    {
        if (! $this->pode('financial.view')) {
            return [];
        }

        // Consolida em aberto e vencidos de receita/despesa em uma única ida ao banco.
        $hojeData = today()->toDateString();

        // Pagamentos agregados em subconsulta: somar subquery correlacionada
        // com GROUP BY quebra no ONLY_FULL_GROUP_BY (MySQL/TiDB).
        $totaisPorTipo = FinancialRecord::query()
            ->emAberto()
            ->leftJoinSub(
                Payment::query()
                    ->selectRaw('financial_record_id, sum(amount) as pago_total')
                    ->groupBy('financial_record_id'),
                'pagamentos_agregados',
                'pagamentos_agregados.financial_record_id',
                '=',
                'financial_records.id',
            )
            ->selectRaw(
                'financial_records.type as type, '
                .'coalesce(sum(financial_records.amount), 0) as bruto, '
                .'coalesce(sum(coalesce(pagamentos_agregados.pago_total, 0)), 0) as pago, '
                .'sum(case when date(financial_records.due_date) < ? then 1 else 0 end) as vencido_qtd, '
                .'coalesce(sum(case when date(financial_records.due_date) < ? then financial_records.amount else 0 end), 0) as vencido_bruto, '
                .'coalesce(sum(case when date(financial_records.due_date) < ? then coalesce(pagamentos_agregados.pago_total, 0) else 0 end), 0) as vencido_pago',
                [$hojeData, $hojeData, $hojeData],
            )
            ->groupBy('financial_records.type')
            ->get()
            ->keyBy('type');

        $extrairAberto = static function (?object $linha): array {
            if ($linha === null) {
                return ['em_aberto' => 0.0, 'vencido' => 0, 'vencido_valor' => 0.0];
            }

            $emAberto = round(max(0, (float) $linha->bruto - (float) $linha->pago), 2);
            $vencidoValor = round(max(0, (float) $linha->vencido_bruto - (float) $linha->vencido_pago), 2);

            return [
                'em_aberto' => $emAberto,
                'vencido' => (int) $linha->vencido_qtd,
                'vencido_valor' => $vencidoValor,
            ];
        };

        $receitaEmAberto = $extrairAberto($totaisPorTipo->get(FinancialRecord::REVENUE));
        $despesaEmAberto = $extrairAberto($totaisPorTipo->get(FinancialRecord::EXPENSE));

        $aReceber = $receitaEmAberto['em_aberto'];
        $aPagar = $despesaEmAberto['em_aberto'];
        $vencido = $receitaEmAberto['vencido_valor'];

        // Uma única agregação mensal dos últimos 6 meses responde receita/despesa
        // do mês atual, mês anterior e as duas séries do sparkline.
        $inicioSeisMeses = now()->startOfMonth()->subMonthsNoOverflow(5);
        $anoMesExpr = SqlCompat::anoMes('payments.paid_at');

        $pagamentosPorMes = Payment::query()
            ->join('financial_records', 'financial_records.id', '=', 'payments.financial_record_id')
            ->whereNull('financial_records.deleted_at')
            ->where('financial_records.company_id', TenantContext::id())
            ->where('payments.paid_at', '>=', $inicioSeisMeses->copy()->startOfDay())
            ->selectRaw("financial_records.type as tipo, {$anoMesExpr} as mes, sum(payments.amount) as total")
            ->groupBy('tipo', 'mes')
            ->get();

        $mapaMensal = [
            FinancialRecord::REVENUE => [],
            FinancialRecord::EXPENSE => [],
        ];

        foreach ($pagamentosPorMes as $linha) {
            $mapaMensal[$linha->tipo][$linha->mes] = round((float) $linha->total, 2);
        }

        $mesAtualKey = now()->format('Y-m');
        $mesAnteriorKey = now()->subMonthNoOverflow()->format('Y-m');

        $receitaMes = (float) ($mapaMensal[FinancialRecord::REVENUE][$mesAtualKey] ?? 0.0);
        $receitaAnterior = (float) ($mapaMensal[FinancialRecord::REVENUE][$mesAnteriorKey] ?? 0.0);
        $despesaMes = (float) ($mapaMensal[FinancialRecord::EXPENSE][$mesAtualKey] ?? 0.0);

        $rotulosMeses = [];
        $valoresReceita = [];
        $valoresDespesa = [];

        for ($i = 0; $i < 6; $i++) {
            $mes = $inicioSeisMeses->copy()->addMonthsNoOverflow($i);
            $chaveMes = $mes->format('Y-m');
            $rotulosMeses[] = $mes->format('m/y');
            $valoresReceita[] = (float) ($mapaMensal[FinancialRecord::REVENUE][$chaveMes] ?? 0.0);
            $valoresDespesa[] = (float) ($mapaMensal[FinancialRecord::EXPENSE][$chaveMes] ?? 0.0);
        }

        $receitaMensal = ['valores' => $valoresReceita, 'rotulos' => $rotulosMeses];
        $despesaMensal = ['valores' => $valoresDespesa, 'rotulos' => $rotulosMeses];

        return [
            'kpis' => [
                [
                    'label' => 'A receber',
                    'value' => Formatters::money($aReceber),
                    'hint' => Formatters::money($vencido).' vencidos',
                    'tone' => $vencido > 0 ? 'canceled' : 'open',
                    'icon' => 'fa-solid fa-wallet',
                ],
                [
                    'label' => 'A pagar',
                    'value' => Formatters::money($aPagar),
                    'hint' => $despesaEmAberto['vencido'].' '.($despesaEmAberto['vencido'] === 1 ? 'conta vencida' : 'contas vencidas'),
                    'tone' => $despesaEmAberto['vencido'] > 0 ? 'canceled' : 'waiting',
                    'icon' => 'fa-solid fa-file-invoice-dollar',
                ],
                [
                    'label' => 'Recebido no mês',
                    'value' => Formatters::money($receitaMes),
                    'tone' => 'done',
                    'icon' => 'fa-solid fa-arrow-trend-up',
                    'delta' => $this->deltaMoney($receitaMes - $receitaAnterior, 'vs. mês anterior'),
                    'spark' => $receitaMensal + [
                        'comparar' => $despesaMensal['valores'],
                        'legenda' => 'Dinheiro realizado por mês, últimos 6 meses',
                        'rotulo_a' => 'recebido',
                        'rotulo_b' => 'pago',
                        'prefixo' => 'R$ ',
                        'decimais' => 2,
                    ],
                ],
                [
                    'label' => 'Despesa do mês',
                    'value' => Formatters::money($despesaMes),
                    'hint' => 'Saldo do mês '.Formatters::money($receitaMes - $despesaMes),
                    'tone' => 'progress',
                    'icon' => 'fa-solid fa-arrow-trend-down',
                ],
            ],
            'dados' => [
                'a_receber' => $aReceber,
                'a_pagar' => $aPagar,
                'vencido' => $vencido,
                'vencido_pagar' => $despesaEmAberto['vencido_valor'],
                'receita_mes' => $receitaMes,
                'receita_anterior' => $receitaAnterior,
                'despesa_mes' => $despesaMes,
                'serie_receita' => $receitaMensal,
                'serie_despesa' => $despesaMensal,
                'venceram' => FinancialRecord::query()
                    ->with('client')
                    ->revenue()
                    ->emAberto()
                    ->comPagado()
                    ->whereBetween('due_date', [today(), today()->addDays(15)])
                    ->orderBy('due_date')
                    ->limit(5)
                    ->get(),
                'pagamentos' => Payment::query()
                    ->with(['financialRecord:id,description,type', 'user:id,name'])
                    ->orderByDesc('paid_at')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get(),
            ],
        ];
    }

    /** @return array{kpis: array<int, array<string, mixed>>, dados: array<string, mixed>}|[] */
    private function notificacoes(): array
    {
        if (! $this->pode('notifications.view')) {
            return [];
        }

        $naoLidas = Notification::query()->unread()->where('user_id', $this->usuario->id)->count();

        return [
            'kpis' => [
                [
                    'label' => 'Notificações sem leitura',
                    'value' => $naoLidas,
                    'tone' => $naoLidas > 0 ? 'waiting' : 'draft',
                    'icon' => 'fa-regular fa-bell',
                ],
            ],
            'dados' => [
                'total' => $naoLidas,
                'lista' => Notification::query()
                    ->where('user_id', $this->usuario->id)
                    ->latest()
                    ->limit(5)
                    ->get(),
            ],
        ];
    }

    /** @return array<int, array{label: string, value: int}> */
    private function base(): array
    {
        $base = [];

        if ($this->pode('users.view')) {
            $base[] = ['label' => 'Usuários com acesso', 'value' => User::query()
                ->where('company_id', TenantContext::id())
                ->whereNull('deleted_at')
                ->count()];
        }

        if ($this->pode('roles.view')) {
            $base[] = ['label' => 'Papéis da empresa', 'value' => Role::query()
                ->where('company_id', TenantContext::id())
                ->count()];
        }

        if ($this->pode('roles.view')) {
            $base[] = ['label' => 'Permissões no catálogo', 'value' => Permission::query()->count()];
        }

        return $base;
    }

    /** @return array<int, array<string, mixed>> */
    private function distribuicao(array $distribuicao, int $total): array
    {
        if ($total === 0) {
            return [];
        }

        $ordem = array_keys(StatusCatalog::options('order'));
        $linhas = [];

        foreach ($ordem as $status) {
            $quantidade = (int) ($distribuicao[$status] ?? 0);

            if ($quantidade === 0) {
                continue;
            }

            $linhas[] = [
                'status' => $status,
                'label' => StatusCatalog::label('order', $status),
                'tone' => StatusCatalog::tone('order', $status),
                'total' => $quantidade,
                'porcentagem' => (int) round($quantidade / $total * 100),
            ];
        }

        return $linhas;
    }

    /** @return array{direction: string, text: string} */
    private function deltaInt(int $diferenca, string $rotulo): array
    {
        if ($diferenca === 0) {
            return ['direction' => 'flat', 'text' => 'Mesmo volume '.$rotulo];
        }

        return [
            'direction' => $diferenca > 0 ? 'up' : 'down',
            'text' => ($diferenca > 0 ? '+' : '-').abs($diferenca).' '.$rotulo,
        ];
    }

    /** @return array{direction: string, text: string} */
    private function deltaMoney(float $diferenca, string $rotulo): array
    {
        if (abs($diferenca) < 0.01) {
            return ['direction' => 'flat', 'text' => 'Mesmo valor '.$rotulo];
        }

        return [
            'direction' => $diferenca > 0 ? 'up' : 'down',
            'text' => ($diferenca > 0 ? '+' : '-').Formatters::money(abs($diferenca)).' '.$rotulo,
        ];
    }

    /**
     * Um ponto por dia, do mais antigo ao mais recente, contado no banco com o
     * alcance de quem olha. Dia sem fato é zero, e zero é o que o traço mostra:
     * buraco no meio da linha seria mentira, assim como linha desenhada quando o
     * período inteiro está vazio. A coluna vem do chamador — nunca do pedido.
     *
     * @param  Builder  $consulta  já alcançada pelo usuário
     * @return array{valores: array<int, int>, rotulos: array<int, string>}
     */
    private function serieDiaria(Builder $consulta, string $coluna, int $dias): array
    {
        $inicio = now()->startOfDay()->subDays($dias - 1);

        $contados = $consulta
            ->where($coluna, '>=', $inicio)
            ->selectRaw('DATE('.$coluna.') as dia, count(*) as total')
            ->groupBy('dia')
            ->pluck('total', 'dia')
            ->all();

        $valores = [];
        $rotulos = [];

        for ($i = 0; $i < $dias; $i++) {
            $dia = $inicio->copy()->addDays($i);
            $valores[] = (int) ($contados[$dia->toDateString()] ?? 0);
            $rotulos[] = $dia->format('d/m');
        }

        return ['valores' => $valores, 'rotulos' => $rotulos];
    }

    /**
     * Série de janelas agendadas. Diferente da contagem por data de um fato: o
     * calendário e o cartão "Agenda de hoje" chamam uma janela de "hoje" quando ela
     * toca no dia — quem começa antes e termina depois continua sendo hoje. A série
     * lê as janelas do período uma vez e conta por sobreposição, com a mesma regra
     * do escopo between, para o último ponto do traço ser o número do cartão e
     * não um número parecido.
     *
     * @param  Builder  $consulta  já alcançada pelo usuário
     * @return array{valores: array<int, int>, rotulos: array<int, string>}
     */
    private function serieJanelas(Builder $consulta, int $dias): array
    {
        $inicio = now()->startOfDay()->subDays($dias - 1);
        $fim = now()->endOfDay();

        $janelas = $consulta
            ->select('starts_at', 'ends_at')
            ->where('starts_at', '<=', $fim)
            ->where('ends_at', '>=', $inicio)
            ->get();

        $valores = [];
        $rotulos = [];

        for ($i = 0; $i < $dias; $i++) {
            $dia = $inicio->copy()->addDays($i);
            $termino = $dia->copy()->endOfDay();

            $valores[] = $janelas->filter(fn ($janela) => $janela->starts_at <= $termino
                && ($janela->ends_at ?? $janela->starts_at) >= $dia)->count();
            $rotulos[] = $dia->format('d/m');
        }

        return ['valores' => $valores, 'rotulos' => $rotulos];
    }

    private function pode(string $permissao): bool
    {
        return $this->usuario->hasPermission($permissao);
    }
}
