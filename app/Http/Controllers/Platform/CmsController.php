<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Support\Auditor;
use App\Support\PlanCatalog;
use App\Support\PreloaderCatalog;
use App\Support\SafeImageUpload;
use App\Support\SafeUrl;
use App\Support\SiteContent;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        'acesso' => 'Telas de Acesso & Preview',
        'preloader' => 'Preloader & Animações',
        'boas-vindas' => 'Boas-vindas & Apresentação',
        'precos' => 'Tabela de Preços',
        'rodape' => 'Rodapé & Identidade',
    ];

    public function index(Request $request): View
    {
        $aba = (string) $request->query('aba', 'acesso');
        if ($aba === 'aparencia') {
            $aba = 'acesso';
        }
        if (! array_key_exists($aba, self::ABAS)) {
            $aba = 'acesso';
        }

        $companyId = PreloaderCatalog::resolveCompanyId(TenantContext::id() ?? $request->user()?->company_id);

        $rotulos = [
            'brand_name' => 'Nome da marca', 'brand_tagline' => 'Slogan', 'primary_color' => 'Cor primária', 'logo_url' => 'Logo (URL ou data URL)',
            'auth_eyebrow' => 'Etiqueta (eyebrow)', 'auth_showcase_title' => 'Título da vitrine de acesso', 'auth_showcase_subtitle' => 'Subtítulo da vitrine',
            'auth_location' => 'Localização exibida', 'auth_cover_image' => 'Imagem de capa (URL)', 'auth_background_preset' => 'Preset de fundo',
            'auth_bg_mode' => 'Modo de fundo das telas de acesso', 'auth_bg_color_1' => 'Cor principal / sólida do fundo', 'auth_bg_color_2' => 'Cor final do degradê', 'auth_bg_angle' => 'Ângulo do degradê (°)',
            'auth_overlay' => 'Overlay (%)', 'auth_tone' => 'Tom',
            'emblem_visible' => 'Emblema visível', 'emblem_source' => 'Fonte do emblema', 'emblem_image' => 'Imagem do emblema (URL)', 'emblem_size' => 'Tamanho do emblema (px)',
            'emblem_opacity' => 'Opacidade do emblema (%)', 'emblem_align' => 'Alinhamento do emblema', 'emblem_align_v' => 'Alinhamento vertical do emblema', 'emblem_offset_x' => 'Deslocamento X', 'emblem_offset_y' => 'Deslocamento Y', 'emblem_rotate' => 'Rotação (graus)',
            'login_title' => 'Título do login', 'login_subtitle' => 'Subtítulo do login', 'register_title' => 'Título do cadastro', 'register_subtitle' => 'Subtítulo do cadastro',
            'forgot_title' => 'Título de recuperar senha', 'forgot_subtitle' => 'Subtítulo de recuperar senha', 'brand_logo_size' => 'Tamanho da logo (px)', 'brand_align' => 'Alinhamento da marca',
            'brand_offset_x' => 'Marca deslocamento X', 'brand_offset_y' => 'Marca deslocamento Y', 'brand_auth_position' => 'Posição da marca no acesso', 'brand_frame' => 'Moldura da marca',
            'hero_label' => 'Etiqueta', 'hero_title' => 'Título principal', 'hero_text' => 'Texto principal', 'hero_text_2' => 'Texto complementar',
            'hero_cta_primary' => 'Botão principal', 'hero_cta_secondary' => 'Botão secundário', 'show_stats' => 'Exibir estatísticas', 'show_steps' => 'Exibir passos', 'show_features' => 'Exibir recursos', 'show_presentation' => 'Exibir apresentação/governança', 'show_pricing' => 'Exibir preços na home', 'show_cta' => 'Exibir chamada final',
            'stats_text' => 'Estatísticas (uma por linha)', 'steps_text' => 'Passos (um por linha)', 'features_text' => 'Recursos (um por linha)',
            'presentation_eyebrow' => 'Apresentação: etiqueta', 'presentation_title' => 'Apresentação: título', 'presentation_subtitle' => 'Apresentação: subtítulo',
            'presentation_mission' => 'Missão', 'presentation_pillars' => 'Pilares (um por linha)', 'presentation_modules' => 'Módulos (um por linha)',
            'plans_label' => 'Etiqueta', 'plans_title' => 'Título', 'plans_text' => 'Texto', 'plans_annual_label' => 'Rótulo anual', 'plans_theme_color' => 'Cor do tema de preços',
            'plans_comparison_text' => 'Comparativo (texto)', 'plans_faq_text' => 'Perguntas frequentes (texto)',
            'footer_description' => 'Descrição do rodapé', 'footer_copyright' => 'Copyright', 'footer_credit' => 'Crédito', 'contact_email' => 'E-mail de contato',
            'contact_phone' => 'Telefone/WhatsApp', 'contact_address' => 'Endereço', 'contact_hours' => 'Horário de atendimento',
            'og_title' => 'OG/SEO: título', 'og_description' => 'OG/SEO: descrição', 'og_image' => 'OG: imagem (URL)',
        ];
        $campos = SiteContent::SECTIONS[$aba] ?? [];
        $longos = ['hero_text', 'hero_text_2', 'stats_text', 'steps_text', 'features_text', 'presentation_mission', 'presentation_pillars', 'presentation_modules', 'plans_text', 'plans_comparison_text', 'plans_faq_text', 'footer_description', 'og_description', 'auth_showcase_subtitle'];
        $toggles = ['show_stats', 'show_steps', 'show_features', 'show_presentation', 'show_pricing', 'show_cta', 'emblem_visible'];
        $opcoes = [
            'auth_background_preset' => [
                'padrao' => 'Esmeralda Profunda',
                'gradiente' => 'Aurora Verde',
                'floresta' => 'Floresta Densa',
                'ardosia' => 'Ardósia & Esmeralda',
                'escuro' => 'Ônix Sólido',
                'obsidiana' => 'Obsidiana Noturna',
                'claro' => 'Marfim Claro',
                'menta' => 'Menta Serena',
            ],
            'auth_bg_mode' => ['preset' => 'Preset do tema', 'solid' => 'Cor sólida', 'gradient' => 'Degradê personalizado'],
            'auth_tone' => ['auto' => 'Automático', 'escuro' => 'Sempre escuro', 'claro' => 'Sempre claro'],
            'emblem_source' => ['logo' => 'Automático', 'oficial' => 'Emblema N oficial', 'imagem' => 'Imagem exclusiva'],
            'emblem_align' => ['esquerda' => 'Esquerda', 'centro' => 'Centralizado', 'direita' => 'Direita'],
            'emblem_align_v' => ['topo' => 'Topo', 'centro' => 'Centro', 'base' => 'Base'],
            'brand_align' => ['esquerda' => 'Esquerda', 'centro' => 'Centralizado', 'direita' => 'Direita'],
            'brand_auth_position' => ['topo' => 'Topo da capa', 'centro' => 'Centro da capa', 'formulario' => 'Acima do formulário'],
            'brand_frame' => ['destaque' => 'Com moldura', 'nenhuma' => 'Sem moldura'],
        ];
        $uploads = ['acesso' => ['upload_logo' => 'Upload da logo', 'upload_cover' => 'Upload da capa', 'upload_emblem' => 'Upload do emblema'], 'rodape' => ['upload_logo' => 'Upload da logo', 'upload_og' => 'Upload da imagem OG']][$aba] ?? [];

        return view('platform.cms.index', [
            'aba' => $aba,
            'abas' => self::ABAS,
            'variantes' => PreloaderCatalog::VARIANTES,
            'preloader' => PreloaderCatalog::current($companyId, fresh: true),
            'site' => SiteContent::current($companyId, fresh: true),
            'rotulos' => $rotulos,
            'campos' => $campos,
            'longos' => $longos,
            'toggles' => $toggles,
            'uploads' => $uploads,
            'opcoes' => $opcoes,
            'planosCms' => $aba === 'precos' ? Plan::query()->orderBy('sort_order')->orderBy('id')->get() : collect(),
            'recursosPlanos' => PlanCatalog::FEATURES,
        ]);
    }

    public function updatePreloader(Request $request): RedirectResponse
    {
        $validado = $request->validate([
            'variant' => ['required', 'string', Rule::in(array_keys(PreloaderCatalog::VARIANTES))],
            'label' => ['required', 'string', 'max:120'],
            'show_brand' => ['nullable', 'boolean'],
            'enabled' => ['nullable', 'boolean'],
            'speed' => ['nullable', 'integer', 'min:25', 'max:200'],
            'logo_size' => ['nullable', 'integer', 'min:24', 'max:140'],
            'bg_mode' => ['nullable', 'string', Rule::in(['solid', 'gradient'])],
            'bg_color_1' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'bg_color_2' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'bg_angle' => ['nullable', 'integer', 'min:0', 'max:360'],
            'text_tone' => ['nullable', 'string', Rule::in(['light', 'dark'])],
            'emblem_size' => ['nullable', 'integer', 'min:80', 'max:500'],
            'auth_bg_mode' => ['nullable', 'string', Rule::in(['preset', 'solid', 'gradient'])],
            'auth_bg_color_1' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'auth_bg_color_2' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'auth_bg_angle' => ['nullable', 'integer', 'min:0', 'max:360'],
            'auth_tone' => ['nullable', 'string', Rule::in(['auto', 'escuro', 'claro'])],
        ]);

        $labelLimpa = trim((string) $validado['label']);
        if ($labelLimpa === '') {
            return back()->withErrors(['label' => 'Informe uma mensagem válida para o Preloader.'])->withInput();
        }

        $companyId = PreloaderCatalog::resolveCompanyId(TenantContext::id() ?? $request->user()?->company_id);
        abort_unless($companyId !== null, 403, 'Empresa não identificada para gravar a configuração.');

        $atual = PreloaderCatalog::current($companyId, fresh: true);
        $showBrand = $request->boolean('show_brand');
        $enabled = $request->boolean('enabled');

        PreloaderCatalog::save(
            $companyId,
            (string) $validado['variant'],
            $labelLimpa,
            $showBrand,
            $enabled,
            (int) ($validado['speed'] ?? $atual['speed']),
            (int) ($validado['logo_size'] ?? $atual['logo_size']),
            (string) ($validado['bg_mode'] ?? $atual['bg_mode']),
            (string) ($validado['bg_color_1'] ?? $atual['bg_color_1']),
            (string) ($validado['bg_color_2'] ?? $atual['bg_color_2']),
            (int) ($validado['bg_angle'] ?? $atual['bg_angle']),
            (string) ($validado['text_tone'] ?? $atual['text_tone']),
        );

        // Sincroniza tamanho da logo e fundo personalizado das telas de Login, Cadastro e Recuperar Senha.
        $authData = [];
        foreach (['emblem_size', 'auth_bg_mode', 'auth_bg_color_1', 'auth_bg_color_2', 'auth_bg_angle', 'auth_tone'] as $campoAuth) {
            if (array_key_exists($campoAuth, $validado) && $validado[$campoAuth] !== null) {
                $val = $validado[$campoAuth];
                if (in_array($campoAuth, ['auth_bg_color_1', 'auth_bg_color_2'], true)) {
                    $val = strtolower((string) $val);
                }
                $authData[$campoAuth] = (string) $val;
            }
        }
        if ($authData !== []) {
            SiteContent::save($companyId, $authData);
        }

        Auditor::gravar(
            'preloader atualizado',
            'CMS',
            ['variant' => [null, $validado['variant']], 'enabled' => [null, $enabled]],
            'Configuração do Preloader, logo e fundos das telas de acesso atualizada no CMS.',
        );

        return redirect()
            ->route('platform.cms.index', ['aba' => 'preloader'])
            ->with('status', 'Configuração do Preloader salva no banco e aplicada globalmente.');
    }

    /** Salva uma aba de conteúdo do site público (aparência, boas-vindas, preços ou rodapé). */
    public function updateSection(Request $request, string $secao): RedirectResponse
    {
        abort_unless(array_key_exists($secao, SiteContent::SECTIONS), 404);

        $regras = [];
        foreach (SiteContent::SECTIONS[$secao] as $campo) {
            $regras[$campo] = match (true) {
                in_array($campo, ['primary_color', 'plans_theme_color'], true) => [$campo === 'primary_color' ? 'required' : 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
                in_array($campo, ['auth_bg_color_1', 'auth_bg_color_2'], true) => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
                $campo === 'auth_bg_mode' => ['nullable', 'string', Rule::in(['preset', 'solid', 'gradient'])],
                $campo === 'auth_bg_angle' => ['nullable', 'integer', 'min:0', 'max:360'],
                in_array($campo, ['logo_url', 'auth_cover_image', 'emblem_image', 'og_image'], true) => [
                    'nullable',
                    'string',
                    'max:700000',
                    'regex:#^(https?://|data:image/(png|jpeg|webp);base64,)#',
                    static function (string $attribute, mixed $value, \Closure $fail): void {
                        if (! is_string($value) || trim($value) === '') {
                            return;
                        }
                        $trimmed = trim($value);
                        if (str_starts_with(strtolower($trimmed), 'data:')) {
                            if (! SafeImageUpload::validateDataUrl($trimmed, 700000)) {
                                $fail('A imagem informada em base64 é inválida ou não pertence aos formatos PNG, JPG ou WebP.');
                            }

                            return;
                        }
                        if (! SafeUrl::isSafe($trimmed)) {
                            $fail('A URL de imagem informada não é permitida (apenas endereços públicos HTTP/HTTPS).');
                        }
                    },
                ],
                $campo === 'contact_email' => ['nullable', 'email', 'max:160'],
                str_starts_with($campo, 'show_') || $campo === 'emblem_visible' => ['nullable', 'boolean'],
                in_array($campo, ['auth_overlay', 'emblem_size', 'emblem_opacity', 'emblem_offset_x', 'emblem_offset_y', 'emblem_rotate', 'brand_logo_size', 'brand_offset_x', 'brand_offset_y'], true) => ['nullable', 'integer', 'min:-360', 'max:1000'],
                str_ends_with($campo, '_text') || str_contains($campo, 'subtitle') || str_contains($campo, 'description') || str_contains($campo, 'mission') || str_contains($campo, 'pillars') || str_contains($campo, 'modules') => ['nullable', 'string', 'max:2000'],
                default => ['nullable', 'string', 'max:300'],
            };
        }
        $regras['upload_logo'] = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:512'];
        $regras['upload_cover'] = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:512'];
        $regras['upload_emblem'] = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:512'];
        $regras['upload_og'] = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:512'];
        $regras['remove_logo'] = ['nullable', 'boolean'];
        $regras['remove_cover'] = ['nullable', 'boolean'];
        $regras['remove_emblem'] = ['nullable', 'boolean'];
        $regras['remove_og'] = ['nullable', 'boolean'];
        if ($secao === 'precos') {
            $regras['planos'] = ['nullable', 'array'];
            $regras['planos.*.name'] = ['required', 'string', 'max:120'];
            $regras['planos.*.description'] = ['nullable', 'string', 'max:500'];
            $regras['planos.*.price_monthly'] = ['required', 'numeric', 'min:0', 'max:100000'];
            $regras['planos.*.is_active'] = ['nullable', 'boolean'];
            $regras['planos.*.sort_order'] = ['nullable', 'integer', 'min:0', 'max:999'];
        }
        $validado = $request->validate($regras);
        $planosEditados = $validado['planos'] ?? [];
        unset($validado['planos']);
        foreach ($planosEditados as $id => $dados) {
            Plan::query()->whereKey((int) $id)->update([
                'name' => $dados['name'],
                'description' => $dados['description'] ?? null,
                'price_monthly' => $dados['price_monthly'],
                'is_active' => ! empty($dados['is_active']),
                'sort_order' => (int) ($dados['sort_order'] ?? 0),
            ]);
        }
        // Remoção explícita de imagens antes do processamento de uploads.
        foreach (['remove_logo' => 'logo_url', 'remove_cover' => 'auth_cover_image', 'remove_emblem' => 'emblem_image', 'remove_og' => 'og_image'] as $flag => $campo) {
            if ($request->boolean($flag)) {
                $validado[$campo] = '';
            }
            unset($validado[$flag]);
        }
        // Upload vira data URL validada por magic bytes e re-encodada (sem SVG/EXIF/polyglot).
        foreach (['upload_logo' => 'logo_url', 'upload_cover' => 'auth_cover_image', 'upload_emblem' => 'emblem_image', 'upload_og' => 'og_image'] as $file => $campo) {
            if ($request->hasFile($file)) {
                $f = $request->file($file);
                $safeDataUrl = $f !== null ? SafeImageUpload::toSafeDataUrl($f, 524288) : null;
                if ($safeDataUrl === null) {
                    return back()->withErrors([$file => 'Arquivo de imagem inválido ou não permitido (somente PNG, JPG ou WebP reais).'])->withInput();
                }
                $validado[$campo] = $safeDataUrl;
            }
            unset($validado[$file]);
        }
        foreach (['show_stats', 'show_steps', 'show_features', 'show_presentation', 'show_pricing', 'show_cta', 'emblem_visible'] as $toggle) {
            if ($request->has($toggle)) {
                $validado[$toggle] = $request->boolean($toggle) ? '1' : '0';
            }
        }
        $validado = array_filter($validado, static fn ($v) => $v !== null);

        $companyId = PreloaderCatalog::resolveCompanyId(TenantContext::id() ?? $request->user()?->company_id);
        abort_unless($companyId !== null, 403, 'Empresa não identificada para gravar a configuração.');

        SiteContent::save($companyId, $validado);

        Auditor::gravar(
            'cms '.$secao.' atualizado',
            'CMS',
            [],
            'Conteúdo da aba '.$secao.' do CMS atualizado.',
        );

        return redirect()
            ->route('platform.cms.index', ['aba' => $secao === 'aparencia' ? 'acesso' : $secao])
            ->with('status', 'Conteúdo salvo no banco e aplicado no site público.');
    }

    public function restore(Request $request, string $secao): RedirectResponse
    {
        abort_unless($secao === 'preloader' || array_key_exists($secao, SiteContent::SECTIONS), 404);
        $companyId = PreloaderCatalog::resolveCompanyId(TenantContext::id() ?? $request->user()?->company_id);
        abort_unless($companyId !== null, 403);
        if ($secao === 'preloader') {
            PreloaderCatalog::restore($companyId);
        } else {
            SiteContent::restore($companyId, $secao);
        }
        Auditor::gravar('cms '.$secao.' restaurado', 'CMS', [], 'Padrões da aba '.$secao.' restaurados.');

        return redirect()->route('platform.cms.index', ['aba' => $secao === 'aparencia' ? 'acesso' : $secao])
            ->with('status', 'Padrões restaurados e publicados.');
    }

    /**
     * Preview embutido das telas de acesso dentro do CMS. Renderiza a view
     * real sem passar pelo middleware `guest` (que mandaria o usuário logado
     * ao dashboard), com formulários inertes só para visualização.
     */
    public function preview(Request $request, string $tela): Response
    {
        $view = match ($tela) {
            'login' => 'auth.login',
            'cadastro' => 'auth.register',
            'recuperar' => 'auth.forgot-password',
            default => abort(404),
        };

        $companyId = PreloaderCatalog::resolveCompanyId(TenantContext::id() ?? $request->user()?->company_id);

        return response()->view($view, [
            'preview' => true,
            'previewTema' => $request->query('tema') === 'claro' ? 'light' : 'dark',
            'site' => SiteContent::current($companyId, fresh: true),
        ]);
    }
}
