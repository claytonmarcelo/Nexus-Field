<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\DeliveryEvidence;
use App\Models\ServiceOrder;
use App\Models\Technician;
use App\Models\TechnicianLocation;
use App\Support\SettingsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesFixtures;
use Tests\TestCase;

class FieldRadarTest extends TestCase
{
    use CreatesFixtures, RefreshDatabase;

    private const FOTO_PIXEL = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public function test_sincronizacao_offline_grava_pontos_com_bateria_e_aparelho(): void
    {
        $this->seedPermissions();
        $empresa = $this->makeCompany('radar-offline');
        $usuario = $this->makeUser('technician', $empresa, 'tec-offline@test.local');
        $tecnico = Technician::query()->create([
            'company_id' => $empresa->id,
            'user_id' => $usuario->id,
            'name' => 'Carlos Campo',
            'phone' => '(11) 98888-7777',
            'status' => 'available',
        ]);

        $this->actingAs($usuario->fresh())
            ->postJson(route('gps.sync'), [
                'events' => [
                    [
                        'latitude' => -23.55052,
                        'longitude' => -46.633308,
                        'battery_level' => 72,
                        'battery_charging' => false,
                        'event_status' => 'offline_buffered',
                        'device_model' => 'Galaxy A55',
                        'recorded_at' => now()->subMinutes(10)->toIso8601String(),
                    ],
                    [
                        'latitude' => -23.55110,
                        'longitude' => -46.634000,
                        'battery_level' => 68,
                        'battery_charging' => false,
                        'event_status' => 'reconnected',
                        'device_model' => 'Galaxy A55',
                        'recorded_at' => now()->subMinutes(2)->toIso8601String(),
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['status' => 'ok', 'sincronizados' => 2]);

        $this->assertSame(2, TechnicianLocation::query()->where('technician_id', $tecnico->id)->where('is_offline_sync', true)->count());
        $tecnico->refresh();
        $this->assertSame(68, $tecnico->battery_level);
        $this->assertSame('Galaxy A55', $tecnico->device_model);
    }

    public function test_trava_sequencial_e_geofencing_de_50m_bloqueiam_e_liberam_evidencia(): void
    {
        $this->seedPermissions();
        $empresa = $this->makeCompany('radar-geo');
        $usuario = $this->makeUser('technician', $empresa, 'tec-geo@test.local');
        $tecnico = Technician::query()->create([
            'company_id' => $empresa->id,
            'user_id' => $usuario->id,
            'name' => 'Mariana Rota',
            'status' => 'available',
        ]);
        $cliente = Client::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Cliente Centro',
            'status' => 'active',
        ]);

        $ordem1 = $this->ordem($empresa, $cliente, $tecnico, 'OS-SEQ-01', -23.5505200, -46.6333080, now()->addHour());
        $ordem2 = $this->ordem($empresa, $cliente, $tecnico, 'OS-SEQ-02', -23.5520000, -46.6350000, now()->addHours(2));

        // 1) Tentar concluir parada 2 antes da 1 => bloqueado (422).
        $this->actingAs($usuario->fresh())
            ->postJson(route('field.evidence.store', $ordem2), [
                'receiver_name' => 'João Silva',
                'receiver_role' => 'employee',
                'facade_photo_data' => self::FOTO_PIXEL,
                'product_photo_data' => self::FOTO_PIXEL,
                'latitude' => -23.5520000,
                'longitude' => -46.6350000,
            ])
            ->assertStatus(422)
            ->assertJson(['code' => 'ROUTE_OR_GEOFENCE_BLOCKED']);

        // 2) Tentar concluir parada 1 fora do raio de 50m (~220m) => bloqueado (422).
        $this->actingAs($usuario->fresh())
            ->postJson(route('field.evidence.store', $ordem1), [
                'receiver_name' => 'João Silva',
                'receiver_role' => 'employee',
                'facade_photo_data' => self::FOTO_PIXEL,
                'product_photo_data' => self::FOTO_PIXEL,
                'latitude' => -23.5525200,
                'longitude' => -46.6333080,
            ])
            ->assertStatus(422)
            ->assertJson(['geofence_radius_meters' => 50]);

        // 3) Dentro do raio (mesma coordenada) com as 2 fotos e vínculo => 201 e destrava parada 2.
        $this->actingAs($usuario->fresh())
            ->postJson(route('field.evidence.store', $ordem1), [
                'receiver_name' => 'Maria Proprietária',
                'receiver_role' => 'owner',
                'facade_photo_data' => self::FOTO_PIXEL,
                'product_photo_data' => self::FOTO_PIXEL,
                'latitude' => -23.5505200,
                'longitude' => -46.6333080,
                'battery_level' => 84,
            ])
            ->assertCreated()
            ->assertJsonPath('evidencia.receiver_role', 'owner');

        $this->assertSame(1, DeliveryEvidence::query()->where('service_order_id', $ordem1->id)->count());

        // Agora parada 2 está liberada dentro do raio.
        $this->actingAs($usuario->fresh())
            ->postJson(route('field.evidence.store', $ordem2), [
                'receiver_name' => 'Pedro Equipe',
                'receiver_role' => 'employee',
                'facade_photo_data' => self::FOTO_PIXEL,
                'product_photo_data' => self::FOTO_PIXEL,
                'latitude' => -23.5520000,
                'longitude' => -46.6350000,
            ])
            ->assertCreated();
    }

    public function test_raio_de_geofencing_configuravel_por_empresa(): void
    {
        $this->seedPermissions();
        $empresa = $this->makeCompany('radar-cfg');
        CompanySetting::query()->create([
            'company_id' => $empresa->id,
            'key' => SettingsCatalog::RAIO_GEOFENCE_ROTA,
            'value' => ['value' => 300],
        ]);
        $usuario = $this->makeUser('technician', $empresa, 'tec-cfg@test.local');
        $tecnico = Technician::query()->create([
            'company_id' => $empresa->id,
            'user_id' => $usuario->id,
            'name' => 'Ana Config',
            'status' => 'available',
        ]);
        $cliente = Client::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Cliente Bairro',
            'status' => 'active',
        ]);
        $ordem = $this->ordem($empresa, $cliente, $tecnico, 'OS-CFG-01', -23.5505200, -46.6333080, now()->addHour());

