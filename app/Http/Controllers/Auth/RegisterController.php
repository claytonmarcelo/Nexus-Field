<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Concerns\ReageARecusa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegistroRequest;
use App\Services\Auth\RegistradorDeAcesso;
use App\Services\Recusa;
use App\Support\Auditor;
use App\Support\SecurityLogger;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Casca HTTP do cadastro público de acesso. A regra vive em `RegistradorDeAcesso`. */
class RegisterController extends Controller
{
    use ReageARecusa;

    public function __construct(private readonly RegistradorDeAcesso $registrador) {}

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegistroRequest $request): RedirectResponse
    {
        $camposProibidos = array_values(array_intersect(
            array_keys($request->all()),
            ['role', 'roles', 'papeis', 'permissions', 'permissoes', 'is_root', 'company_id', 'status', 'subscription_status', 'plan_id'],
        ));
        if ($camposProibidos !== []) {
            SecurityLogger::event('rbac.escalation_attempt', [
                'action' => 'register.store',
                'blocked_fields' => $camposProibidos,
            ], 'warning', $request);
        }

        try {
            $usuario = $this->registrador->registrar($request->validated());
        } catch (Recusa $recusa) {
            return $this->recusar($recusa);
        }

        // O registro autentica de imediato, como em qualquer site: sessão nova,
        // identificador trocado e tenant resolvido antes do primeiro painel.
        Auth::login($usuario);
        $request->session()->regenerate();
        TenantContext::resolveFromUser($usuario);

        Auditor::gravar('conta criada', $usuario, [], 'Cadastro público de acesso (aguardando escolha e pagamento de plano).');

        return redirect()->route('billing.index')
            ->with('status', 'Conta criada! Escolha e pague um plano abaixo para liberar o acesso completo à plataforma.');
    }
}
