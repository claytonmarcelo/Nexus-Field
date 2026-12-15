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
use App\Models\Technician;
use App\Models\Ticket;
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
            'features' => ['fsm', 'agenda'],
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
            'features' => ['fsm'],
            'is_active' => false,
        ]);

        $this->get(route('plans.index'))
            ->assertOk()
            ->assertSee('Essencial')
            ->assertSee('R$ 199,90')
            ->assertSee('Criar conta')
            ->assertDontSee('Legado Descontinuado');
    }

    public function test_pagina_de_planos_marca_o_plano_atual_do_usuario_autenticado(): void
    {
        $this->seedPermissions();
        $company = $this->makeCompany('plano-atual');
        $user = $this->makeUser('administrator', $company, 'plano@test.local');

        $this->actingAs($user)
            ->get(route('plans.index'))
            ->assertOk()
            ->assertSee('Plano atual')
            ->assertSee('Voltar ao painel');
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
