<?php

use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsurePlanFeature;
use App\Http\Middleware\EnsureRoot;
use App\Http\Middleware\EnsureSubscriptionAccess;
use App\Http\Middleware\NoStore;
use App\Http\Middleware\ResolveCompany;
use App\Http\Middleware\SanitizeReferer;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SecurityTelemetry;
use App\Http\Middleware\TrustCloudflareIp;
use App\Http\Middleware\ValidateSessionVersion;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

// No console, o callback de middleware roda antes do bootstrapper que registra
// o repositório de configuração. O arquivo de config é a única camada autorizada
// a ler env(); aqui apenas consumimos o array que ele devolve.
$deploy = require __DIR__.'/../config/deploy.php';

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) use ($deploy): void {
        $trustedHosts = $deploy['trusted_hosts'];
        $middleware->trustHosts(at: $trustedHosts !== [] ? $trustedHosts : null);

        // Só os proxies declarados em config/deploy.php podem reescrever o IP e
        // o esquema da requisição. Com a lista vazia, X-Forwarded-* é ignorado.
        $middleware->trustProxies(
            at: $deploy['trusted_proxies'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Aceita CF-Connecting-IP somente quando CLOUDFLARE_PROXY_ENABLED=true
        // e houver prova de confiança (X-CF-Origin-Verify ou TRUSTED_PROXIES).
        $middleware->append(TrustCloudflareIp::class);

        // O cron da Vercel precisa funcionar mesmo durante manutenção.
        $middleware->preventRequestsDuringMaintenance(except: ['cron/schedule']);

        // Webhooks de pagamento são autenticados por assinatura HMAC, nunca por cookie CSRF.
        $middleware->validateCsrfTokens(except: ['webhooks/payments/*']);

        $middleware->web(append: [
            ValidateSessionVersion::class,
            ResolveCompany::class,
            // Toda resposta da web carrega os cabeçalhos de não guardar: o
            // formulário de entrada e as telas autenticadas não podem voltar do
            // bfcache com o que a sessão anterior tinha escrito.
            NoStore::class,
        ]);

        // A barreira do Referer entra antes da validação de CSRF: o 419 também
        // renderiza `url()->previous()`, e não pode herdar um destino externo.
        // Os cabeçalhos envolvem a resposta inteira, inclusive páginas de erro.
        $middleware->web(prepend: [
            SecurityTelemetry::class,
            SanitizeReferer::class,
            SecurityHeaders::class,
        ]);

        // O tenant tem de existir antes de a rota trocar o parâmetro por modelo:
        // sem essa ordem o CompanyScope ainda está cego durante o SubstituteBindings
        // e a ficha de um registro de outra empresa abre normal.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveCompany::class,
        );

        $middleware->alias([
            'permission' => EnsurePermission::class,
            'plan.feature' => EnsurePlanFeature::class,
            'root' => EnsureRoot::class,
            'subscribed' => EnsureSubscriptionAccess::class,
            'company' => ResolveCompany::class,
        ]);

        // Painel só com login: visitante em rota protegida vai para a tela de
        // acesso; quem já está autenticado não volta às telas guest.
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

// Em Container Runtime o diretório da imagem é somente leitura. Logs, views
// compiladas e arquivos temporários passam a viver em /tmp.
if ($storagePath = $deploy['storage_path']) {
    $app->useStoragePath($storagePath);
}

return $app;