        // ~222m de distância: recusado no padrão 50m, mas aceito com raio 300m da empresa.
        $this->actingAs($usuario->fresh())
            ->postJson(route('field.evidence.store', $ordem), [
                'receiver_name' => 'Carlos Recebedor',
                'receiver_role' => 'employee',
                'facade_photo_data' => self::FOTO_PIXEL,
                'product_photo_data' => self::FOTO_PIXEL,
                'latitude' => -23.5525200,
                'longitude' => -46.6333080,
            ])
            ->assertCreated()
            ->assertJsonPath('evidencia.geofence_radius_meters', 300);
    }

    public function test_isolamento_multi_tenant_nas_evidencias(): void
    {
        $this->seedPermissions();
        $empresaA = $this->makeCompany('radar-emp-a');
        $empresaB = $this->makeCompany('radar-emp-b');
        $adminB = $this->makeUser('administrator', $empresaB, 'admin-b@test.local');
        $tecnicoA = Technician::query()->create([
            'company_id' => $empresaA->id,
            'name' => 'Técnico Empresa A',
            'status' => 'available',
        ]);

        $this->actingAs($adminB)
            ->getJson(route('gps.evidences', $tecnicoA))
            ->assertNotFound();
    }

    public function test_alerta_de_celular_desligado_e_mensagens_bidirecionais_salvam_no_banco(): void
    {
        $this->seedPermissions();
        $empresa = $this->makeCompany('radar-msg');
        $admin = $this->makeUser('administrator', $empresa, 'central-msg@test.local');
        $tecUser = $this->makeUser('technician', $empresa, 'tec-msg@test.local');
        $tecnico = Technician::query()->create([
            'company_id' => $empresa->id,
            'user_id' => $tecUser->id,
            'name' => 'Roberto Externo',
            'phone' => '(21) 99999-1111',
            'device_model' => 'iPhone 15',
            'last_signal_status' => 'power_off',
            'status' => 'busy',
        ]);

        // 1) /gps e /gps/ao-vivo exibem alerta de celular desligado com botão de ligar.
        $resp = $this->actingAs($admin)->getJson(route('gps.live'))->assertOk();
        $this->assertSame(1, $resp->json('resumo_alertas.com_alerta'));
        $this->assertTrue($resp->json('tecnicos.0.celular_desligado'));
        $this->assertSame('21999991111', $resp->json('tecnicos.0.telefone_digitos'));

        $this->actingAs($admin)->get(route('gps.index'))
            ->assertOk()
            ->assertSee('Celulares desligados ou sem sinal recente')
            ->assertSee('tel:21999991111', false)
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self), payment=()');

        // 2) Central envia alerta de verificação para o funcionário.
        $this->actingAs($admin)->postJson(route('field.messages.store'), [
            'technician_id' => $tecnico->id,
            'message' => 'Favor confirmar sua localização imediatamente.',
        ])->assertCreated()->assertJson(['direction' => 'central_to_technician']);

        $this->assertDatabaseHas('notifications', [
            'company_id' => $empresa->id,
            'user_id' => $tecUser->id,
            'type' => 'central_alert',
        ]);

        // 3) Funcionário responde da rua e a mensagem fica salva na Central.
        $this->actingAs($tecUser->fresh())->postJson(route('field.messages.store'), [
            'message' => 'Estou no cliente, celular reiniciou por atualização.',
            'battery_level' => 65,
        ])->assertCreated()->assertJson(['direction' => 'technician_to_central']);

        $this->assertDatabaseHas('notifications', [
            'company_id' => $empresa->id,
            'user_id' => $admin->id,
            'type' => 'field_message',
        ]);
    }

    private function ordem(
        Company $empresa,
        Client $cliente,
        Technician $tecnico,
        string $numero,
        float $lat,
        float $lng,
        mixed $inicio,
    ): ServiceOrder {
        return ServiceOrder::query()->create([
            'company_id' => $empresa->id,
            'client_id' => $cliente->id,
            'technician_id' => $tecnico->id,
            'number' => $numero,
            'title' => 'Entrega '.$numero,
            'status' => 'open',
            'latitude' => $lat,
            'longitude' => $lng,
            'scheduled_starts_at' => $inicio,
        ]);
    }
}
