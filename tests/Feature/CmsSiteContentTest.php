<?php

namespace Tests\Feature;

use App\Support\SiteContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesFixtures;
use Tests\TestCase;

/**
 * Editores do CMS (aparência, boas-vindas, preços e rodapé): salvam em
 * company_settings da conta raiz e o site público lê com fallback atual.
 */
class CmsSiteContentTest extends TestCase
{
    use CreatesFixtures, RefreshDatabase;

    private function rootUser(): \App\Models\User
    {
        $this->seedPermissions();
        $root = $this->makeUser('administrator', $this->makeCompany('cms-raiz'), 'raiz-cms@test.local');
        $root->forceFill(['is_root' => true])->save();

        return $root;
    }

    public function test_sem_configuracao_o_site_publico_mantem_os_textos_atuais(): void
    {
        $this->get(route('welcome'))->assertOk()
            ->assertSee('Gestão de campo sem planilhas paralelas')
            ->assertSee('© 2026 NEXUS-FIELD');
        $this->get(route('login'))->assertOk()->assertSee('Seja bem‑vindo');
        $this->get(route('plans.index'))->assertOk()
            ->assertSee('Capacidade alinhada à sua operação');
    }

    public function test_raiz_edita_as_quatro_abas_e_o_publico_reflete(): void
    {
        $root = $this->rootUser();

        $this->actingAs($root)->put(route('platform.cms.section.update', 'aparencia'), [
            'brand_name' => 'MARCA-TESTE',
            'primary_color' => '#123abc',
            'logo_url' => 'https://example.com/logo.png',
            'login_title' => 'Olá de novo',
            'login_subtitle' => 'Entre para continuar',
        ])->assertRedirect(route('platform.cms.index', ['aba' => 'acesso']));

        $this->actingAs($root)->put(route('platform.cms.section.update', 'boas-vindas'), [
            'hero_label' => 'Etiqueta teste',
            'hero_title' => 'Título teste da vitrine',
            'hero_text' => 'Texto principal teste.',
            'hero_text_2' => 'Texto complementar teste.',
        ])->assertRedirect(route('platform.cms.index', ['aba' => 'boas-vindas']));

        $this->actingAs($root)->put(route('platform.cms.section.update', 'precos'), [
            'plans_label' => 'Planos teste',
            'plans_title' => 'Preços teste',
            'plans_text' => 'Texto de preços teste.',
        ])->assertRedirect(route('platform.cms.index', ['aba' => 'precos']));

        $this->actingAs($root)->put(route('platform.cms.section.update', 'rodape'), [
            'footer_copyright' => '© 2026 MARCA-TESTE',
            'footer_credit' => 'Crédito teste',
            'contact_email' => 'contato@example.com',
            'contact_phone' => '(21) 90000-0000',
        ])->assertRedirect(route('platform.cms.index', ['aba' => 'rodape']));

        $this->post(route('logout'));

        $this->get(route('welcome'))->assertOk()
            ->assertSee('Título teste da vitrine')
            ->assertSee('Texto principal teste.')
            ->assertSee('© 2026 MARCA-TESTE')
            ->assertSee('contato@example.com')
            ->assertSee('#123abc', false)
            ->assertSee('https://example.com/logo.png', false);
        $this->get(route('login'))->assertOk()->assertSee('Olá de novo');
        $this->get(route('plans.index'))->assertOk()->assertSee('Preços teste');
    }

    public function test_validacao_recusa_cor_e_logo_invalidos(): void
    {
        $root = $this->rootUser();

        $this->actingAs($root)->put(route('platform.cms.section.update', 'aparencia'), [
            'brand_name' => 'MARCA',
            'primary_color' => 'vermelho',
            'logo_url' => 'nao-e-url',
            'login_title' => 'Oi',
            'login_subtitle' => 'Entre',
        ])->assertSessionHasErrors(['primary_color', 'logo_url']);
    }

