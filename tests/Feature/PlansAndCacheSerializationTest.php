<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\FinancialRecord;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\StockMovement;
use App\Models\SubscriptionPayment;
use App\Models\Technician;
use App\Models\Ticket;
use App\Models\User;
use App\Support\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesFixtures;
use Tests\TestCase;

class PlansAndCacheSerializationTest extends TestCase
{
    use CreatesFixtures, RefreshDatabase;

    public function test_pagina_de_planos_lista_planos_ativos_e_oculta_inativos(): void
    {
        Plan::query()->create([
            'name' => 'Essencial',
            'slug' => 'essencial',
            'description' => 'Para equipes em início de operação.',
            'max_users' => 10,
            'max_technicians' => 5,
            'max_clients' => 500,
            'max_service_orders_per_month' => 1000,
            'price_monthly' => 199.90,
            'stars' => 2,
            'icon' => 'fa-solid fa-compass',
            'accent_tone' => 'deep',
            'sort_order' => 1,
            'features' => ['orders', 'tickets', 'agenda'],
            'is_active' => true,
        ]);

        Plan::query()->create([
            'name' => 'Legado Descontinuado',
            'slug' => 'legado-descontinuado',
            'max_users' => 1,
            'max_technicians' => 1,
            'max_clients' => 10,
            'max_service_orders_per_month' => 10,
            'price_monthly' => 9.90,
            'features' => ['orders'],
            'is_active' => false,
        ]);

        $this->get(route('plans.index'))
            ->assertOk()
            ->assertSee('Essencial')
            ->assertSee('R$ 199,90')
            ->assertSee('Começar agora')
            ->assertDontSee('Legado Descontinuado');
    }

    public function test_fluxo_completo_pre_pagamento_webhook_e_isolamento_entre_planos(): void
    {
        $this->seedPermissions();
        $planos = PlanCatalog::ensureCommercialPlans()->keyBy('slug');
        $essencial = $planos->get('essencial');
        $enterprise = $planos->get('enterprise');

        // 1. Novo cadastro nasce travado em pending_payment.
        $this->post(route('register.store'), [
            'name' => 'Carlos Operador',
            'email' => 'carlos@empresa.local',
            'password' => 'Senha-Forte-123',
            'password_confirmation' => 'Senha-Forte-123',
        ])->assertRedirect(route('billing.index'));

        $usuario = User::where('email', 'carlos@empresa.local')->firstOrFail();

        $this->get(route('dashboard'))->assertRedirect(route('billing.index'));
        $this->get(route('orders.index'))->assertRedirect(route('billing.index'));

        // 2. Gera checkout para o plano Essencial (orders, tickets, agenda).
        $this->post(route('billing.checkout'), [
            'plan_id' => $essencial->id,
            'method' => 'pix',
        ])->assertRedirect();

        $pagamento = SubscriptionPayment::query()->where('company_id', $usuario->company_id)->firstOrFail();
        $this->assertSame(SubscriptionPayment::STATUS_PENDING, $pagamento->status);

        // 3. Antes do webhook aprovado, continua bloqueado.
        $this->get(route('orders.index'))->assertRedirect(route('billing.index'));

        // 4. Webhook com assinatura inválida é recusado (401).
        config()->set('services.payments.webhook_secret', 'segredo-webhook-teste');
        $corpo = json_encode([
            'event_id' => 'evt-1001',
            'external_reference' => $pagamento->external_reference,
            'status' => 'approved',
            'gateway_payment_id' => 'mp-9991',
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', route('webhooks.payments', 'mercadopago'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'assinatura-invalida',
        ], $corpo)->assertStatus(401);

        // 5. Webhook assinado com HMAC válido ativa o plano Essencial.
        $assinatura = hash_hmac('sha256', $corpo, 'segredo-webhook-teste');
        $this->call('POST', route('webhooks.payments', 'mercadopago'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $assinatura,
        ], $corpo)->assertOk()->assertJson(['status' => 'ok']);

        // 6. Webhook duplicado é ignorado (idempotência).
        $this->call('POST', route('webhooks.payments', 'mercadopago'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $assinatura,
        ], $corpo)->assertOk()->assertJson(['status' => 'duplicate_ignored']);

        // 7. Plano Essencial libera Dashboard, Ordens e Chamados, mas BLOQUEIA Financeiro, GPS e Estoque.
        $this->actingAs($usuario->fresh());
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('orders.index'))->assertOk();
        $this->get(route('tickets.index'))->assertOk();
        $this->get(route('financial.index'))->assertRedirect(route('billing.index'));
        $this->get(route('gps.index'))->assertRedirect(route('billing.index'));
        $this->get(route('movements.index'))->assertRedirect(route('billing.index'));

        // 8. Upgrade para Enterprise via checkout + confirmação sandbox libera Financeiro e GPS.
        $this->post(route('billing.checkout'), [
            'plan_id' => $enterprise->id,
            'method' => 'pix',
        ])->assertRedirect();

        $pagamentoUpgrade = SubscriptionPayment::query()
            ->where('company_id', $usuario->company_id)
            ->where('plan_id', $enterprise->id)
            ->firstOrFail();

        $this->post(route('billing.sandbox.confirm', $pagamentoUpgrade))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($usuario->fresh());
        $this->get(route('financial.index'))->assertOk();
        $this->get(route('gps.index'))->assertOk();
    }

    public function test_conta_raiz_gerencia_planos_no_painel_da_plataforma(): void
    {
        $this->seedPermissions();
        $company = $this->makeCompany('raiz-planos');
        $root = $this->makeUser('administrator', $company, 'root@test.local');
        $root->forceFill(['is_root' => true])->save();

        $this->actingAs($root)
            ->get(route('platform.plans.index'))
            ->assertOk()
            ->assertSee('Essencial')
            ->assertSee('Profissional')
            ->assertSee('Enterprise');

        $this->actingAs($root)
            ->post(route('platform.plans.store'), [
                'name' => 'Corporativo Custom',
                'description' => 'Plano dedicado para operações nacionais.',
                'price_monthly' => 899.00,
                'stars' => 5,
                'icon' => 'fa-solid fa-crown',
                'accent_tone' => 'vivid',
                'sort_order' => 4,
                'max_users' => 200,
                'max_technicians' => 200,
                'max_clients' => 50000,
                'max_service_orders_per_month' => 50000,
                'features' => ['orders', 'tickets', 'agenda', 'financial'],
                'is_active' => 1,
            ])
            ->assertRedirect(route('platform.plans.index'));

        $this->assertDatabaseHas('plans', [
            'name' => 'Corporativo Custom',
            'accent_tone' => 'vivid',
            'stars' => 5,
        ]);

        // Painel de assinaturas exibe KPIs de MRR, filtros e webhooks em pt-BR.
        $this->actingAs($root)
            ->get(route('platform.subscriptions.index'))
            ->assertOk()
            ->assertSee('Receita recorrente mensal (MRR)')
            ->assertSee('Receita (30 dias)')
            ->assertSee('Notificações de pagamento (Webhooks)');
    }

    public function test_allowlist_de_cache_inclui_todos_os_modelos_do_painel(): void
    {
        $allowlist = config('cache.serializable_classes');

        $this->assertIsArray($allowlist);

        foreach ([
            Appointment::class,
            Client::class,
            FinancialRecord::class,
            Notification::class,
            Payment::class,
            Plan::class,
            Product::class,
            ServiceOrder::class,
            StockMovement::class,
            Technician::class,
            Ticket::class,
        ] as $classe) {
            $this->assertContains($classe, $allowlist, "Classe ausente da allowlist de cache: {$classe}");
        }
    }
}
