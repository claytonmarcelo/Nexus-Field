<?php

namespace App\Http\Middleware;

use App\Support\SecurityLogger;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garante revogação imediata de sessões antigas após troca/reset de senha ou
 * encerramento manual, mesmo quando `SESSION_DRIVER=cookie` (produção Vercel).
 */
class ValidateSessionVersion
{
    public const SESSION_KEY = 'nf_session_version';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $expectedVersion = (int) ($user->session_version ?? 1);
        $sessionVersion = $request->session()->get(self::SESSION_KEY);

        if ($sessionVersion === null) {
            $request->session()->put(self::SESSION_KEY, $expectedVersion);

            return $next($request);
        }

        if ((int) $sessionVersion !== $expectedVersion) {
            SecurityLogger::event('session.revoked_version_mismatch', [
                'expected_version' => $expectedVersion,
                'session_version' => $sessionVersion,
            ], 'warning', $request);

            Auth::logout();
            TenantContext::forget();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sua sessão foi encerrada por segurança. Faça login novamente.'], 401);
            }

            return redirect()->route('login')
                ->with('status', 'Sua sessão foi encerrada após alteração de segurança. Entre novamente.');
        }

        return $next($request);
    }
}
