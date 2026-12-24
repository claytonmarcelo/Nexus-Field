<?php

namespace App\Http\Middleware;

use App\Support\SecurityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defesa em profundidade de origem (CSRF / Open Redirect):
 * 1) Em requisições mutáveis (POST, PUT, PATCH, DELETE), quando o cabeçalho
 *    `Origin` está presente, valida estritamente contra a origem atual ou a
 *    allowlist explícita de `config('cors.allowed_origins')` (bloqueia `null`
 *    e origens externas com 403 e log estruturado). Webhooks e cron ficam fora
 *    porque usam autenticação criptográfica própria (HMAC / CRON_SECRET).
 * 2) Remove `Referer` de origem externa para impedir que `back()` e
 *    `url()->previous()` (inclusive no 419) redirecionem para fora do sistema.
 */
class SanitizeReferer
{
    /** @var list<string> */
    private const MUTATING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(Request $request, Closure $next): Response
    {
        $origemAtual = $this->origem($request->getSchemeAndHttpHost());

        if ($this->deveValidarOrigin($request)) {
            $originHeader = $request->headers->get('origin');
            if ($originHeader !== null && trim($originHeader) !== '') {
                $origemRecebida = $this->origem(trim($originHeader));
                $permitida = $origemRecebida !== null && (
                    ($origemAtual !== null && hash_equals($origemAtual, $origemRecebida))
                    || $this->estaNaAllowlist($origemRecebida)
                );

                if (! $permitida) {
                    SecurityLogger::event('http.origin_mismatch', [
                        'origin' => mb_substr(trim($originHeader), 0, 120),
                        'expected_origin' => $origemAtual,
                    ], 'warning', $request);

                    if ($request->expectsJson()) {
                        return response()->json([
                            'message' => 'Origem da requisição não autorizada.',
                        ], 403);
                    }

                    abort(403, 'Origem da requisição não autorizada.');
                }
            }
        }

        $referer = $request->headers->get('referer');

        if ($referer === null || $referer === '') {
            return $next($request);
        }

        $origemReferer = $this->origem($referer);

        if ($origemAtual === null || $origemReferer === null || ! hash_equals($origemAtual, $origemReferer)) {
            $request->headers->remove('referer');
        }

        return $next($request);
    }

    private function deveValidarOrigin(Request $request): bool
    {
        if (! in_array($request->method(), self::MUTATING_METHODS, true)) {
            return false;
        }

        return ! $request->is('webhooks/payments/*', 'cron/schedule');
    }

    private function estaNaAllowlist(string $origemNormalizada): bool
    {
        $allowlist = (array) config('cors.allowed_origins', []);
        foreach ($allowlist as $item) {
            if (! is_string($item)) {
                continue;
            }
            $normalizada = $this->origem(trim($item));
            if ($normalizada !== null && hash_equals($normalizada, $origemNormalizada)) {
                return true;
            }
        }

        return false;
    }

    /** Devolve `esquema://host:porta` normalizado, ou null para URL relativa/inválida. */
    private function origem(string $url): ?string
    {
        $partes = parse_url($url);

        if ($partes === false || ! isset($partes['scheme'], $partes['host'])) {
            return null;
        }

        $esquema = strtolower($partes['scheme']);

        if (! in_array($esquema, ['http', 'https'], true)) {
            return null;
        }

        $porta = $partes['port'] ?? ($esquema === 'https' ? 443 : 80);

        return $esquema.'://'.strtolower($partes['host']).':'.$porta;
    }
}
