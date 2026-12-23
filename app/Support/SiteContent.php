<?php

namespace App\Support;

use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Conteúdo editável do site público (CMS): identidade, boas-vindas, preços e
 * rodapé. Persiste em `company_settings` da empresa da conta raiz — mesmo
 * padrão do Preloader — e as telas públicas leem daqui com fallback para os
 * textos atuais quando nada foi salvo.
 */
final class SiteContent
{
    private static array $memo = [];

    public const CACHE_KEY = 'cms:site:config:v1';

    /** Defaults = textos atuais das views públicas/auth. @var array<string, string> */
    public const DEFAULTS = [
        // Aparência & marca
        'brand_name' => 'NEXUS-FIELD',
        'primary_color' => '#1c6b28',
        'logo_url' => '',
        'login_title' => 'Bem-vindo de volta',
        'login_subtitle' => 'Acesse com seu e-mail e senha para continuar.',
        // Boas-vindas
        'hero_label' => 'Plataforma operacional de campo',
        'hero_title' => 'Gestão de campo sem planilhas paralelas',
        'hero_text' => 'Ordens, chamados, agenda técnica, check-in com GPS, estoque e financeiro trabalhando na mesma base.',
        'hero_text_2' => 'A equipe registra o atendimento em campo e a gestão acompanha prazos, indicadores e histórico sem retrabalho.',
        // Preços & planos
        'plans_label' => 'Planos e capacidade',
        'plans_title' => 'Capacidade alinhada à sua operação',
        'plans_text' => 'Escolha o plano que corresponde ao porte da sua equipe. Os módulos contratados são liberados automaticamente após a confirmação do pagamento.',
        // Rodapé & contato
        'footer_copyright' => '© 2026 NEXUS-FIELD',
        'footer_credit' => 'Desenvolvido por Clayton Marcelo',
        'contact_email' => '',
        'contact_phone' => '',
        // Telas de Acesso & Preview (equivalente ao CMS do Nexus Control)
        'brand_tagline' => 'Gestão de operações em campo',
        'auth_eyebrow' => 'Plataforma operacional de campo',
        'auth_showcase_title' => 'Gestão de campo sem planilhas paralelas',
        'auth_showcase_subtitle' => 'Do chamado ao fechamento financeiro, tudo registrado em um só lugar.',
        'auth_location' => '',
        'auth_cover_image' => '',
        'auth_background_preset' => 'padrao',
        'auth_bg_mode' => 'preset',
        'auth_bg_color_1' => '#05160c',
        'auth_bg_color_2' => '#000000',
        'auth_bg_angle' => '160',
        'auth_overlay' => '40',
        'auth_tone' => 'escuro',
        'emblem_visible' => '1',
        'emblem_source' => 'logo',
        'emblem_image' => '',
        'emblem_size' => '340',
        'emblem_opacity' => '100',
        'emblem_align' => 'centro',
        'emblem_align_v' => 'centro',
        'emblem_offset_x' => '0',
        'emblem_offset_y' => '0',
        'emblem_rotate' => '0',
        'register_title' => 'Criar conta',
        'register_subtitle' => 'Crie seu acesso. A empresa é configurada depois, dentro do painel.',
        'forgot_title' => 'Recuperar senha',
        'forgot_subtitle' => 'Informe seu e-mail e enviaremos um link seguro para criar uma nova senha.',
        'brand_logo_size' => '34',
        'brand_align' => 'esquerda',
        'brand_offset_x' => '0',
        'brand_offset_y' => '0',
        'brand_auth_position' => 'topo',
        'brand_frame' => 'destaque',
        // Boas-vindas & Apresentação
        'hero_cta_primary' => 'Começar agora',
        'hero_cta_secondary' => 'Ver planos',
        'show_stats' => '1',
        'show_steps' => '1',
        'show_features' => '1',
        'show_presentation' => '1',
        'show_pricing' => '1',
        'show_cta' => '1',
        'stats_text' => "Ordens e chamados | histórico completo\nAgenda técnica | sem conflito de janelas\nCheck-in GPS | chegada validada no local\nEstoque e financeiro | na mesma base",
        'steps_text' => "Chamado aberto com prioridade e SLA\nOrdem emitida e priorizada na fila\nTécnico escalado na janela certa\nCheck-in validado no endereço\nPeças baixadas do estoque\nFechamento e lançamento financeiro",
        'features_text' => "Ordens de serviço | Abertura, execução e encerramento com histórico completo.\nChamados | Fila por urgência e prazo, vinculada à ordem.\nAgenda | Compromissos por técnico sem conflito.\nCheck-in e GPS | Chegada e saída com verificação de raio.\nEstoque | Saldo central, carga do técnico e consumo na ordem.\nFinanceiro e relatórios | Contas a receber e indicadores de SLA e caixa.",
        'presentation_eyebrow' => 'Apresentação',
        'presentation_title' => 'Um sistema, ponta a ponta',
        'presentation_subtitle' => 'Operação, estoque, financeiro e governança na mesma base.',
        'presentation_mission' => 'Cada módulo usa a mesma base de dados, com permissões por papel e recursos conforme o plano.',
        'presentation_pillars' => "Autorização | Permissão por papel e por plano, validada no servidor.\nIsolamento | Cada empresa no seu contexto, dados separados.\nSessão | Acesso protegido, senhas somente com hash.\nRastreabilidade | Auditoria de alterações críticas.",
        'presentation_modules' => "Operação | Ordens, chamados, agenda e campo.\nEstoque | Saldo, carga e consumo.\nFinanceiro | Recebíveis, pagamentos e relatórios.",
        // Tabela de Preços
        'plans_annual_label' => 'Anual',
        'plans_theme_color' => '#1c6b28',
        'plans_comparison_text' => "Usuários e técnicos | conforme o plano\nOrdens por mês | conforme o plano\nMódulos liberados | conforme o plano\nLiberação | automática após pagamento",
        'plans_faq_text' => "Como a liberação acontece? | Automaticamente após a confirmação do pagamento.\nPosso trocar de plano? | Sim, pelo painel de assinatura.\nOs módulos mudam por plano? | Sim, conforme os recursos contratados.",
        // Rodapé & Identidade / OG
        'footer_description' => 'Gestão de operações em campo com ordens, chamados, agenda, GPS, estoque e financeiro.',
        'contact_address' => '',
        'contact_hours' => '',
        'og_title' => 'NEXUS-FIELD — Gestão de operações em campo',
        'og_description' => 'Ordens, chamados, agenda técnica, check-in com GPS, estoque e financeiro em uma única plataforma.',
        'og_image' => '',
    ];

