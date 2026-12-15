<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\ServiceCategory;
use App\Models\SubscriptionPayment;
use App\Models\Technician;
use App\Models\User;
use App\Support\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesFixtures;
use Tests\TestCase;

/**
 * Teste ponta a ponta de todos os planos comerciais do NEXUS-FIELD:
 * - Conta nova bloqueada antes do pagamento (`pending_payment`)
 * - Plano Essencial: acessa e salva Clientes, Ordens, Chamados e Agenda; bloqueia GPS, Estoque, Financeiro, Relatórios, Organização e Auditoria
 * - Plano Profissional: libera e salva em GPS, Estoque e Financeiro; bloqueia Relatórios, Organização e Auditoria
 * - Plano Enterprise: libera Relatórios, Organização (criando filial real) e Auditoria
 */
class PlanEndToEndFlowsTest extends TestCase
{
    use CreatesFixtures, RefreshDatabase;

    public function test_todos_os_planos_funcionam_isolam_modulos_e_salvam_dados_reais(): void
    {
        $this->seedPermissions();
        $planos = PlanCatalog::ensureCommercialPlans()->keyBy('slug');

        $essencial = $planos->get('essencial');
        $profissional = $planos->get('profissional');
        $enterprise = $planos->get('enterprise');

        $this->assertNotNull($essencial);
        $this->assertNotNull($profissional);
        $this->assertNotNull($enterprise);

        // 1. Novo cadastro nasce bloqueado em pending_payment.
        $this->post(route('register.store'), [
            'name' => 'Fernanda Gestora',
            'email' => 'fernanda@operacao.local',
            'password' => 'Senha-Forte-123',
            'password_confirmation' => 'Senha-Forte-123',
        ])->assertRedirect(route('billing.index'));

        $usuario = User::where('email', 'fernanda@operacao.local')->firstOrFail();

        // Bloqueado em todos os módulos antes de pagar.
        foreach (['dashboard', 'orders.index', 'tickets.index', 'agenda.index', 'gps.index', 'movements.index', 'financial.index', 'reports.index', 'organization.index', 'audit.index'] as $rota) {
            $this->get(route($rota))->assertRedirect(route('billing.index'));
        }

        // 2. Contrata e confirma pagamento do plano ESSENCIAL.
        $this->contratarEConfirmar($usuario, $essencial->id);
        $this->actingAs($usuario->fresh());

        // Dashboard executivo abre com a saudação personalizada.
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bem‑vindo de volta, Fernanda Gestora')
            ->assertSee('Plano Essencial');

        // Cria e salva Cliente real.
        $this->post(route('clients.store'), [
            'name' => 'Clínica Exemplo Ltda',
            'trade_name' => 'Clínica Exemplo',
            'email' => 'contato@clinicaexemplo.local',
            'phone' => '(11) 3000-1000',
            'status' => 'active',
        ])->assertRedirect();

        $cliente = Client::query()->where('name', 'Clínica Exemplo Ltda')->firstOrFail();

        // Cria e salva Ordem de Serviço real no plano Essencial.
        $this->post(route('orders.store'), [
            'client_id' => $cliente->id,
            'title' => 'Manutenção preventiva de nobreak',
            'priority' => 'normal',
            'status' => 'open',
        ])->assertRedirect();

        $this->assertDatabaseHas('service_orders', [
            'company_id' => $usuario->company_id,
            'title' => 'Manutenção preventiva de nobreak',
        ]);

        // Cria e salva Chamado real no plano Essencial.
        $categoria = ServiceCategory::query()->create([
            'company_id' => $usuario->company_id,
            'name' => 'Manutenção Elétrica',
            'slug' => 'manutencao-eletrica',
            'active' => true,
        ]);

        $this->post(route('tickets.store'), [
            'client_id' => $cliente->id,
            'category' => $categoria->slug,
            'subject' => 'Alarme sonoro no painel central',
            'description' => 'Equipamento emitindo sinal contínuo desde as 08h.',
            'priority' => 'high',
        ])->assertRedirect();

        $this->assertDatabaseHas('tickets', [
            'company_id' => $usuario->company_id,
            'subject' => 'Alarme sonoro no painel central',
        ]);

        // Cria e salva Compromisso na Agenda real no plano Essencial.
        $tecnico = Technician::query()->create([
            'company_id' => $usuario->company_id,
            'name' => 'Lucas Técnico',
            'status' => 'available',
        ]);

        $this->post(route('agenda.store'), [
            'technician_id' => $tecnico->id,
            'client_id' => $cliente->id,
            'title' => 'Visita técnica agendada',
            'type' => 'visit',
            'starts_at' => now()->addDay()->setTime(9, 0)->format('Y-m-d H:i:s'),
            'ends_at' => now()->addDay()->setTime(10, 30)->format('Y-m-d H:i:s'),
        ])->assertRedirect();

        $this->assertDatabaseHas('appointments', [
            'company_id' => $usuario->company_id,
            'title' => 'Visita técnica agendada',
        ]);

        // Módulos fora do Essencial seguem bloqueados no backend.
        foreach (['gps.index', 'movements.index', 'financial.index', 'reports.index', 'organization.index', 'audit.index'] as $rota) {
            $this->get(route($rota))->assertRedirect(route('billing.index'));
        }

        // 3. Upgrade para o plano PROFISSIONAL.
        $this->contratarEConfirmar($usuario, $profissional->id);
        $this->actingAs($usuario->fresh());

        // Agora GPS, Estoque e Financeiro abrem e salvam no banco.
        $this->get(route('gps.index'))->assertOk();
        $this->get(route('movements.index'))->assertOk();
        $this->get(route('financial.index'))->assertOk();

        $produto = Product::query()->create([
            'company_id' => $usuario->company_id,
            'name' => 'Bateria selada 12V',
            'sku' => 'BAT-12V-01',
            'unit' => 'unit',
            'cost' => 80.00,
            'price' => 150.00,
            'reorder_point' => 5,
            'status' => 'active',
        ]);

        $this->post(route('movements.store'), [
            'produto_id' => $produto->id,
            'tipo' => 'purchase',
            'quantidade' => 10,
            'custo_unitario' => 80.00,
            'observacao' => 'Entrada inicial de estoque',
        ])->assertRedirect();

        $this->assertDatabaseHas('stock_movements', [
            'company_id' => $usuario->company_id,
            'product_id' => $produto->id,
            'type' => 'purchase',
        ]);

        $this->post(route('financial.store'), [
            'tipo' => 'revenue',
            'categoria' => 'visita_tecnica',
            'descricao' => 'Fatura da manutenção preventiva',
            'valor' => 450.00,
            'vencimento' => now()->addDays(10)->toDateString(),
            'cliente_id' => $cliente->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('financial_records', [
            'company_id' => $usuario->company_id,
            'description' => 'Fatura da manutenção preventiva',
        ]);

        // Relatórios, Organização e Auditoria seguem bloqueados no Profissional.
        foreach (['reports.index', 'organization.index', 'audit.index'] as $rota) {
            $this->get(route($rota))->assertRedirect(route('billing.index'));
        }

        // 4. Upgrade para o plano ENTERPRISE.
        $this->contratarEConfirmar($usuario, $enterprise->id);
        $this->actingAs($usuario->fresh());

        $this->get(route('reports.index'))->assertOk();
        $this->get(route('organization.index'))->assertOk();
        $this->get(route('audit.index'))->assertOk();

        // Cria e salva nova Filial em Organização no plano Enterprise.
        $this->post(route('organization.branches.store'), [
            'name' => 'Filial Campinas',
            'type' => 'filial',
            'active' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('branches', [
            'company_id' => $usuario->company_id,
            'name' => 'Filial Campinas',
        ]);
    }

    private function contratarEConfirmar(User $usuario, int $planId): void
    {
        $this->post(route('billing.checkout'), [
            'plan_id' => $planId,
            'method' => 'pix',
        ])->assertRedirect();

        $pagamento = SubscriptionPayment::query()
            ->where('company_id', $usuario->company_id)
            ->where('plan_id', $planId)
            ->latest('id')
            ->firstOrFail();

        $this->post(route('billing.sandbox.confirm', $pagamento))
            ->assertRedirect(route('dashboard'));
    }
}
