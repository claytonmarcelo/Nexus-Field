<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de defesa em profundidade. O nginx da Vercel já entrega alguns
 * deles, mas a aplicação não pode depender de configuração de proxy — sempre
 * que respondida diretamente (teste, container, servidor local), sai protegida.
 */
class SecurityHeaders
{
    /** @var array<string, string> */
    private const CABECALHOS = [
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
        'X-Permitted-Cross-Domain-Policies' => 'none',
        'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(self), payment=()',
        'Content-Security-Policy' => "default-src 'self'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'; object-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data:",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::CABECALHOS as $nome => $valor) {
            $response->headers->set($nome, $valor);
        }

        // Remove cabeçalhos que revelam versão de runtime ou servidor.
        $response->headers->remove('X-Powered-By');
        $response->headers->remove('Server');

        // Preview do CMS embute as telas de acesso em iframe da mesma origem.
        if ($request->routeIs('platform.cms.preview')) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
            $response->headers->set(
                'Content-Security-Policy',
                str_replace("frame-ancestors 'none'", "frame-ancestors 'self'", self::CABECALHOS['Content-Security-Policy']),
            );
        }

        // HSTS só faz sentido em HTTPS: em HTTP o navegador ignoraria a diretiva,
        // e marcá-la aqui poderia trancar um ambiente local num esquema errado.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=63072000; includeSubDomains; preload');
        }

        return $response;
    }
}
