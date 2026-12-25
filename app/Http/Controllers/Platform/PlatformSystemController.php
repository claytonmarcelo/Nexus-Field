<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Pdo\Mysql;
use Throwable;

/**
 * Telas administrativas exclusivas da conta raiz na seção Plataforma:
 * - Mapa de Rotas do Sistema (com permissões, módulos de plano e filtros)
 * - Status do Sistema & Saúde (banco, latência, TLS, cache, webhooks e métricas)
 */
class PlatformSystemController extends Controller
{
    public function routes(Request $request): View
    {
        $busca = mb_strtolower(trim((string) $request->query('q', '')));
        $grupoFiltro = trim((string) $request->query('grupo', ''));

        $todas = collect(Route::getRoutes()->getRoutes())
            ->map(function (RoutingRoute $rota): array {
                $metodos = array_values(array_diff($rota->methods(), ['HEAD']));
                $middlewares = $rota->gatherMiddleware();
                $permissoes = [];
                $recursoPlano = null;
                $exigeRoot = in_array('root', $middlewares, true);
                $exigeAssinatura = in_array('subscribed', $middlewares, true);
                $exigeAuth = in_array('auth', $middlewares, true);

                foreach ($middlewares as $mw) {
                    if (! is_string($mw)) {
                        continue;
                    }
                    if (str_starts_with($mw, 'permission:')) {
                        $permissoes[] = substr($mw, strlen('permission:'));
                    } elseif (str_starts_with($mw, 'plan.feature:')) {
                        $recursoPlano = substr($mw, strlen('plan.feature:'));
                    }
                }

                $uri = $rota->uri();
                $grupo = match (true) {
                    $exigeRoot || str_starts_with($uri, 'plataforma') || str_starts_with($uri, 'sistema/') => 'Plataforma (Conta Raiz)',
                    ! $exigeAuth => 'Públicas & Webhooks',
                    str_starts_with($uri, 'perfil') || $uri === 'logout' => 'Autenticação & Perfil',
                    str_starts_with($uri, 'assinatura') => 'Assinatura & Planos',
                    str_starts_with($uri, 'ordens') || str_starts_with($uri, 'visitas') || str_starts_with($uri, 'gps') || str_starts_with($uri, 'chamados') || str_starts_with($uri, 'agenda') || str_starts_with($uri, 'estoque') || str_starts_with($uri, 'financeiro') => 'Operação & Campo',
                    default => 'Gestão & Cadastros',
                };

                return [
                    'methods' => $metodos === [] ? ['GET'] : $metodos,
                    'uri' => '/'.ltrim($uri, '/'),
                    'name' => (string) ($rota->getName() ?: '—'),
                    'grupo' => $grupo,
                    'permissoes' => $permissoes,
                    'recurso' => $recursoPlano,
                    'root' => $exigeRoot,
                    'subscribed' => $exigeAssinatura,
                    'auth' => $exigeAuth,
                ];
            })
            ->sortBy(['grupo', 'uri'])
            ->values();

        $gruposDisponiveis = $todas->pluck('grupo')->unique()->values()->all();

        $filtradas = $todas->filter(function (array $item) use ($busca, $grupoFiltro): bool {
            if ($grupoFiltro !== '' && $item['grupo'] !== $grupoFiltro) {
                return false;
            }

            if ($busca === '') {
                return true;
            }

            $alvo = mb_strtolower($item['uri'].' '.$item['name'].' '.implode(' ', $item['permissoes']).' '.($item['recurso'] ?? ''));

            return str_contains($alvo, $busca);
        })->values();

        $resumo = [
            'total' => $todas->count(),
            'publicas' => $todas->where('auth', false)->count(),
            'protegidas_permissao' => $todas->filter(fn (array $r): bool => $r['permissoes'] !== [])->count(),
            'protegidas_plano' => $todas->filter(fn (array $r): bool => $r['recurso'] !== null)->count(),
            'exclusivas_raiz' => $todas->where('root', true)->count(),
        ];

        return view('platform.routes.index', [
            'rotas' => $filtradas,
            'grupos' => $gruposDisponiveis,
            'grupoAtual' => $grupoFiltro,
            'busca' => (string) $request->query('q', ''),
            'resumo' => $resumo,
        ]);
    }

