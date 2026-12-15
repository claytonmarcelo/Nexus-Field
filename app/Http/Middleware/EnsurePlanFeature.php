<?php

namespace App\Http\Middleware;

use App\Support\PlanCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Isolamento estrito entre planos pagos: um módulo fora da lista `features`
 * do plano contratado é recusado no servidor, mesmo por acesso direto à URL.
 */
class EnsurePlanFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();

        if (PlanCatalog::allowsFeature($user, $feature)) {
            return $next($request);
        }

        $rotulo = PlanCatalog::featureLabel($feature);

        if ($request->expectsJson()) {
            return response()->json([
                'code' => 'FEATURE_NOT_IN_PLAN',
                'feature' => $feature,
                'message' => "O módulo {$rotulo} não está incluído no seu plano atual.",
            ], 403);
        }

        return redirect()
            ->route('billing.index')
            ->with('aviso', "O módulo {$rotulo} não está incluído no seu plano atual. Faça upgrade para liberar este recurso.");
    }
}
