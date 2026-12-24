<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ValidateSessionVersion;
use App\Models\User;
use App\Support\Auditor;
use App\Support\CryptoVault;
use App\Support\SecurityLogger;
use App\Support\TenantContext;
use App\Support\Totp;
use App\Support\UserContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Desafio 2FA (TOTP) no login e gerenciamento de 2FA no perfil do usuário.
 */
class TwoFactorController extends Controller
{
    public const PENDING_USER_KEY = 'nf_2fa_user_id';

    public const PENDING_REMEMBER_KEY = 'nf_2fa_remember';

    public function challenge(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has(self::PENDING_USER_KEY)) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $userId = $request->session()->get(self::PENDING_USER_KEY);

        if (! is_numeric($userId)) {
            return redirect()->route('login');
        }

        $key = '2fa:'.$userId.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'code' => "Muitas tentativas de verificação. Aguarde {$seconds} segundos.",
            ]);
        }

        $dados = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $user = User::query()->find((int) $userId);

        if ($user === null || ! $user->hasTwoFactorEnabled()) {
            $request->session()->forget([self::PENDING_USER_KEY, self::PENDING_REMEMBER_KEY]);

            return redirect()->route('login');
        }

        $code = trim((string) $dados['code']);
        $secret = CryptoVault::decrypt((string) $user->two_factor_secret);
        $valid = Totp::verify($secret, $code);

        if (! $valid) {
            $valid = $this->consumeRecoveryCode($user, $code);
        }

        if (! $valid) {
            RateLimiter::hit($key, 120);
            SecurityLogger::event('auth.2fa.failed', ['target_user_id' => $user->id], 'warning', $request);

            throw ValidationException::withMessages([
                'code' => 'Código de verificação inválido ou expirado.',
            ]);
        }

        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull(self::PENDING_REMEMBER_KEY, false);
        $request->session()->forget(self::PENDING_USER_KEY);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put(ValidateSessionVersion::SESSION_KEY, (int) ($user->session_version ?? 1));

        $user->forceFill(['last_login_at' => now()])->save();

        if (! UserContext::companyIsActive($user)) {
            Auth::logout();
            TenantContext::forget();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'code' => 'Acesso indisponível para esta conta. Contate o suporte.',
            ]);
        }

        TenantContext::resolveFromUser($user);
        SecurityLogger::event('auth.2fa.verified', ['target_user_id' => $user->id], 'info', $request);

        if (! $user->isRoot() && $user->company?->isPendingPayment()) {
            return redirect()->route('billing.index');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function enable(Request $request): RedirectResponse
    {
        $request->validate([
            'senha_atual' => ['required', 'current_password'],
        ], [
            'senha_atual.required' => 'Informe sua senha atual para gerar a chave 2FA.',
            'senha_atual.current_password' => 'A senha atual não confere.',
        ]);

        $user = $request->user();
        $secret = Totp::generateSecret();
        $recoveryCodes = Totp::generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => CryptoVault::encrypt($secret),
            'two_factor_recovery_codes' => CryptoVault::encrypt(json_encode($recoveryCodes, JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('profile.show')
            ->with('status', 'Segredo 2FA gerado. Escaneie ou cadastre a chave no seu autenticador e confirme o código.')
            ->with('two_factor_setup_secret', $secret)
            ->with('two_factor_setup_uri', Totp::otpAuthUri($user->email, $secret))
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $user = $request->user();

        if (blank($user->two_factor_secret)) {
            return redirect()->route('profile.show')->with('erro', 'Inicie a ativação do 2FA antes de confirmar.');
        }

        $secret = CryptoVault::decrypt((string) $user->two_factor_secret);

        if (! Totp::verify($secret, (string) $dados['code'])) {
            throw ValidationException::withMessages([
                'code' => 'Código TOTP inválido. Confira o relógio do autenticador e tente novamente.',
            ]);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        Auditor::gravar('2FA ativado', $user, [], sprintf('%s ativou autenticação em dois fatores (TOTP).', $user->name));
        SecurityLogger::event('auth.2fa.enabled', [], 'info', $request);

        return redirect()->route('profile.show')->with('status', 'Autenticação em dois fatores (2FA) ativada com sucesso.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();
        }

        return redirect()->route('profile.show')
            ->with('status', 'Configuração pendente do 2FA cancelada.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate([
            'senha_atual' => ['required', 'current_password'],
        ], [
            'senha_atual.required' => 'Informe sua senha atual para desativar o 2FA.',
            'senha_atual.current_password' => 'A senha atual não confere.',
        ]);

        $user = $request->user();
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        Auditor::gravar('2FA desativado', $user, [], sprintf('%s desativou autenticação em dois fatores.', $user->name));
        SecurityLogger::event('auth.2fa.disabled', [], 'warning', $request);

        return redirect()->route('profile.show')->with('status', 'Autenticação em dois fatores desativada.');
    }

    private function consumeRecoveryCode(User $user, string $input): bool
    {
        if (blank($user->two_factor_recovery_codes)) {
            return false;
        }

        $decoded = json_decode(CryptoVault::decrypt((string) $user->two_factor_recovery_codes), true);

        if (! is_array($decoded)) {
            return false;
        }

        $normalized = strtoupper(trim($input));

        foreach ($decoded as $index => $stored) {
            if (is_string($stored) && hash_equals(strtoupper($stored), $normalized)) {
                unset($decoded[$index]);
                $user->forceFill([
                    'two_factor_recovery_codes' => CryptoVault::encrypt(json_encode(array_values($decoded), JSON_THROW_ON_ERROR)),
                ])->save();

                return true;
            }
        }

        return false;
    }
}
