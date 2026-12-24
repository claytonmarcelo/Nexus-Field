<?php

namespace App\Http\Middleware;

use App\Support\SecurityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve o IP real do visitante quando o tráfego passa pela Cloudflare
 * (`CF-Connecting-IP`), mantendo proteção estrita contra falsificação de IP:
 *
 * 1. Desativado por padrão (`CLOUDFLARE_PROXY_ENABLED=false`) enquanto o site
 *    estiver exclusivamente em `*.vercel.app` — nesse modo o cabeçalho é ignorado.
 * 2. Quando ativado, exige prova de confiança antes de aceitar o cabeçalho:
 *    - Se `CLOUDFLARE_ORIGIN_SECRET` estiver definido, valida o cabeçalho
 *      `X-CF-Origin-Verify` (ou `CLOUDFLARE_ORIGIN_HEADER`) com `hash_equals()`.
 *    - Caso contrário, exige que `REMOTE_ADDR` pertença explicitamente à lista
 *      `TRUSTED_PROXIES`.
 * 3. Rejeita IPs inválidos, privados, de loopback ou não especificados.
 */
class TrustCloudflareIp
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('deploy.cloudflare.enabled', false)) {
            return $next($request);
        }

        $cfIp = trim((string) $request->headers->get('CF-Connecting-IP', ''));
        if ($cfIp === '') {
            return $next($request);
        }

        if (! $this->isPublicIp($cfIp)) {
            return $next($request);
        }

        $originSecret = (string) config('deploy.cloudflare.origin_secret', '');
        $originHeader = (string) config('deploy.cloudflare.origin_header', 'X-CF-Origin-Verify');

        if ($originSecret !== '') {
            $providedSecret = (string) $request->headers->get($originHeader, '');
            $confiado = $providedSecret !== '' && hash_equals($originSecret, $providedSecret);
        } else {
            $confiado = $request->isFromTrustedProxy();
        }

        if (! $confiado) {
            SecurityLogger::event('proxy.cf_spoof_attempt', [
                'cf_ip' => $cfIp,
                'has_origin_secret' => $originSecret !== '',
            ], 'warning', $request);

            return $next($request);
        }

        $request->server->set('REMOTE_ADDR', $cfIp);
        $request->headers->set('X-Forwarded-For', $cfIp);

        return $next($request);
    }

    private function isPublicIp(string $ip): bool
    {
        if ($ip === '0.0.0.0' || $ip === '::' || $ip === '127.0.0.1' || $ip === '::1') {
            return false;
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }
}
