<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Pdo\Mysql;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // O link de recuperação de senha é gerado pelo broker fora do ciclo de
        // uma requisição HTTPS. Sem isto ele pode sair com http:// atrás do
        // proxy da Vercel e o e-mail chega com um link que não autentica.
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Em produção com TLS obrigatório ativo, impede o boot se o certificado CA não estiver configurado.
        if (
            $this->app->isProduction()
            && ! $this->app->runningInConsole()
            && config('database.default') === 'mysql'
            && config('database.connections.mysql.require_tls') === true
            && blank(config('database.connections.mysql.options.'.Mysql::ATTR_SSL_CA))
        ) {
            throw new RuntimeException('DB_REQUIRE_TLS está ativo, mas MYSQL_ATTR_SSL_CA não foi configurado.');
        }

        $this->configureRateLimiters();

        // O catálogo de permissões é a fonte da verdade do projeto (não existem
        // policies arquivo por arquivo). Aqui ele encontra o `@can` do Blade: a
        // tela esconde o botão que o usuário não pode usar. A recusa de verdade
        // continua no middleware `permission:` da rota — esconder botão não é
        // controle de acesso, é apenas higiene de interface.
        Gate::before(function (User $usuario, string $habilidade) {
            if (! str_contains($habilidade, '.')) {
                return null;
            }

            return $usuario->hasPermission($habilidade) ?: null;
        });

        // A notificação de recuperação que vem com o Laravel sai em inglês.
        // Aqui ela é reescrita em português, como toda a interface do produto.
        ResetPassword::toMailUsing(function ($notifiable, string $token) {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            $validade = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return (new MailMessage)
                ->subject('Código de recuperação de senha')
                ->greeting('Olá!')
                ->line('Recebemos uma solicitação para redefinir a senha da sua conta.')
                ->action('Redefinir senha', $url)
                ->line('Este link expira em '.$validade.' minutos. Se você não fez esta solicitação, ignore esta mensagem.');
        });
    }

    /**
     * Rate limiters em camadas (por usuário/empresa e por IP) para conter
     * abuso de rotas caras (exportações, relatórios, backups, uploads e webhooks).
     */
    private function configureRateLimiters(): void
    {
        RateLimiter::for('exports', static function (Request $request): Limit {
            $chave = $request->user() ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($chave);
        });

        RateLimiter::for('reports', static function (Request $request): Limit {
            $chave = $request->user() ? 'company:'.($request->user()->company_id ?? $request->user()->id) : 'ip:'.$request->ip();

            return Limit::perMinute(45)->by($chave);
        });

        RateLimiter::for('backups', static function (Request $request): Limit {
            $chave = $request->user() ? 'company:'.($request->user()->company_id ?? $request->user()->id) : 'ip:'.$request->ip();

            return Limit::perMinute(6)->by($chave);
        });

        RateLimiter::for('uploads', static function (Request $request): Limit {
            $chave = $request->user() ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($chave);
        });

        RateLimiter::for('webhooks', static function (Request $request): Limit {
            return Limit::perMinute(60)->by('webhook:'.$request->ip());
        });

        RateLimiter::for('web-global', static function (Request $request): Limit {
            $chave = $request->user() ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(180)->by($chave);
        });

        RateLimiter::for('auth-strict', static function (Request $request): Limit {
            return Limit::perMinute(10)->by('auth:'.$request->ip());
        });
    }
}
