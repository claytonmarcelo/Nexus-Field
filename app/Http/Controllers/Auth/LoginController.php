<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ValidateSessionVersion;
use App\Support\SecurityLogger;
use App\Support\TenantContext;
use App\Support\UserContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureIsNotRateLimited($request, $credentials['email']);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            $this->registerFailedAttempt($request, $credentials['email']);

            throw ValidationException::withMessages([
                'email' => 'Credenciais inválidas.',
            ]);
        }

        RateLimiter::clear($this->throttleKey($request, $credentials['email']));
        RateLimiter::clear($this->backoffKey($request, $credentials['email']));

        $user = $request->user();

        if ($user->status !== 'active') {
            SecurityLogger::event('auth.login.inactive_user', ['email_hash' => hash('sha256', Str::lower($credentials['email']))], 'warning', $request);
            $this->reject($request, 'Este usuário está inativo.');
        }

        // Se o usuário tiver 2FA ativo, exige o segundo fator antes de abrir a sessão.
        if ($user->hasTwoFactorEnabled()) {
            $remember = $request->boolean('remember');
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put(TwoFactorController::PENDING_USER_KEY, $user->id);
            $request->session()->put(TwoFactorController::PENDING_REMEMBER_KEY, $remember);

            return redirect()->route('two-factor.challenge');
        }

        // Troca o ID da sessão após autenticar para impedir session fixation.
        $request->session()->regenerate();
        $request->session()->put(ValidateSessionVersion::SESSION_KEY, (int) ($user->session_version ?? 1));

        $user->forceFill(['last_login_at' => now()])->save();

        // Só a assinatura da empresa importa aqui; papéis e plano entram no
        // cache de identidade do primeiro clique autenticado.
        if (! UserContext::companyIsActive($user)) {
            SecurityLogger::event('auth.login.inactive_company', ['company_id' => $user->company_id], 'warning', $request);
            $this->reject($request, 'A assinatura desta empresa está inativa. Contate o suporte.');
        }

        TenantContext::resolveFromUser($user);
        SecurityLogger::event('auth.login.success', [], 'info', $request);

        if (! $user->isRoot() && $user->company?->isPendingPayment()) {
            return redirect()->route('billing.index');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        TenantContext::forget();

        // A saída volta para a vitrine: nenhum dado da sessão anterior deve
        // reassinar a tela seguinte, e o navegador recebe no-store no grupo web.
        return redirect()->route('welcome');
    }

    /** Derruba sessão e contexto do tenant antes de recusar o acesso. */
    private function reject(Request $request, string $message): never
    {
        Auth::logout();
        TenantContext::forget();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        throw ValidationException::withMessages([
            'email' => $message,
        ]);
    }

    private function throttleKey(Request $request, string $email): string
    {
        return Str::lower($email).'|'.$request->ip();
    }

    private function backoffKey(Request $request, string $email): string
    {
        return 'login-backoff:'.Str::lower($email).'|'.$request->ip();
    }

    private function registerFailedAttempt(Request $request, string $email): void
    {
        $key = $this->throttleKey($request, $email);
        $backoffKey = $this->backoffKey($request, $email);

        $strikes = RateLimiter::attempts($backoffKey) + 1;
        // Backoff exponencial: 60s -> 120s -> 240s -> 480s -> máx 900s (15 min)
        $decaySeconds = min(900, 60 * (2 ** max(0, $strikes - 5)));

        RateLimiter::hit($key, $decaySeconds);
        RateLimiter::hit($backoffKey, 1800);

        SecurityLogger::event('auth.login.failed', [
            'email_hash' => hash('sha256', Str::lower($email)),
            'attempts' => RateLimiter::attempts($key),
        ], $strikes >= 5 ? 'warning' : 'info', $request);
    }

    private function ensureIsNotRateLimited(Request $request, string $email): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey($request, $email), 5)) {
            return;
        }

        $seconds = RateLimiter::availableIn($this->throttleKey($request, $email));

        SecurityLogger::event('auth.login.throttled', [
            'email_hash' => hash('sha256', Str::lower($email)),
            'retry_after' => $seconds,
        ], 'warning', $request);

        throw ValidationException::withMessages([
            'email' => "Muitas tentativas. Aguarde {$seconds} segundos.",
        ]);
    }
}
