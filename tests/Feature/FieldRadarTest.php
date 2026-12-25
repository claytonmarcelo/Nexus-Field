<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\DeliveryEvidence;
use App\Models\FieldRouteAlert;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderCheckin;
use App\Models\Technician;
use App\Models\TechnicianLocation;
use App\Models\User;
use App\Support\SettingsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

    public function test_alerta_fora_de_rota_e_bateria_30_grava_garantia_mensal_e_justificativa(): void
    {
        $this->seedPermissions();
        $empresa = $this->makeCompany('radar-bateria');
        $admin = $this->makeUser('administrator', $empresa, 'admin-bat@test.local');
        $tecUser = $this->makeUser('technician', $empresa, 'tec-bat@test.local');
        $tecnico = Technician::query()->create([
            'company_id' => $empresa->id,
            'user_id' => $tecUser->id,
            'name' => 'Lucas Externo',
            'phone' => '(11) 97777-2222',
            'status' => 'busy',
        ]);
        $cliente = Client::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Cliente Paulistano',
            'status' => 'active',
        ]);
        $ordem = $this->ordem($empresa, $cliente, $tecnico, 'OS-BAT-01', -23.5505200, -46.6333080, now()->addHour());

        // 1) Bateria acima de 30% fora da rota => NÃO dispara alerta.
        $this->actingAs($tecUser->fresh())
            ->postJson(route('gps.localizacao'), [
                'latitude' => -23.5560000,
                'longitude' => -46.6333080,
                'battery_level' => 31,
                'battery_charging' => false,
                'service_order_id' => $ordem->id,
            ])
            ->assertOk()
            ->assertJsonPath('alerta_ativo', null);

        // 2) Bateria em 30% carregando fora da rota => NÃO dispara alerta.
        $this->actingAs($tecUser->fresh())
            ->postJson(route('gps.localizacao'), [
                'latitude' => -23.5560000,
                'longitude' => -46.6333080,
                'battery_level' => 30,
                'battery_charging' => true,
                'service_order_id' => $ordem->id,
            ])
            ->assertOk()
            ->assertJsonPath('alerta_ativo', null);

        // 3) Bateria em 30% NÃO carregando e DENTRO da rota (<250m) => NÃO dispara alerta.
        $this->actingAs($tecUser->fresh())
            ->postJson(route('gps.localizacao'), [
                'latitude' => -23.5506000,
                'longitude' => -46.6333080,
                'battery_level' => 30,
                'battery_charging' => false,
                'service_order_id' => $ordem->id,
            ])
            ->assertOk()
            ->assertJsonPath('alerta_ativo', null);

        // 4) Bateria em 30% NÃO carregando e FORA da rota (~609m) => DISPARA alerta com protocolo mensal!
        $disparo = $this->actingAs($tecUser->fresh())
            ->postJson(route('gps.localizacao'), [
                'latitude' => -23.5560000,
                'longitude' => -46.6333080,
                'battery_level' => 30,
                'battery_charging' => false,
                'device_model' => 'Moto G84',
                'service_order_id' => $ordem->id,
            ])
            ->assertOk()
            ->assertJsonPath('alerta_ativo.battery_level', 30)
            ->assertJsonPath('alerta_ativo.status', 'pending');

        $alertaId = (int) $disparo->json('alerta_ativo.id');
        $protocolo = (string) $disparo->json('alerta_ativo.protocol');
        $this->assertStringStartsWith('MON-'.now()->format('Ym').'-', $protocolo);

        $this->assertDatabaseHas('notifications', [
            'company_id' => $empresa->id,
            'user_id' => $tecUser->id,
            'type' => 'route_battery_alert',
        ]);
        $this->assertDatabaseHas('notifications', [
            'company_id' => $empresa->id,
            'user_id' => $admin->id,
            'type' => 'route_battery_alert',
        ]);

        // 5) Registra prova técnica de exibição do modal + som + vibração.
        $this->actingAs($tecUser->fresh())
            ->postJson(route('field.alerts.displayed', $alertaId), [
                'channels' => ['modal', 'sound', 'vibration'],
            ])
            ->assertOk()
            ->assertJsonPath('alerta.alert_channels', ['notification', 'modal', 'sound', 'vibration']);

        $alerta = FieldRouteAlert::query()->findOrFail($alertaId);
        $this->assertNotNull($alerta->modal_displayed_at);

        // 6) Colaborador informa motivo da saída de rota e confirma carregador.
        $this->actingAs($tecUser->fresh())
            ->postJson(route('field.alerts.justify', $alertaId), [
                'justification' => 'Desvio por bloqueio na avenida e parei para conectar no carregador veicular.',
                'charger_confirmed' => true,
                'battery_level' => 29,
            ])
            ->assertOk()
            ->assertJsonPath('alerta.status', 'justified')
            ->assertJsonPath('alerta.charger_confirmed', true);

        $this->assertDatabaseHas('notifications', [
            'company_id' => $empresa->id,
            'user_id' => $admin->id,
            'type' => 'route_battery_justified',
        ]);

        // 7) Garantia mensal aparece tanto no /gps quanto em /gps/alertas-mensais e /campo.
        $this->actingAs($admin)->getJson(route('gps.monthly-alerts', ['mes' => now()->format('Y-m')]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('justificados', 1)
            ->assertJsonPath('pendentes', 0)
            ->assertJsonPath('registros.0.protocol', $protocolo);

        $this->actingAs($admin)->get(route('gps.index'))
            ->assertOk()
            ->assertSee('Garantia Mensal de Monitoramento')
            ->assertSee($protocolo)
            ->assertSee('Carregador confirmado');

        $this->actingAs($tecUser->fresh())->get(route('field.app'))
            ->assertOk()
            ->assertSee('Monitoramento Rigoroso')
            ->assertSee($protocolo);
    }

    public function test_configuracao_personalizada_e_isolamento_de_alerta_de_rota(): void
    {
        $this->seedPermissions();
        $empresaA = $this->makeCompany('radar-cfg-a');
        $adminA = $this->makeUser('administrator', $empresaA, 'admin-ca@test.local');
        $tecUserA = $this->makeUser('technician', $empresaA, 'tec-ca@test.local');
        $tecnicoA = Technician::query()->create([
            'company_id' => $empresaA->id,
            'user_id' => $tecUserA->id,
            'name' => 'Fernanda Personalizada',
            'status' => 'busy',
        ]);
        $clienteA = Client::query()->create([
            'company_id' => $empresaA->id,
            'name' => 'Cliente Alpha',
            'status' => 'active',
        ]);
        $ordemA = $this->ordem($empresaA, $clienteA, $tecnicoA, 'OS-PERS-01', -23.5505200, -46.6333080, now()->addHour());

        // Empresa personaliza toque e mensagem via /configuracoes.
        $this->actingAs($adminA)->put(route('settings.update'), [
            'name' => $empresaA->name,
            'alerta_bateria_limite' => '35',
            'alerta_desvio_rota_metros' => '200',
            'alerta_rota_bateria_toque' => 'radar',
            'alerta_rota_bateria_mensagem' => 'ALERTA {nome}: bateria {bateria}% fora da {ordem} ({distancia}m).',
            'varredura_ordens_atrasadas' => '1',
            'varredura_vencimentos' => '1',
            'varredura_agenda' => '1',
        ])->assertSessionHas('status');

        $resp = $this->actingAs($tecUserA->fresh())
            ->postJson(route('gps.localizacao'), [
                'latitude' => -23.5540000,
                'longitude' => -46.6333080,
                'battery_level' => 34,
                'battery_charging' => false,
                'service_order_id' => $ordemA->id,
            ])
            ->assertOk()
            ->assertJsonPath('alerta_ativo.sound_profile', 'radar');

        $this->assertStringContainsString('ALERTA Fernanda Personalizada: bateria 34% fora da OS-PERS-01', (string) $resp->json('alerta_ativo.custom_message'));

        $alertaId = (int) $resp->json('alerta_ativo.id');

        // Outro técnico/empresa NÃO pode justificar alerta alheio.
        $empresaB = $this->makeCompany('radar-cfg-b');
        $tecUserB = $this->makeUser('technician', $empresaB, 'tec-cb@test.local');
        Technician::query()->create([
            'company_id' => $empresaB->id,
            'user_id' => $tecUserB->id,
            'name' => 'Intruso Empresa B',
            'status' => 'available',
        ]);

        $this->actingAs($tecUserB->fresh())
            ->postJson(route('field.alerts.justify', $alertaId), [
                'justification' => 'Tentativa indevida de outra empresa',
            ])
            ->assertNotFound();

        $this->actingAs($adminA)
            ->postJson(route('field.alerts.justify', $alertaId), [
                'justification' => 'Admin não é o técnico do alerta',
            ])
            ->assertForbidden();
    }

    public function test_busca_e_geocodificacao_reversa_brasil_com_viacep_e_fallback_photon(): void
    {
        $this->seedPermissions();
        $empresa = $this->makeCompany('radar-geo-br');
        $admin = $this->makeUser('administrator', $empresa, 'admin-geobr@test.local');

        Http::fake([
            'https://nominatim.openstreetmap.org/search*' => Http::sequence()
                ->push([
                    [
                        'lat' => '-22.988123',
                        'lon' => '-43.248456',
                        'category' => 'highway',
                        'type' => 'footway',
                        'name' => 'Viela da Paz',
                        'display_name' => 'Viela da Paz, Rocinha, Zona Sul, Rio de Janeiro, RJ, 22451-263, Brasil',
                        'boundingbox' => ['-22.989', '-22.987', '-43.249', '-43.247'],
                        'address' => [
                            'footway' => 'Viela da Paz',
                            'quarter' => 'Rocinha',
                            'suburb' => 'São Conrado',
                            'city' => 'Rio de Janeiro',
                            'state' => 'Rio de Janeiro',
                            'ISO3166-2-lvl4' => 'BR-RJ',
                            'postcode' => '22451-263',
                        ],
                    ],
                ], 200)
                ->push([
                    [
                        'lat' => '-22.987500',
                        'lon' => '-43.248100',
                        'category' => 'highway',
                        'type' => 'residential',
                        'name' => 'Estrada da Gávea',
                        'display_name' => 'Estrada da Gávea, Rocinha, Rio de Janeiro, RJ, 22451-263, Brasil',
                        'address' => [
                            'road' => 'Estrada da Gávea',
                            'suburb' => 'Rocinha',
                            'city' => 'Rio de Janeiro',
                            'state' => 'Rio de Janeiro',
                            'ISO3166-2-lvl4' => 'BR-RJ',
                            'postcode' => '22451-263',
                        ],
                    ],
                ], 200)
                ->push([], 503),
            'https://viacep.com.br/ws/22451263/json/' => Http::response([
                'cep' => '22451-263',
                'logradouro' => 'Estrada da Gávea',
                'bairro' => 'Rocinha',
                'localidade' => 'Rio de Janeiro',
                'uf' => 'RJ',
            ], 200),
            'https://photon.komoot.io/api*' => Http::response([
                'features' => [
                    [
                        'geometry' => ['coordinates' => [-43.2472, -22.9888]],
                        'properties' => [
                            'name' => 'Beco do Carmo',
                            'osm_key' => 'highway',
                            'osm_value' => 'alley',
                            'locality' => 'Rocinha',
                            'district' => 'São Conrado',
                            'city' => 'Rio de Janeiro',
                            'state' => 'Rio de Janeiro',
                            'countrycode' => 'BR',
                            'postcode' => '22451-263',
                        ],
                    ],
                ],
            ], 200),
            'https://nominatim.openstreetmap.org/reverse*' => Http::response([
                'lat' => '-22.988123',
                'lon' => '-43.248456',
                'category' => 'highway',
                'type' => 'alley',
                'display_name' => 'Beco da União, Rocinha, Rio de Janeiro, RJ, 22451-263, Brasil',
                'address' => [
                    'alley' => 'Beco da União',
                    'house_number' => '18',
                    'quarter' => 'Rocinha',
                    'suburb' => 'São Conrado',
                    'city' => 'Rio de Janeiro',
                    'state' => 'Rio de Janeiro',
                    'ISO3166-2-lvl4' => 'BR-RJ',
                    'postcode' => '22451-263',
                ],
            ], 200),
        ]);

        // 1. Busca de viela/comunidade no RJ
        $this->actingAs($admin)->getJson(route('gps.geo.search', ['q' => 'Viela da Paz Rocinha']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('resultados.0.tipo_via', 'Viela / Passagem')
            ->assertJsonPath('resultados.0.sub_bairro', 'Rocinha')
            ->assertJsonPath('resultados.0.cidade', 'Rio de Janeiro')
            ->assertJsonPath('resultados.0.uf', 'RJ')
            ->assertJsonPath('resultados.0.fonte', 'OpenStreetMap Brasil')
            ->assertJsonPath('resultados.0.street_view_url', 'https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=-22.988123,-43.248456');

        // 2. Busca por CEP brasileiro via ViaCEP + Nominatim
        $this->actingAs($admin)->getJson(route('gps.geo.search', ['q' => '22451-263']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('resultados.0.cep', '22451-263')
            ->assertJsonPath('resultados.0.fonte', 'ViaCEP + OpenStreetMap');

        // 3. Fallback automático para Photon quando Nominatim retorna 503
        $this->actingAs($admin)->getJson(route('gps.geo.search', ['q' => 'Beco do Carmo RJ']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('resultados.0.tipo_via', 'Beco / Servidão')
            ->assertJsonPath('resultados.0.fonte', 'Photon OSM Brasil');

        // 4. Geocodificação reversa (zoom 18) para clique livre no mapa
        $this->actingAs($admin)->getJson(route('gps.geo.reverse', ['lat' => -22.988123, 'lng' => -43.248456]))
            ->assertOk()
            ->assertJsonPath('disponivel', true)
            ->assertJsonPath('logradouro', 'Beco da União')
            ->assertJsonPath('tipo_via', 'Beco / Servidão')
            ->assertJsonPath('numero', '18')
            ->assertJsonPath('sub_bairro', 'Rocinha')
            ->assertJsonPath('uf', 'RJ');

        // 5. Validações e renderização das 4 camadas no /gps (inclusive com 0 técnicos) e /dashboard
        $this->actingAs($admin)->getJson(route('gps.geo.search', ['q' => 'a']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q']);

        $this->actingAs($admin)->getJson(route('gps.geo.reverse', ['lat' => 95, 'lng' => -200]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lat', 'lng']);

        $this->actingAs($admin)->get(route('gps.index'))
            ->assertOk()
            ->assertSee('id="nf-gps-mapa"', false)
            ->assertSee('Ruas &amp; Vielas', false)
            ->assertSee('Satélite + Ruas', false)
            ->assertDontSee('Mapa Limpo', false)
            ->assertSee('data-nf-geo-search-url', false)
            ->assertSee('data-nf-geo-reverse-url', false);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('nf-radar-box', false)
            ->assertSee('data-nf-radar-mode="tactic"', false)
            ->assertSee('data-nf-radar-mode="satellite"', false)
            ->assertSee('Ruas &amp; Vielas', false)
            ->assertSee('Satélite + Ruas', false)
            ->assertDontSee('Mapa Limpo', false)
            ->assertDontSee('nf-fr-radar-overlay', false)
            ->assertSee('data-nf-fr-stat="online"', false)
            ->assertSee('data-nf-geo-search-url', false);

        // Confirma que /gps/ao-vivo entrega ordens ativas reais com coordenadas para o mapa.
        $clienteOrdem = Client::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Cliente Copacabana',
            'status' => 'active',
        ]);
        $tecnicoOrdem = Technician::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Técnico Zona Sul',
            'status' => 'available',
        ]);
        $this->ordem($empresa, $clienteOrdem, $tecnicoOrdem, 'OS-MAPA-RJ-01', -22.971177, -43.182543, now()->addHour());

        $this->actingAs($admin)->getJson(route('gps.live'))
            ->assertOk()
            ->assertJsonPath('ordens_ativas.0.numero', 'OS-MAPA-RJ-01')
            ->assertJsonPath('ordens_ativas.0.cliente', 'Cliente Copacabana');

        $this->post(route('logout'));
        $this->get(route('gps.geo.search', ['q' => 'Copacabana']))->assertRedirect(route('login'));

        // Confirma que o preloader global NÃO duplica `background:` dentro de `.nf-preloader` (sem quadrado).
        $htmlLogin = $this->get(route('login'))->assertOk()->getContent();
        preg_match('/<div class="nf-preloader[^"]*" style="([^"]*)"/', $htmlLogin, $mPreloader);
        $this->assertNotEmpty($mPreloader, 'Preloader deve estar presente em /login');
        $this->assertStringNotContainsString('background:', $mPreloader[1]);
    }

    public function test_anti_idor_campo_bloqueia_evidencia_mensagem_alheia_e_acesso_cliente(): void
    {
        $this->seedPermissions();
        $empresa = $this->makeCompany('radar-idor');
        $userA = $this->makeUser('technician', $empresa, 'tec-idor-a@test.local');
        $tecA = Technician::query()->create([
            'company_id' => $empresa->id,
            'user_id' => $userA->id,
            'name' => 'Técnico A',
            'status' => 'available',
        ]);
        $userB = User::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Usuário technician B',
            'email' => 'tec-idor-b@test.local',
            'password' => 'Senha-Forte-123',
            'status' => 'active',
        ]);
        $userB->roles()->attach($userA->roles->first()->id);
        $tecB = Technician::query()->create([
            'company_id' => $empresa->id,
            'user_id' => $userB->id,
            'name' => 'Técnico B',
            'status' => 'available',
        ]);
        $cliente = Client::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Cliente IDOR',
            'status' => 'active',
        ]);
        $ordemDeA = $this->ordem($empresa, $cliente, $tecA, 'OS-IDOR-01', -22.9068, -43.1729, now()->addHour());

        // Técnico B não pode registrar evidência na OS do Técnico A (403).
        $this->actingAs($userB->fresh())
            ->postJson(route('field.evidence.store', $ordemDeA), [
                'receiver_name' => 'Intruso',
                'receiver_role' => 'employee',
                'facade_photo_data' => self::FOTO_PIXEL,
                'product_photo_data' => self::FOTO_PIXEL,
                'latitude' => -22.9068,
                'longitude' => -43.1729,
            ])
            ->assertForbidden();

        // Técnico B não pode vincular mensagem à OS do Técnico A nem se passar pelo Técnico A (403).
        $this->actingAs($userB->fresh())
            ->postJson(route('field.messages.store'), [
                'service_order_id' => $ordemDeA->id,
                'message' => 'Tentativa de vincular OS alheia.',
            ])
            ->assertForbidden();

        $this->actingAs($userB->fresh())
            ->postJson(route('field.messages.store'), [
                'technician_id' => $tecA->id,
                'message' => 'Tentativa de falsificar remetente.',
            ])
            ->assertForbidden();

        // Cliente vinculado não pode abrir o Aplicativo de Campo (403).
        $usuarioCliente = $this->makeUser('client', $empresa, 'cliente-idor@test.local');
        $usuarioCliente->forceFill(['client_id' => $cliente->id])->save();
        $this->actingAs($usuarioCliente->fresh())
            ->get(route('field.app'))
            ->assertForbidden();

        // Técnico autorizado vê cabeçalho compacto com logo proporcional e barra inferior mobile dedicada.
        $this->actingAs($userA->fresh())
            ->get(route('field.app'))
            ->assertOk()
            ->assertSee('nf-field-app-hero', false)
            ->assertSee('nf-field-app-logo', false)
            ->assertSee('nf-mobile-nav', false)
            ->assertSee('Técnico de Campo');
    }

    public function test_cliente_nao_envia_alerta_campo_nem_ve_evidencias_de_outro_cliente(): void
    {
        $this->seedPermissions();
        $empresa = $this->makeCompany('radar-cli-idor');
        $tecnico = Technician::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Técnico Compartilhado',
            'status' => 'available',
        ]);
        $clienteA = Client::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Cliente Alpha',
            'status' => 'active',
        ]);
        $clienteB = Client::query()->create([
            'company_id' => $empresa->id,
            'name' => 'Cliente Beta',
            'status' => 'active',
        ]);

        $ordemA = $this->ordem($empresa, $clienteA, $tecnico, 'OS-CLI-A', -22.9068, -43.1729, now()->addHour());
        $ordemB = $this->ordem($empresa, $clienteB, $tecnico, 'OS-CLI-B', -22.9100, -43.1800, now()->addHours(2));

        // Vincula check-in do técnico à ordem do cliente A para que o técnico seja visível na carteira dele.
        ServiceOrderCheckin::query()->create([
            'company_id' => $empresa->id,
            'service_order_id' => $ordemA->id,
            'technician_id' => $tecnico->id,
            'checkin_at' => now(),
            'status' => 'checked_in',
        ]);

        DeliveryEvidence::query()->create([
            'company_id' => $empresa->id,
            'technician_id' => $tecnico->id,
            'service_order_id' => $ordemA->id,
            'receiver_name' => 'Recebedor Alpha',
            'receiver_role' => DeliveryEvidence::ROLE_OWNER,
            'facade_photo_data' => self::FOTO_PIXEL,
            'product_photo_data' => self::FOTO_PIXEL,
            'latitude' => -22.9068,
            'longitude' => -43.1729,
            'geofence_radius_meters' => 50,
            'captured_at' => now(),
            'server_recorded_at' => now(),
        ]);

        DeliveryEvidence::query()->create([
            'company_id' => $empresa->id,
            'technician_id' => $tecnico->id,
            'service_order_id' => $ordemB->id,
            'receiver_name' => 'Recebedor Sigiloso Beta',
            'receiver_role' => DeliveryEvidence::ROLE_EMPLOYEE,
            'facade_photo_data' => self::FOTO_PIXEL,
            'product_photo_data' => self::FOTO_PIXEL,
            'latitude' => -22.9100,
            'longitude' => -43.1800,
            'geofence_radius_meters' => 50,
            'captured_at' => now(),
            'server_recorded_at' => now(),
        ]);

        $usuarioClienteA = $this->makeUser('client', $empresa, 'cli-alpha@test.local');
        $usuarioClienteA->forceFill(['client_id' => $clienteA->id])->save();

        // Cliente não pode disparar alertas ou mensagens operacionais de campo (403).
        $this->actingAs($usuarioClienteA->fresh())
            ->postJson(route('field.messages.store'), [
                'technician_id' => $tecnico->id,
                'message' => 'Tentativa de cliente enviar alerta operacional.',
            ])
            ->assertForbidden();

        // Cliente vê apenas evidências pertencentes às próprias ordens (nunca do Cliente Beta).
        $resp = $this->actingAs($usuarioClienteA->fresh())
            ->getJson(route('gps.evidences', $tecnico))
            ->assertOk();

        $nomes = collect($resp->json('evidencias'))->pluck('receiver_name')->all();
        $this->assertSame(['Recebedor Alpha'], $nomes);
        $this->assertStringNotContainsString('Recebedor Sigiloso Beta', $resp->getContent());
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