    public function test_quem_nao_e_raiz_nao_edita_o_cms(): void
    {
        $this->seedPermissions();
        $user = $this->makeUser('administrator', $this->makeCompany('cms-comum'), 'comum-cms@test.local');

        $this->actingAs($user)->put(route('platform.cms.section.update', 'rodape'), [
            'footer_copyright' => 'x',
            'footer_credit' => 'y',
        ])->assertForbidden();
    }

    public function test_defaults_sao_os_textos_atuais(): void
    {
        $this->assertSame('NEXUS-FIELD', SiteContent::DEFAULTS['brand_name']);
        $this->assertSame('#1c6b28', SiteContent::DEFAULTS['primary_color']);
        $this->assertSame('', SiteContent::DEFAULTS['logo_url']);
    }

    public function test_preview_embutido_nao_redireciona_ao_dashboard(): void
    {
        $root = $this->rootUser();

        foreach (['login' => 'Seja bem‑vindo', 'cadastro' => 'Criar conta', 'recuperar' => 'Recuperar senha'] as $tela => $titulo) {
            $this->actingAs($root)->get(route('platform.cms.preview', $tela))
                ->assertOk()
                ->assertSee($titulo)
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        }

        // A aba Aparência traz o iframe na própria página, sem nova janela.
        $this->actingAs($root)->get(route('platform.cms.index', ['aba' => 'acesso']))
            ->assertOk()
            ->assertSee('id="nf-cms-preview"', false)
            ->assertSee(route('platform.cms.preview', 'login'), false);
    }

    public function test_listas_e_toggles_refletem_na_home(): void
    {
        $this->actingAs($this->rootUser())->put(route('platform.cms.section.update', 'boas-vindas'), [
            'stats_text' => "Indicador X | detalhe X",
            'steps_text' => "Passo unico CMS",
            'features_text' => "Recurso CMS | descricao CMS",
            'presentation_pillars' => "Pilar CMS | texto pilar",
            'show_stats' => '1', 'show_steps' => '1', 'show_features' => '1',
            'show_presentation' => '1', 'show_pricing' => '1', 'show_cta' => '1',
        ])->assertRedirect();
        $this->get('/')->assertOk()->assertSee('Indicador X')->assertSee('Passo unico CMS')
            ->assertSee('Recurso CMS')->assertSee('Pilar CMS');
    }

    public function test_preloader_salva_restaura_e_reflete_global(): void
    {
        $root = $this->rootUser();
        $this->actingAs($root)->put(route('platform.cms.preloader.update'), [
            'variant' => 'radar-sweep', 'label' => 'Sincronizando…',
            'show_brand' => '0', 'enabled' => '1', 'speed' => 150,
        ])->assertRedirect(route('platform.cms.index', ['aba' => 'preloader']));
        foreach (['cms_preloader_variant'=>'radar-sweep','cms_preloader_label'=>'Sincronizando…','cms_preloader_show_brand'=>'0','cms_preloader_enabled'=>'1','cms_preloader_speed'=>'150'] as $k=>$v) {
            $this->assertDatabaseHas('company_settings', ['company_id'=>$root->company_id,'key'=>$k,'value'=>$v]);
        }
        $cfg = \App\Support\PreloaderCatalog::current();
        $this->assertSame('radar-sweep', $cfg['variant']);
        $this->assertFalse($cfg['show_brand']);
        $this->assertSame(150, $cfg['speed']);
        $this->post(route('logout'));
        $this->get(route('login'))->assertOk()->assertSee('nf-preloader--radar-sweep', false)->assertSee('Sincronizando…');
        $this->actingAs($root)->post(route('platform.cms.restore', 'preloader'))
            ->assertRedirect(route('platform.cms.index', ['aba' => 'preloader']));
        $this->assertSame(\App\Support\PreloaderCatalog::DEFAULTS, \App\Support\PreloaderCatalog::current());
        // Desativado: some do carregamento real.
        $this->actingAs($root)->put(route('platform.cms.preloader.update'), [
            'variant'=>'orbital-gold','label'=>'Carregando…','speed'=>100,
        ])->assertRedirect();
        $this->post(route('logout'));
        $this->get(route('login'))->assertOk()->assertDontSee('nf-loading-screen', false);
    }
}
