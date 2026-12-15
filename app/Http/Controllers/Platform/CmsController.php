<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Support\Auditor;
use App\Support\PreloaderCatalog;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Painel CMS & Site Público (`/cms?aba=preloader|aparencia|boas-vindas|precos|rodape`).
 * Controla a animação global do Preloader (9 variantes), mensagem, marca e
 * integra os atalhos de identidade, tabela de preços e telas de acesso.
 */
class CmsController extends Controller
{
    /** @var array<string, string> */
    private const ABAS = [
        'preloader' => 'Preloader & Animações',
        'aparencia' => 'Telas de Acesso & Preview',
        'boas-vindas' => 'Boas-vindas',
        'precos' => 'Tabela de Preços',
        'rodape' => 'Rodapé & Identidade',
    ];

    public function index(Request $request): View
    {
        $aba = (string) $request->query('aba', 'preloader');
        if (! array_key_exists($aba, self::ABAS)) {
            $aba = 'preloader';
        }

        $companyId = TenantContext::id() ?? $request->user()?->company_id;

        return view('platform.cms.index', [
            'aba' => $aba,
            'abas' => self::ABAS,
            'variantes' => PreloaderCatalog::VARIANTES,
            'preloader' => PreloaderCatalog::current($companyId),
        ]);
    }

    public function updatePreloader(Request $request): RedirectResponse
    {
        $validado = $request->validate([
            'variant' => ['required', 'string', Rule::in(array_keys(PreloaderCatalog::VARIANTES))],
            'label' => ['required', 'string', 'max:120'],
            'show_brand' => ['nullable', 'boolean'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        $companyId = TenantContext::id() ?? $request->user()?->company_id;
        abort_unless($companyId !== null, 403, 'Empresa não identificada para gravar a configuração.');

        $showBrand = $request->boolean('show_brand');
        $enabled = $request->boolean('enabled');

        PreloaderCatalog::save(
            $companyId,
            (string) $validado['variant'],
            (string) $validado['label'],
            $showBrand,
            $enabled,
        );

        Auditor::gravar(
            'preloader atualizado',
            'CMS',
            ['variant' => [null, $validado['variant']], 'enabled' => [null, $enabled]],
            'Configuração do Preloader & Animações atualizada no CMS.',
        );

        return redirect()
            ->route('platform.cms.index', ['aba' => 'preloader'])
            ->with('status', 'Configuração do Preloader salva no banco e aplicada globalmente.');
    }
}
