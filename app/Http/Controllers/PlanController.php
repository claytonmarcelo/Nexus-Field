<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PlanController extends Controller
{
    /** @var array<string, string> */
    private const ROTULOS_RECURSOS = [
        'fsm' => 'Ordens de serviço, check‑in e GPS',
        'agenda' => 'Agenda operacional por técnico',
        'relatorios' => 'Relatórios e exportações',
        'estoque' => 'Controle de estoque central e carga',
        'financeiro' => 'Carteira financeira e cobranças',
        'auditoria' => 'Trilha completa de auditoria',
        'chamados' => 'Central de chamados com SLA',
        'backups' => 'Back‑ups individuais automáticos',
    ];

    public function index(Request $request): View
    {
        $planos = app()->runningUnitTests()
            ? Plan::query()->where('is_active', true)->orderBy('price_monthly')->orderBy('id')->get()
            : Cache::remember(
                'plans:public:v1',
                now()->addMinutes(5),
                static fn () => Plan::query()->where('is_active', true)->orderBy('price_monthly')->orderBy('id')->get(),
            );

        $planoAtualId = $request->user()?->company?->plan_id;

        return view('plans', [
            'planos' => $planos,
            'planoAtualId' => $planoAtualId,
            'rotulosRecursos' => self::ROTULOS_RECURSOS,
        ]);
    }
}
