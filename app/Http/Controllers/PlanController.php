<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Support\PlanCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(Request $request): View
    {
        $planos = app()->runningUnitTests()
            ? Plan::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('price_monthly')
                ->orderBy('id')
                ->get()
            : Cache::remember(
                'plans:public:v1',
                now()->addMinutes(5),
                static fn () => PlanCatalog::ensureCommercialPlans(),
            );

        if ($planos->isEmpty() && ! app()->runningUnitTests()) {
            $planos = PlanCatalog::ensureCommercialPlans();
        }

        $planoAtualId = $request->user()?->company?->plan_id;

        return view('plans', [
            'planos' => $planos,
            'planoAtualId' => $planoAtualId,
        ]);
    }
}
