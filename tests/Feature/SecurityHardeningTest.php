<?php

namespace Tests\Feature;

use App\Http\Middleware\ValidateSessionVersion;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Technician;
use App\Models\User;
use App\Support\Auditor;
use App\Support\CryptoVault;
use App\Support\Export;
use App\Support\Navigation;
use App\Support\PermissionCatalog;
use App\Support\PreloaderCatalog;
use App\Support\SafeImageUpload;
use App\Support\SafeUrl;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_nenhuma_consulta_sql_bruta_em_app_interpola_entrada_de_request(): void
    {
        $diretorio = app_path();
        $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($diretorio));
        $violacoes = [];

        foreach ($iterador as $arquivo) {
            if (! $arquivo->isFile() || $arquivo->getExtension() !== 'php') {
                continue;
            }

            $conteudo = (string) file_get_contents($arquivo->getPathname());

            // Proíbe passar $request->... ou $_GET/$_POST diretamente em métodos raw SQL.
            if (preg_match('/(selectRaw|whereRaw|orderByRaw|havingRaw|DB::raw|DB::statement|DB::select)\s*\([^;]*(\$request|\$_GET|\$_POST|\$_REQUEST)/i', $conteudo)) {
                $violacoes[] = $arquivo->getPathname();
            }
        }

        $this->assertSame([], $violacoes, 'Encontrada interpolação insegura de entrada de usuário em SQL bruto.');
    }

    public function test_audit_log_e_estritamente_append_only(): void
    {
        $empresa = $this->criarEmpresaComUsuario();
        $this->actingAs($empresa['user']);

        Auditor::gravar('teste.imutavel', $empresa['company'], ['document' => ['12345678901', '98765432100']]);
        $log = AuditLog::query()->withoutGlobalScopes()->latest('id')->firstOrFail();

        // PII deve ter sido mascarada no diff da auditoria.
        $changes = AuditLog::mudancas($log);
        $this->assertSame('*******8901', $changes['document'][0]);
        $this->assertSame('*******2100', $changes['document'][1]);

        // Tentativa de update deve lançar exceção.
        $this->expectException(RuntimeException::class);
        $log->forceFill(['description' => 'adulterado'])->save();
    }

    public function test_audit_log_recusa_exclusao(): void
    {
        $empresa = $this->criarEmpresaComUsuario();
        $this->actingAs($empresa['user']);

        Auditor::gravar('teste.sem_delete', $empresa['company']);
        $log = AuditLog::query()->withoutGlobalScopes()->latest('id')->firstOrFail();

        $this->expectException(RuntimeException::class);
        $log->delete();
    }

    public function test_crypto_vault_criptografa_descriptografa_e_suporta_rotacao_de_chaves(): void
    {
        $chaveV1 = 'base64:'.base64_encode(random_bytes(32));
        $chaveV2 = 'base64:'.base64_encode(random_bytes(32));

        config()->set('security.crypto.key_version', 'v1');
        config()->set('security.crypto.key', $chaveV1);
        config()->set('security.crypto.previous_keys', []);

        $cifradoV1 = CryptoVault::encrypt('CPF-123.456.789-00');
        $this->assertTrue(CryptoVault::isEncrypted($cifradoV1));
        $this->assertStringStartsWith('NFENC:v1:', $cifradoV1);
        $this->assertSame('CPF-123.456.789-00', CryptoVault::decrypt($cifradoV1));

        // Rotaciona para v2 mantendo v1 em previous_keys: registro antigo continua legível.
        config()->set('security.crypto.key_version', 'v2');
        config()->set('security.crypto.key', $chaveV2);
        config()->set('security.crypto.previous_keys', ['v1:'.$chaveV1]);

        $this->assertSame('CPF-123.456.789-00', CryptoVault::decrypt($cifradoV1));

        $cifradoV2 = CryptoVault::encrypt('novo-segredo');
        $this->assertStringStartsWith('NFENC:v2:', $cifradoV2);
        $this->assertSame('novo-segredo', CryptoVault::decrypt($cifradoV2));
    }

    public function test_session_version_revoga_sessao_antiga_mesmo_com_cookie_driver(): void
    {
        $dados = $this->criarEmpresaComUsuario();
        $user = $dados['user'];

        // Simula sessão aberta com versão 1 enquanto o banco já avançou para versão 2.
        $user->bumpSessionVersion();

        $resposta = $this->actingAs($user)
            ->withSession([ValidateSessionVersion::SESSION_KEY => 1])
            ->get(route('profile.show'));

        $resposta->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_fluxo_2fa_totp_bloqueia_acesso_sem_codigo_e_libera_com_codigo_valido(): void
    {
        $dados = $this->criarEmpresaComUsuario();
        $user = $dados['user'];
        $secret = Totp::generateSecret();
        $recovery = Totp::generateRecoveryCodes(2);

        $user->forceFill([
            'password' => bcrypt('SenhaForte123'),
            'two_factor_secret' => CryptoVault::encrypt($secret),
            'two_factor_recovery_codes' => CryptoVault::encrypt(json_encode($recovery, JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        // Login com senha correta redireciona para o desafio 2FA (não autentica ainda).
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'SenhaForte123',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        // Código inválido é recusado.
        $this->post(route('two-factor.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        // Código TOTP válido conclui a autenticação.
        $codigoValido = Totp::codeAt($secret);
        $this->post(route('two-factor.verify'), ['code' => $codigoValido])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_webhook_rejeita_assinatura_invalida_replay_payload_gigante_e_ip_bloqueado(): void
    {
        config()->set('services.payments.webhook_secret', 'segredo-super-forte-teste');

        $payload = json_encode(['event_id' => 'evt_1', 'external_reference' => 'ref_1', 'status' => 'approved'], JSON_THROW_ON_ERROR);
        $assinatura = hash_hmac('sha256', $payload, 'segredo-super-forte-teste');

        // 1. Assinatura inválida -> 401
        $this->call('POST', '/webhooks/payments/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'assinatura-falsa',
        ], $payload)->assertStatus(401);

        // 2. Timestamp antigo (replay > 5 min) -> 401
        $this->call('POST', '/webhooks/payments/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $assinatura,
            'HTTP_X_WEBHOOK_TIMESTAMP' => (string) (time() - 600),
        ], $payload)->assertStatus(401);

        // 3. Payload acima do limite -> 413
        config()->set('security.webhook.max_payload_bytes', 32);
        $this->call('POST', '/webhooks/payments/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $assinatura,
        ], $payload)->assertStatus(413);
        config()->set('security.webhook.max_payload_bytes', 262144);

        // 4. IP fora da allowlist -> 403
        config()->set('security.webhook.allowed_ips', ['203.0.113.10']);
        $this->call('POST', '/webhooks/payments/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $assinatura,
        ], $payload)->assertStatus(403);
    }

    public function test_safe_url_bloqueia_ssrf_em_redes_privadas_e_esquemas_perigosos(): void
    {
        $this->assertFalse(SafeUrl::isSafe('http://127.0.0.1/admin'));
        $this->assertFalse(SafeUrl::isSafe('http://localhost:3306'));
        $this->assertFalse(SafeUrl::isSafe('http://169.254.169.254/latest/meta-data/'));
        $this->assertFalse(SafeUrl::isSafe('http://10.0.0.5/interno'));
        $this->assertFalse(SafeUrl::isSafe('http://192.168.1.1/'));
        $this->assertFalse(SafeUrl::isSafe('file:///etc/passwd'));
        $this->assertFalse(SafeUrl::isSafe('javascript:alert(1)'));

        $this->assertTrue(SafeUrl::isSafe('https://nexusfield.com.br'));
        $this->assertTrue(SafeUrl::isSafe('http://8.8.8.8'));
    }

    public function test_exportacao_csv_neutraliza_formulas_e_bordas_de_injecao(): void
    {
        $resposta = Export::csv('teste', ['Coluna'], [
            ['=CMD|\' /C calc\'!A0'],
            ['+1+1'],
            ['-2+3'],
            ['@SUM(1+1)'],
            ["\t=1+1"],
        ]);

        ob_start();
        $resposta->sendContent();
        $saida = (string) ob_get_clean();

        $this->assertStringContainsString("'=CMD", $saida);
        $this->assertStringContainsString("'+1+1", $saida);
        $this->assertStringContainsString("'-2+3", $saida);
        $this->assertStringContainsString("'@SUM(1+1)", $saida);
        $this->assertStringContainsString("'=1+1", $saida);
    }

    public function test_endpoint_readiness_responde_200_sem_vazar_credenciais(): void
    {
        $this->getJson('/health/readiness')
            ->assertOk()
            ->assertJson(['status' => 'ready'])
            ->assertJsonMissing(['password', 'username', 'host']);
    }

    public function test_rbac_negar_por_padrao_toda_rota_autenticada_tem_guarda_explicita(): void
    {
        $rotasAutoatendimento = [
            'logout',
            'profile.show',
            'profile.update',
            'profile.email',
            'profile.password',
            'profile.two-factor.enable',
            'profile.two-factor.confirm',
            'profile.two-factor.cancel',
            'profile.two-factor.disable',
            'billing.index',
            'billing.checkout',
            'billing.payment',
            'billing.sandbox.confirm',
            'billing.cancel',
        ];

        $semGuarda = [];

        foreach (Route::getRoutes() as $rota) {
            $middlewares = $rota->gatherMiddleware();

            if (! in_array('auth', $middlewares, true)) {
                continue;
            }

            $nome = (string) $rota->getName();
            if (in_array($nome, $rotasAutoatendimento, true)) {
                continue;
            }

            $temGuarda = collect($middlewares)->contains(static fn (string $mw): bool => str_starts_with($mw, 'permission:')
                || $mw === 'root'
                || $mw === 'subscribed');

            if (! $temGuarda) {
                $semGuarda[] = $rota->uri().' ('.$nome.')';
            }
        }

        $this->assertSame([], $semGuarda, 'Rotas autenticadas sem guarda explícita de permissão/root/assinatura.');
    }

    public function test_mapa_de_rotas_e_status_do_sistema_exigem_conta_raiz(): void
    {
        $dados = $this->criarEmpresaComUsuario();
        $comum = $dados['user'];

        // Usuário comum (mesmo administrador da empresa) recebe 403 nas telas exclusivas da conta raiz.
        $this->actingAs($comum)->get(route('platform.routes.index'))->assertForbidden();
        $this->actingAs($comum)->get(route('platform.status.index'))->assertForbidden();

        // Conta raiz acessa ambas as telas e vê dados reais.
        $raiz = User::query()->create([
            'company_id' => $dados['company']->id,
            'name' => 'Conta Raiz',
            'email' => 'root-'.uniqid().'@nexusfield.test',
            'password' => 'SenhaForte123',
            'status' => 'active',
            'session_version' => 1,
        ]);
        $raiz->forceFill(['is_root' => true])->save();

        $this->actingAs($raiz)
            ->get(route('platform.routes.index'))
            ->assertOk()
            ->assertSee('Mapa de rotas do sistema')
            ->assertSee('platform.routes.index');

        $this->actingAs($raiz)
            ->get(route('platform.status.index'))
            ->assertOk()
            ->assertSee('Status do sistema')
            ->assertSee('Operacional');

        $this->actingAs($raiz)
            ->get(route('platform.security.index'))
            ->assertOk()
            ->assertSee('Segurança & Proteção')
            ->assertSee('Blindagem ativa')
            ->assertSee('Proxy Cloudflare')
            ->assertSee('Blindagem global Zero Trust');

        // CMS & Preloader (12 animações) acessível à conta raiz e persistido no banco.
        $this->actingAs($raiz)
            ->get(route('platform.cms.index', ['aba' => 'preloader']))
            ->assertOk()
            ->assertSee('12 animações oficiais do Preloader')
            ->assertSee('Varredura Radar GPS')
            ->assertSee('Farol Satélite')
            ->assertSee('Pulso de Circuito')
            ->assertSee('Órbita Dupla 3D');

        $this->actingAs($raiz)
            ->put(route('platform.cms.preloader.update'), [
                'variant' => 'radar-sweep',
                'label' => 'Sincronizando equipe de campo…',
                'show_brand' => '0',
                'enabled' => '0',
                'speed' => '150',
            ])
            ->assertRedirect(route('platform.cms.index', ['aba' => 'preloader']));

        $cfgPreloader = PreloaderCatalog::current($dados['company']->id, fresh: true);
        $this->assertSame('radar-sweep', $cfgPreloader['variant']);
        $this->assertSame('Sincronizando equipe de campo…', $cfgPreloader['label']);
        $this->assertFalse($cfgPreloader['show_brand']);
        $this->assertFalse($cfgPreloader['enabled']);
        $this->assertSame(150, $cfgPreloader['speed']);

        $this->actingAs($raiz)
            ->get(route('platform.cms.index', ['aba' => 'acesso']))
            ->assertOk();

        // Perfil exibe seção de 2FA (TOTP) e aviso recomendado para contas administrativas.
        $this->actingAs($raiz)
            ->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Autenticação em dois fatores (2FA)')
            ->assertSee('Recomendado para contas administrativas');
    }

    public function test_cabecalhos_zero_trust_correlation_id_e_hsts_preload(): void
    {
        $resposta = $this->get('https://localhost/login');

        $resposta->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none')
            ->assertHeader('Strict-Transport-Security', 'max-age=63072000; includeSubDomains; preload')
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self), payment=()')
            ->assertHeaderMissing('X-Powered-By');

        $csp = (string) $resposta->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("connect-src 'self'", $csp);
        $this->assertStringContainsString('upgrade-insecure-requests', $csp);

        $this->assertNotEmpty($resposta->headers->get('X-Request-Id'));

        // ID válido é propagado; ID com caracteres suspeitos é substituído por UUID limpo.
        $this->withHeader('X-Request-Id', 'req-valid_12345')
            ->get('/login')
            ->assertHeader('X-Request-Id', 'req-valid_12345');

        $sanitizado = $this->withHeader('X-Request-Id', "evil<script>\r\n")
            ->get('/login')
            ->headers->get('X-Request-Id');

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $sanitizado);
    }

    public function test_security_telemetry_bloqueia_payload_json_acima_do_limite(): void
    {
        config()->set('security.payload.max_json_bytes', 64);

        $payloadGrande = json_encode(['email' => str_repeat('a', 120).'@test.local'], JSON_THROW_ON_ERROR);

        $resposta = $this->call('POST', '/login', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $payloadGrande);

        $resposta->assertStatus(413)
            ->assertJsonStructure(['message', 'request_id']);

        $this->assertNotEmpty($resposta->headers->get('X-Request-Id'));
    }

    public function test_cors_e_hashing_seguem_padrao_restritivo(): void
    {
        $origens = (array) config('cors.allowed_origins');
        $this->assertNotContains('*', $origens);
        $this->assertFalse((bool) config('cors.supports_credentials'));

        $this->assertTrue((bool) config('hashing.rehash_on_login'));
        $this->assertGreaterThanOrEqual(65536, (int) config('hashing.argon.memory'));
    }

    public function test_safe_image_upload_bloqueia_svg_e_base64_falsificado_mas_aceita_png_real(): void
    {
        $pngValido = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $svgXss = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
        $textoDisfarcado = 'data:image/png;base64,'.base64_encode('<?php echo "hack"; ?>');

        $this->assertTrue(SafeImageUpload::validateDataUrl($pngValido));
        $this->assertFalse(SafeImageUpload::validateDataUrl($svgXss));
        $this->assertFalse(SafeImageUpload::validateDataUrl($textoDisfarcado));
    }

    public function test_cms_rejeita_svg_e_url_ssrf_em_campos_de_imagem(): void
    {
        $dados = $this->criarEmpresaComUsuario();
        $raiz = User::query()->create([
            'company_id' => $dados['company']->id,
            'name' => 'Conta Raiz CMS',
            'email' => 'root-cms-sec-'.uniqid().'@nexusfield.test',
            'password' => 'SenhaForte123',
            'status' => 'active',
            'session_version' => 1,
        ]);
        $raiz->forceFill(['is_root' => true])->save();

        // Bloqueia URL interna (SSRF)
        $this->actingAs($raiz)->put(route('platform.cms.section.update', 'aparencia'), [
            'brand_name' => 'NEXUS-FIELD',
            'primary_color' => '#1c6b28',
            'logo_url' => 'http://127.0.0.1/interno.png',
        ])->assertSessionHasErrors(['logo_url']);

        // Bloqueia SVG em data URL (Stored XSS)
        $svgDataUrl = 'data:image/svg+xml;base64,'.base64_encode('<svg onload="alert(1)"></svg>');
        $this->actingAs($raiz)->put(route('platform.cms.section.update', 'aparencia'), [
            'brand_name' => 'NEXUS-FIELD',
            'primary_color' => '#1c6b28',
            'logo_url' => $svgDataUrl,
        ])->assertSessionHasErrors(['logo_url']);
    }

    public function test_origin_invalido_em_requisicao_mutavel_retorna_403(): void
    {
        // Origem externa maliciosa é bloqueada imediatamente com 403.
        $this->withHeader('Origin', 'https://atacante.evil')
            ->post('/login', ['email' => 'a@b.com', 'password' => '123456'])
            ->assertStatus(403);

        // Origin null (iframe sandbox / ataque cross-site) também é bloqueado.
        $this->withHeader('Origin', 'null')
            ->post('/login', ['email' => 'a@b.com', 'password' => '123456'])
            ->assertStatus(403);

        // Mesma origem segue normalmente até a validação de credenciais.
        $this->withHeader('Origin', 'http://localhost')
            ->post('http://localhost/login', ['email' => '', 'password' => ''])
            ->assertStatus(302);
    }

    public function test_navegacao_dedicada_por_perfil_auditoria_rbac_e_logo_mobile(): void
    {
        foreach (PermissionCatalog::all() as $slug => $meta) {
            Permission::query()->firstOrCreate(
                ['slug' => $slug],
                ['module' => $meta['module'], 'action' => $meta['action']],
            );
        }

        $plano = Plan::query()->create([
            'name' => 'Operação Total',
            'slug' => 'operacao-rbac-'.uniqid(),
            'price_monthly' => 299,
            'max_users' => 50,
            'max_technicians' => 50,
            'max_clients' => 500,
            'max_service_orders_per_month' => 5000,
            'features' => ['orders', 'tickets', 'agenda', 'gps', 'stock', 'financial', 'audit'],
            'is_active' => true,
        ]);
        $empresa = Company::query()->create([
            'name' => 'Empresa RBAC',
            'slug' => 'empresa-rbac-'.uniqid(),
            'plan_id' => $plano->id,
            'subscription_status' => 'active',
            'status' => 'active',
        ]);

        // 1. Papel administrador recebe todas as permissões do catálogo.
        $roleAdmin = Role::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Administrador',
            'slug' => 'administrator',
            'is_system' => true,
        ]);
        $roleAdmin->permissions()->sync(Permission::query()->pluck('id')->all());
        $admin = User::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Admin RBAC',
            'email' => 'admin-rbac-'.uniqid().'@test.local',
            'password' => 'SenhaForte123',
            'status' => 'active',
            'session_version' => 1,
        ]);
        $admin->roles()->attach($roleAdmin->id);

        // 2. Técnico de campo vê grupos dedicados e zero menus administrativos.
        $roleTec = Role::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Técnico',
            'slug' => 'technician',
            'is_system' => true,
        ]);
        $permsTec = Permission::query()
            ->whereIn('slug', ['dashboard.view', 'orders.view', 'orders.execute', 'tickets.view', 'agenda.view', 'notifications.view', 'stock.view'])
            ->pluck('id')->all();
        $roleTec->permissions()->sync($permsTec);
        $tecUser = User::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Técnico Campo',
            'email' => 'tec-rbac-'.uniqid().'@test.local',
            'password' => 'SenhaForte123',
            'status' => 'active',
            'session_version' => 1,
        ]);
        $tecUser->roles()->attach($roleTec->id);
        Technician::query()->create([
            'company_id' => $empresa->id,
            'user_id' => $tecUser->id,
            'name' => 'Técnico Campo',
            'status' => 'available',
        ]);

        $secoesTec = collect(Navigation::for($tecUser->fresh()))->pluck('label')->all();
        $this->assertContains('Minha Rota', $secoesTec);
        $this->assertContains('Meus Atendimentos', $secoesTec);
        $this->assertNotContains('Administração & Sistema', $secoesTec);
        $tabsTec = collect(Navigation::mobileTabs($tecUser->fresh()))->pluck('label')->all();
        $this->assertContains('Rota', $tabsTec);
        $this->assertNotContains('Caixa', $tabsTec);

        // 3. Cliente vê apenas Portal do Cliente (sem Aplicativo de Campo nem Admin).
        $cliente = Client::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Cliente RBAC',
            'status' => 'active',
        ]);
        $roleCli = Role::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Cliente',
            'slug' => 'client',
            'is_system' => true,
        ]);
        $permsCli = Permission::query()
            ->whereIn('slug', ['dashboard.view', 'orders.view', 'tickets.view', 'notifications.view'])
            ->pluck('id')->all();
        $roleCli->permissions()->sync($permsCli);
        $cliUser = User::query()->create([
            'company_id' => $empresa->id,
            'client_id' => $cliente->id,
            'name' => 'Cliente Portal',
            'email' => 'cli-rbac-'.uniqid().'@test.local',
            'password' => 'SenhaForte123',
            'status' => 'active',
            'session_version' => 1,
        ]);
        $cliUser->roles()->attach($roleCli->id);

        $secoesCli = collect(Navigation::for($cliUser->fresh()))->pluck('label')->all();
        $this->assertContains('Portal do Cliente', $secoesCli);
        $this->assertNotContains('Minha Rota', $secoesCli);
        $this->assertNotContains('Administração & Sistema', $secoesCli);
        $tabsCli = collect(Navigation::mobileTabs($cliUser->fresh()))->pluck('label')->all();
        $this->assertContains('Início', $tabsCli);
        $this->assertNotContains('Rota', $tabsCli);
        $this->assertNotContains('GPS', $tabsCli);

        // 4. Alteração de papel personalizado grava diff de permissões + X-Request-Id no AuditLog imutável.
        $papelCustom = Role::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Apoio Campo',
            'slug' => 'apoio-campo',
            'is_system' => false,
        ]);
        $permInicial = Permission::query()->where('slug', 'dashboard.view')->value('id');
        $papelCustom->permissions()->sync([$permInicial]);

        $this->actingAs($admin->fresh())
            ->withHeader('X-Request-Id', 'req-rbac-audit-01')
            ->put(route('roles.update', $papelCustom), [
                'name' => 'Apoio Campo Plus',
                'permissoes' => ['dashboard.view', 'orders.view'],
            ])
            ->assertRedirect(route('roles.show', $papelCustom));

        $log = AuditLog::query()->withoutGlobalScopes()
            ->where('action', 'papel atualizado')
            ->where('entity_id', (string) $papelCustom->id)
            ->latest('id')
            ->firstOrFail();
        $mudancas = AuditLog::mudancas($log);
        $this->assertSame('req-rbac-audit-01', $mudancas['request_id'][1] ?? null);
        $this->assertArrayHasKey('permissions', $mudancas);
        $this->assertSame(['Apoio Campo', 'Apoio Campo Plus'], $mudancas['name']);

        // 5. Tentativa de auto-escalonamento em profile.update não eleva privilégios.
        $this->actingAs($tecUser->fresh())
            ->put(route('profile.update'), [
                'name' => 'Técnico Campo',
                'phone' => '21999998888',
                'is_root' => true,
                'roles' => [$roleAdmin->id],
            ])
            ->assertSessionHas('status');

        $tecUser->refresh();
        $this->assertFalse($tecUser->isRoot());
        $this->assertFalse($tecUser->hasRole('administrator'));

        // 6. Login renderiza marca mobile proporcional (< 992px).
        $this->post(route('logout'));
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('nf-auth-mobile-brand', false);
    }

    public function test_blindagem_zero_trust_e_2fa_disponiveis_para_todos_os_cargos(): void
    {
        foreach (PermissionCatalog::all() as $slug => $meta) {
            Permission::query()->firstOrCreate(
                ['slug' => $slug],
                ['module' => $meta['module'], 'action' => $meta['action']],
            );
        }

        $plano = Plan::query()->create([
            'name' => 'Plano Completo',
            'slug' => 'completo-zt-'.uniqid(),
            'price_monthly' => 299,
            'max_users' => 20,
            'max_technicians' => 20,
            'max_clients' => 200,
            'max_service_orders_per_month' => 1000,
            'features' => ['orders', 'tickets', 'agenda', 'gps', 'stock', 'financial', 'audit'],
            'is_active' => true,
        ]);
        $empresa = Company::query()->create([
            'name' => 'Empresa Zero Trust',
            'slug' => 'empresa-zt-'.uniqid(),
            'plan_id' => $plano->id,
            'subscription_status' => 'active',
            'status' => 'active',
        ]);

        foreach (['technician', 'client'] as $slug) {
            $role = Role::query()->create([
                'company_id' => $empresa->id,
                'name' => ucfirst($slug),
                'slug' => $slug,
                'is_system' => true,
            ]);
            $role->permissions()->sync(
                Permission::query()->whereIn('slug', PermissionCatalog::byRole($slug))->pluck('id')->all(),
            );
            $usuario = User::query()->create([
                'company_id' => $empresa->id,
                'name' => 'Conta '.$slug,
                'email' => $slug.'-zt-'.uniqid().'@test.local',
                'password' => 'SenhaForte123',
                'status' => 'active',
                'session_version' => 1,
            ]);
            $usuario->roles()->attach($role->id);

            $resp = $this->actingAs($usuario->fresh())
                ->get(route('profile.show'))
                ->assertOk()
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertSee('Autenticação em dois fatores (2FA)');

            $this->assertNotEmpty($resp->headers->get('X-Request-Id'));
        }
    }

    /** @return array{company: Company, user: User} */
    private function criarEmpresaComUsuario(): array
    {
        $plano = Plan::query()->create([
            'name' => 'Enterprise',
            'slug' => 'enterprise-sec',
            'price' => 399,
            'max_users' => 50,
            'max_technicians' => 50,
            'max_orders_month' => 5000,
            'features' => ['orders' => true, 'audit' => true],
            'active' => true,
        ]);

        $empresa = Company::query()->create([
            'name' => 'Empresa Blindada LTDA',
            'slug' => 'empresa-blindada-'.uniqid(),
            'plan_id' => $plano->id,
            'status' => 'active',
        ]);

        $user = User::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Admin Seguro',
            'email' => 'admin-'.uniqid().'@empresa.test',
            'password' => 'SenhaForte123',
            'status' => 'active',
            'session_version' => 1,
        ]);

        $role = Role::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Administrador',
            'slug' => 'administrator',
            'is_system' => true,
        ]);

        $user->roles()->attach($role->id);

        return ['company' => $empresa, 'user' => $user];
    }
}