    /** Campos por aba do CMS. @var array<string, list<string>> */
    public const SECTIONS = [
        'acesso' => ['brand_name', 'brand_tagline', 'primary_color', 'logo_url', 'auth_eyebrow', 'auth_showcase_title', 'auth_showcase_subtitle', 'auth_location', 'auth_cover_image', 'auth_background_preset', 'auth_bg_mode', 'auth_bg_color_1', 'auth_bg_color_2', 'auth_bg_angle', 'auth_overlay', 'auth_tone', 'emblem_visible', 'emblem_source', 'emblem_image', 'emblem_size', 'emblem_opacity', 'emblem_align', 'emblem_align_v', 'emblem_offset_x', 'emblem_offset_y', 'emblem_rotate', 'login_title', 'login_subtitle', 'register_title', 'register_subtitle', 'forgot_title', 'forgot_subtitle', 'brand_logo_size', 'brand_align', 'brand_offset_x', 'brand_offset_y', 'brand_auth_position', 'brand_frame'],
        'aparencia' => ['brand_name', 'primary_color', 'logo_url', 'login_title', 'login_subtitle'],
        'boas-vindas' => ['hero_label', 'hero_title', 'hero_text', 'hero_text_2', 'hero_cta_primary', 'hero_cta_secondary', 'show_stats', 'show_steps', 'show_features', 'show_presentation', 'show_pricing', 'show_cta', 'stats_text', 'steps_text', 'features_text', 'presentation_eyebrow', 'presentation_title', 'presentation_subtitle', 'presentation_mission', 'presentation_pillars', 'presentation_modules'],
        'precos' => ['plans_label', 'plans_title', 'plans_text', 'plans_annual_label', 'plans_theme_color', 'plans_comparison_text', 'plans_faq_text'],
        'rodape' => ['brand_name', 'brand_tagline', 'footer_description', 'footer_copyright', 'footer_credit', 'contact_email', 'contact_phone', 'contact_address', 'contact_hours', 'logo_url', 'og_title', 'og_description', 'og_image'],
    ];

    private static function key(string $field): string
    {
        return 'cms_site_'.$field;
    }