    public function status(): View
    {
        $inicio = microtime(true);
        $bancoOk = false;
        $latenciaMs = null;

        try {
            DB::select('SELECT 1');
            $bancoOk = true;
            $latenciaMs = (int) round((microtime(true) - $inicio) * 1000);
        } catch (Throwable) {
            $bancoOk = false;
        }

        $conexao = (string) config('database.default');
        $sslCa = config('database.connections.'.$conexao.'.options.'.Mysql::ATTR_SSL_CA);

        $metricas = [
            'empresas_ativas' => Company::query()->where('status', 'active')->count(),
            'empresas_pendentes' => Company::query()->where('status', 'pending_payment')->count(),
            'empresas_suspensas' => Company::query()->whereIn('status', ['suspended', 'inactive'])->count(),
            'usuarios_ativos' => User::query()->where('status', 'active')->count(),
            'usuarios_com_2fa' => Schema::hasColumn('users', 'two_factor_confirmed_at')
                ? User::query()->whereNotNull('two_factor_confirmed_at')->count()
                : 0,
            'planos_ativos' => Plan::query()->where('is_active', true)->count(),
            'webhooks_total' => WebhookEvent::query()->count(),
            'webhooks_erro' => WebhookEvent::query()->whereIn('status', ['failed', 'not_found'])->count(),
        ];

        $ambiente = [
            'app_env' => (string) config('app.env'),
            'app_debug' => (bool) config('app.debug'),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'db_connection' => $conexao,
            'db_tls' => filled($sslCa),
            'session_driver' => (string) config('session.driver'),
            'session_secure' => (bool) config('session.secure'),
            'cache_store' => (string) config('cache.default'),
            'queue_connection' => (string) config('queue.default'),
            'payment_gateway' => (string) config('services.payments.gateway', 'sandbox'),
        ];

        return view('platform.status.index', [
            'bancoOk' => $bancoOk,
            'latenciaMs' => $latenciaMs,
            'metricas' => $metricas,
            'ambiente' => $ambiente,
        ]);
    }

    public function security(): View
    {
        $cfAtivo = (bool) config('deploy.cloudflare.enabled', false);
        $cfSegredo = filled(config('deploy.cloudflare.origin_secret'));
        $cfEstado = match (true) {
            $cfAtivo && $cfSegredo => 'Ativo ('.config('deploy.cloudflare.origin_header', 'X-CF-Origin-Verify').')',
            $cfAtivo => 'Ativo (TRUSTED_PROXIES)',
            default => 'Pronto (aguardando domínio próprio)',
        };

        $defesas = [
            ['nome' => 'Headers HTTP (DENY, CSP, HSTS, Permissions‑Policy)', 'estado' => 'Ativo'],
            ['nome' => 'Proxy Cloudflare anti‑spoofing (CF‑Connecting‑IP)', 'estado' => $cfEstado],
            ['nome' => 'Blindagem global Zero Trust (todos os cargos)', 'estado' => 'Ativo (Raiz, Admin, Gestor, Técnico e Cliente)'],
            ['nome' => 'Isolamento multiempresa (CompanyScope + ResolveCompany)', 'estado' => 'Ativo'],
            ['nome' => 'Revogação global de sessões (session_version)', 'estado' => 'Ativo'],
            ['nome' => 'Criptografia versionada (AES‑256‑GCM / CryptoVault)', 'estado' => (string) config('security.crypto.key_version', 'v1')],
            ['nome' => 'Webhook HMAC + Anti‑replay + Limite de payload', 'estado' => ((int) config('security.webhook.max_payload_bytes', 262144) / 1024).' KB'],
            ['nome' => 'Proteção anti‑SSRF (SafeUrl) e EXIF‑strip em logos', 'estado' => 'Ativo'],
            ['nome' => 'Backoff exponencial no login e 2FA (TOTP)', 'estado' => 'Ativo'],
            ['nome' => 'Auditoria imutável (append‑only) com máscara LGPD', 'estado' => 'Ativo'],
        ];

        $auditorias = AuditLog::query()
            ->withoutGlobalScopes()
            ->latest('created_at')
            ->limit(12)
            ->get();

        return view('platform.security.index', [
            'defesas' => $defesas,
            'auditorias' => $auditorias,
        ]);
    }
}
