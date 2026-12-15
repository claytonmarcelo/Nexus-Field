<?php

namespace App\Http\Middleware;

use App\Support\PlanCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Regra máxima de acesso: contas novas (ou inadimplentes/expiradas) sem
 * assinatura ativa não podem navegar por nenhum módulo operacional até
 * contratarem e confirmarem o pagamento de um plano.
 */
class EnsureSubscriptionAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (PlanCatalog::hasOperationalAccess($user)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'code' => 'SUBSCRIPTION_REQUIRED',
                'message' => 'Escolha e pague um plano para liberar o acesso à plataforma.',
            ], 402);
        }

        return redirect()
            ->route('billing.index')
            ->with('aviso', 'Sua conta está com acesso limitado. Escolha e pague um plano para liberar os módulos do sistema.');
    }
}