    /** Empresa dona do conteúdo público: a da conta raiz. */
    public static function ownerCompanyId(): ?int
    {
        try {
            if (! SchemaCache::hasTable('users')) {
                return null;
            }

            return Cache::remember(self::CACHE_KEY.':owner', 3600, static function (): ?int {
                $id = User::query()->where('is_root', true)->value('company_id');

                return $id !== null ? (int) $id : null;
            });
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string, string> */
    public static function current(?int $companyId = null, bool $fresh = false): array
    {
        $id = $companyId ?? TenantContext::id() ?? self::ownerCompanyId();

        if ($id === null) {
            return self::DEFAULTS;
        }

        if (! $fresh && isset(self::$memo[$id])) {
            return self::$memo[$id];
        }

        $loader = static function () use ($id): array {
            $keys = array_map(self::key(...), array_keys(self::DEFAULTS));
            $rows = CompanySetting::query()->anyCompany()
                ->where('company_id', $id)
                ->whereIn('key', $keys)
                ->pluck('value', 'key');

            $config = self::DEFAULTS;
            foreach (self::DEFAULTS as $field => $default) {
                $raw = $rows[self::key($field)] ?? null;
                // Aceita o formato ['value' => x] (Settings) e string crua (Preloader).
                $value = is_array($raw) ? ($raw['value'] ?? null) : $raw;
                if (is_string($value) && trim($value) !== '') {
                    $config[$field] = $value;
                } elseif (is_string($value) && $default === '') {
                    $config[$field] = '';
                }
            }

            if (! preg_match('/^#[0-9a-fA-F]{6}$/', $config['primary_color'])) {
                $config['primary_color'] = self::DEFAULTS['primary_color'];
            }
            if (! in_array($config['auth_bg_mode'], ['preset', 'solid', 'gradient'], true)) {
                $config['auth_bg_mode'] = self::DEFAULTS['auth_bg_mode'];
            }
            if (! preg_match('/^#[0-9a-fA-F]{6}$/', $config['auth_bg_color_1'])) {
                $config['auth_bg_color_1'] = self::DEFAULTS['auth_bg_color_1'];
            }
            if (! preg_match('/^#[0-9a-fA-F]{6}$/', $config['auth_bg_color_2'])) {
                $config['auth_bg_color_2'] = self::DEFAULTS['auth_bg_color_2'];
            }
            $config['auth_bg_color_1'] = strtolower($config['auth_bg_color_1']);
            $config['auth_bg_color_2'] = strtolower($config['auth_bg_color_2']);
            $config['auth_bg_angle'] = (string) max(0, min(360, (int) $config['auth_bg_angle']));

            return $config;
        };

        try {
            if ($fresh || app()->runningUnitTests()) {
                return self::$memo[$id] = $loader();
            }

            return self::$memo[$id] = Cache::remember(self::CACHE_KEY.':'.$id, 120, $loader);
        } catch (\Throwable) {
            return self::DEFAULTS;
        }
    }

    public static function restore(int $companyId, ?string $secao = null): void
    {
        $fields = $secao !== null && isset(self::SECTIONS[$secao]) ? self::SECTIONS[$secao] : array_keys(self::DEFAULTS);
        CompanySetting::query()->anyCompany()->where('company_id', $companyId)
            ->whereIn('key', array_map(self::key(...), $fields))->delete();
        unset(self::$memo[$companyId]);
        Cache::forget(self::CACHE_KEY.':'.$companyId);
    }

    /**
     * Retorna o CSS `background` personalizado das telas de acesso (Login, Cadastro e Recuperar Senha)
     * quando o modo for cor sólida ou degradê; retorna `null` quando estiver em modo `preset`.
     *
     * @param  array<string, string>  $site
     */
    public static function authBackgroundCss(array $site): ?string
    {
        $mode = $site['auth_bg_mode'] ?? 'preset';
        if ($mode === 'preset') {
            return null;
        }

        $c1 = $site['auth_bg_color_1'] ?? self::DEFAULTS['auth_bg_color_1'];
        $c2 = $site['auth_bg_color_2'] ?? self::DEFAULTS['auth_bg_color_2'];
        if (! preg_match('/^#[0-9a-fA-F]{6}$/', $c1)) {
            $c1 = self::DEFAULTS['auth_bg_color_1'];
        }
        if (! preg_match('/^#[0-9a-fA-F]{6}$/', $c2)) {
            $c2 = self::DEFAULTS['auth_bg_color_2'];
        }
        $angle = max(0, min(360, (int) ($site['auth_bg_angle'] ?? self::DEFAULTS['auth_bg_angle'])));

        return $mode === 'solid'
            ? strtolower($c1)
            : "linear-gradient({$angle}deg, ".strtolower($c1).' 0%, '.strtolower($c2).' 100%)';
    }

    /** Lista editável: uma linha por item, partes separadas por |. @return list<list<string>> */
    public static function lines(string $field, ?int $companyId = null): array
    {
        $raw = self::get($field, $companyId);
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $parts = array_values(array_filter(array_map('trim', explode('|', $line)), static fn ($v) => $v !== ''));
            if ($parts !== []) {
                $out[] = $parts;
            }
        }

        return $out;
    }

    public static function get(string $field, ?int $companyId = null): string
    {
        return self::current($companyId)[$field] ?? (self::DEFAULTS[$field] ?? '');
    }

    /** @param array<string, string|null> $values */
    public static function save(int $companyId, array $values): void
    {
        $agora = now();
        $rows = [];
        foreach ($values as $field => $value) {
            if (! array_key_exists($field, self::DEFAULTS)) {
                continue;
            }

            $rows[] = [
                'company_id' => $companyId,
                'key' => self::key($field),
                'value' => json_encode(['value' => trim((string) $value)], JSON_UNESCAPED_UNICODE),
                'created_at' => $agora,
                'updated_at' => $agora,
            ];
        }

        if ($rows !== []) {
            CompanySetting::query()->anyCompany()->upsert($rows, ['company_id', 'key'], ['value', 'updated_at']);
            CompanySetting::flushCompanyCache($companyId);
        }

        unset(self::$memo[$companyId]);
        Cache::forget(self::CACHE_KEY.':'.$companyId);
        Cache::forget(self::CACHE_KEY.':owner');
    }
}
