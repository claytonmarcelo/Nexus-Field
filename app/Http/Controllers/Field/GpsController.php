<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Models\DeliveryEvidence;
use App\Models\FieldRouteAlert;
use App\Models\Notification;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderCheckin;
use App\Models\Technician;
use App\Models\TechnicianLocation;
use App\Models\User;
use App\Services\Field\BrazilGeocodingService;
use App\Services\Field\RouteBatteryAlertService;
use App\Services\Field\RouteSequenceValidator;
use App\Services\Recusa;
use App\Support\Auditor;
use App\Support\NotificationBadge;
use App\Support\SafeImageUpload;
use App\Support\SchemaCache;
use App\Support\SecurityLogger;
use App\Support\StatusCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Mapa do campo, Radar de Atividade em Campo, Aplicativo Mobile (PWA),
 * buffer offline de telemetria, mensagens bidirecionais e comprovações
 * fotográficas de entrega.
 */
class GpsController extends Controller
{
    private const MAX_PHOTO_DATA_URL_LENGTH = 1_250_000;

    /** Acima de 30 minutos sem sinal, o aparelho é classificado como alerta (desligado/sem sinal). */
    public const MINUTOS_LIMITE_SINAL = 30;

    public function index(Request $request): View
    {
        $usuario = $request->user();
        $tecnicos = $this->carregarTecnicos($usuario);
        $ordensAtivas = $this->carregarOrdensNoMapa($usuario);
        $resumoAlertas = $this->montarResumoAlertas($tecnicos);
        $garantiaMensal = RouteBatteryAlertService::resumoMensal($usuario, $request->query('mes'));

        return view('gps.index', [
            'tecnicos' => $tecnicos,
            'ordensAtivas' => $ordensAtivas,
            'resumoAlertas' => $resumoAlertas,
            'garantiaMensal' => $garantiaMensal,
            'comPartilhar' => $usuario->technician !== null,
            'podeEnviarMensagem' => ! ($usuario->client_id !== null && $usuario->technician === null),
            'rotaCompartilhamento' => route('gps.localizacao'),
            'rotaAoVivo' => route('gps.live'),
            'rotaAlertasMensais' => route('gps.monthly-alerts'),
            'rotaGeoBuscar' => route('gps.geo.search'),
            'rotaGeoReverso' => route('gps.geo.reverse'),
            'rotaSincronizar' => route('gps.sync'),
            'rotaMensagem' => route('field.messages.store'),
            'raioGeofence' => RouteSequenceValidator::raioConfigurado(),
            'limiteBateriaAlerta' => RouteBatteryAlertService::limiteBateria($usuario->company_id),
            'toleranciaRotaAlerta' => RouteBatteryAlertService::toleranciaDesvioMetros($usuario->company_id),
            'totalRotas' => collect($tecnicos)->sum(fn (array $t) => count($t['rota'])),
        ]);
    }

    /**
     * Feed JSON em tempo real para atualização automática do mapa e do Radar da empresa.
     */
    public function live(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $tecnicos = $this->carregarTecnicos($usuario);
        $ordensAtivas = $this->carregarOrdensNoMapa($usuario);

        return response()->json([
            'atualizado_em' => now()->toIso8601String(),
            'company_id' => $usuario->company_id,
            'geofence_radius_meters' => RouteSequenceValidator::raioConfigurado(),
            'resumo_alertas' => $this->montarResumoAlertas($tecnicos),
            'garantia_mensal' => RouteBatteryAlertService::resumoMensal($usuario, $request->query('mes')),
            'tecnicos' => $tecnicos,
            'ordens_ativas' => $ordensAtivas,
            'total_pontos' => collect($tecnicos)->sum(fn (array $t) => count($t['rota'])),
        ]);
    }

    /**
     * Histórico mensal auditável de avisos de saída de rota + bateria crítica.
     */
    public function monthlyAlerts(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $mes = $request->query('mes');

        return response()->json(
            RouteBatteryAlertService::resumoMensal($usuario, is_string($mes) ? $mes : null),
        );
    }

    /**
     * Busca real de ruas, avenidas, vielas, becos, corredores, comunidades,
     * bairros e CEPs em todo o Brasil (proxy server-side anti-SSRF com cache).
     */
    public function geocodeSearch(Request $request, BrazilGeocodingService $geo): JsonResponse
    {
        $validado = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:160'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:12'],
        ], [
            'q.required' => 'Digite uma rua, avenida, viela, beco, bairro, comunidade ou CEP.',
            'q.min' => 'Digite pelo menos 2 caracteres para buscar no mapa.',
        ]);

        $query = trim((string) $validado['q']);
        $resultados = $geo->search(
            $query,
            isset($validado['lat']) ? (float) $validado['lat'] : null,
            isset($validado['lng']) ? (float) $validado['lng'] : null,
            isset($validado['limit']) ? (int) $validado['limit'] : 8,
        );

        return response()->json([
            'consulta' => $query,
            'total' => count($resultados),
            'resultados' => $resultados,
        ]);
    }

    /**
     * Geocodificação reversa em tempo real para qualquer ponto do mapa (zoom 18).
     */
    public function geocodeReverse(Request $request, BrazilGeocodingService $geo): JsonResponse
    {
        $validado = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return response()->json(
            $geo->reverse((float) $validado['lat'], (float) $validado['lng']),
        );
    }

    /**
     * Aplicativo de Campo (PWA) para celulares de técnicos e funcionários externos.
     */
    public function app(Request $request): View
    {
        $usuario = $request->user();
        abort_if(
            $usuario->client_id !== null && $usuario->technician === null,
            403,
            'O aplicativo de campo é exclusivo para equipes internas e técnicos.',
        );
        $tecnico = $usuario->technician;
        $raioGeofence = RouteSequenceValidator::raioConfigurado();

        $ordensQuery = ServiceOrder::query()
            ->with(['client:id,name'])
            ->whereIn('status', ['open', 'in_progress', 'on_hold'])
            ->latest('scheduled_starts_at')
            ->latest('id')
            ->limit(15);

        if ($tecnico !== null) {
            $ordensQuery->where(function (Builder $q) use ($tecnico): void {
                $q->where('technician_id', $tecnico->id)
                    ->orWhereHas('assignments', fn (Builder $a) => $a
                        ->where('technician_id', $tecnico->id)
                        ->whereNull('released_at'));
            });
        }

        $ordens = $ordensQuery->get();

        $pontosHoje = 0;
        if ($tecnico !== null && SchemaCache::hasTable('technician_locations')) {
            $pontosHoje = TechnicianLocation::query()
                ->where('technician_id', $tecnico->id)
                ->where('recorded_at', '>=', now()->startOfDay())
                ->count();
        }

        $mensagensRecentes = collect();
        if (SchemaCache::hasTable('notifications')) {
            $mensagensRecentes = Notification::query()
                ->where('user_id', $usuario->id)
                ->whereIn('type', ['field_message', 'central_alert'])
                ->orderByDesc('created_at')
                ->limit(10)
                ->get();
        }

        $paradas = $tecnico !== null ? RouteSequenceValidator::paradasDaRota($tecnico) : [];
        $garantiaMensal = RouteBatteryAlertService::resumoMensal($usuario);
        $alertasPendentes = array_values(array_filter(
            $garantiaMensal['registros'],
            static fn (array $r): bool => ($r['status'] ?? '') === FieldRouteAlert::STATUS_PENDING,
        ));
        $alertaConfig = [
            'limite_bateria' => RouteBatteryAlertService::limiteBateria($usuario->company_id),
            'tolerancia_metros' => RouteBatteryAlertService::toleranciaDesvioMetros($usuario->company_id),
            'toque' => RouteBatteryAlertService::toqueConfigurado($usuario->company_id),
        ];

        return view('field.app', [
            'usuario' => $usuario,
            'tecnico' => $tecnico,
            'ordens' => $ordens,
            'paradas' => $paradas,
            'mensagensRecentes' => $mensagensRecentes,
            'garantiaMensal' => $garantiaMensal,
            'alertasPendentes' => $alertasPendentes,
            'alertaConfig' => $alertaConfig,
            'pontosHoje' => $pontosHoje,
            'raioGeofence' => $raioGeofence,
            'companyId' => $usuario->company_id,
            'rotaCompartilhamento' => route('gps.localizacao'),
            'rotaSincronizar' => route('gps.sync'),
            'rotaMensagem' => route('field.messages.store'),
            'rotaAlertaBase' => url('campo/alertas'),
            'rotaEvidenciaBase' => url('campo/ordens'),
            'rotaAoVivo' => route('gps.live'),
        ]);
    }

    /**
     * Mensagem bidirecional persistida no banco (`notifications` + `Auditor`):
     * - Técnico → Central: relato operacional com coordenadas e bateria (sem perda).
     * - Central → Técnico: alerta/verificação anti-furto direto na conta do funcionário.
     */
    public function storeMessage(Request $request): JsonResponse
    {
        $usuario = $request->user();
        if ($usuario->client_id !== null && $usuario->technician === null) {
            SecurityLogger::event('rbac.idor_attempt', [
                'resource' => 'field_message',
                'action' => 'field.messages.store',
            ], 'warning', $request);
            abort(403, 'A comunicação operacional de campo é restrita à central e aos técnicos.');
        }

        $validado = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:1000'],
            'technician_id' => ['nullable', 'integer'],
            'service_order_id' => ['nullable', 'integer'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'battery_level' => ['nullable', 'integer', 'min:0', 'max:100'],
            'recorded_at' => ['nullable', 'date'],
        ]);

        $texto = trim((string) $validado['message']);
        $ordemNumero = null;
        $ordemId = null;
        if (! empty($validado['service_order_id'])) {
            $ordem = ServiceOrder::query()->whereKey((int) $validado['service_order_id'])->first(['id', 'company_id', 'technician_id', 'number']);
            if ($ordem !== null && $usuario->technician !== null && ! RouteSequenceValidator::ordemPertenceAoTecnico($usuario->technician, $ordem)) {
                SecurityLogger::event('rbac.idor_attempt', [
                    'resource' => 'service_order',
                    'resource_id' => $ordem->id,
                    'action' => 'field.messages.store',
                ], 'warning', $request);
                abort(403, 'Você não tem permissão para vincular mensagens a esta ordem.');
            }
            $ordemId = $ordem?->id;
            $ordemNumero = $ordem?->number;
        }

        if ($usuario->technician !== null && ! empty($validado['technician_id']) && (int) $validado['technician_id'] !== (int) $usuario->technician->id) {
            SecurityLogger::event('rbac.idor_attempt', [
                'resource' => 'technician',
                'resource_id' => (int) $validado['technician_id'],
                'action' => 'field.messages.store',
            ], 'warning', $request);
            abort(403, 'Técnicos não podem enviar alertas em nome de outro colaborador.');
        }

        $meta = array_filter([
            'service_order_id' => $ordemId,
            'order_number' => $ordemNumero,
            'latitude' => isset($validado['latitude']) ? round((float) $validado['latitude'], 6) : null,
            'longitude' => isset($validado['longitude']) ? round((float) $validado['longitude'], 6) : null,
            'battery_level' => isset($validado['battery_level']) ? (int) $validado['battery_level'] : null,
            'recorded_at' => $validado['recorded_at'] ?? now()->toIso8601String(),
            'sender_id' => $usuario->id,
            'sender_name' => $usuario->name,
        ], static fn ($v) => $v !== null);

        $temCentralParaTecnico = ! empty($validado['technician_id']) && $usuario->technician === null;

        if ($temCentralParaTecnico) {
            $tecnico = $this->tecnicos($usuario)->whereKey((int) $validado['technician_id'])->first();
            abort_unless($tecnico !== null, 404, 'Funcionário fora do seu alcance.');

            $destinatarioId = $tecnico->user_id ?: $usuario->id;
            $titulo = 'Solicitação de verificação da Central';
            $corpo = $texto;

            Notification::query()->create([
                'company_id' => $usuario->company_id,
                'user_id' => $destinatarioId,
                'type' => 'central_alert',
                'title' => $titulo,
                'body' => $corpo,
                'link' => route('field.app'),
                'data' => $meta + ['technician_id' => $tecnico->id, 'technician_name' => $tecnico->name],
            ]);

            NotificationBadge::invalidate();
            Auditor::gravar('alerta enviado ao funcionário', $tecnico, [], sprintf(
                'Central enviou mensagem para %s: %s',
                $tecnico->name,
                mb_substr($texto, 0, 140),
            ));

            return response()->json([
                'status' => 'ok',
                'direction' => 'central_to_technician',
                'mensagem' => sprintf('Mensagem enviada e salva para %s.', $tecnico->name),
                'enviado_em' => now()->toIso8601String(),
            ], 201);
        }

        // Técnico (ou usuário de campo) enviando ocorrência para a Central interna.
        $destinos = User::query()
            ->where('company_id', $usuario->company_id)
            ->whereNull('deleted_at')
            ->where(function (Builder $q) use ($usuario): void {
                $q->where('id', $usuario->id)
                    ->orWhereHas('roles', fn (Builder $r) => $r->whereIn('slug', ['administrator', 'supervisor']));
            })
            ->pluck('id')
            ->unique()
            ->values();

        if ($destinos->isEmpty()) {
            $destinos = collect([$usuario->id]);
        }

        $remetenteNome = $usuario->technician?->name ?? $usuario->name;
        $titulo = $ordemNumero
            ? sprintf('Mensagem de campo · %s (%s)', $remetenteNome, $ordemNumero)
            : sprintf('Mensagem de campo · %s', $remetenteNome);

        $agora = now();
        $link = $usuario->technician !== null ? route('gps.index') : route('field.app');
        $rows = [];
        foreach ($destinos as $userId) {
            $rows[] = [
                'company_id' => $usuario->company_id,
                'user_id' => $userId,
                'type' => 'field_message',
                'title' => $titulo,
                'body' => $texto,
                'link' => $link,
                'data' => json_encode($meta + ['technician_id' => $usuario->technician?->id], JSON_UNESCAPED_UNICODE),
                'created_at' => $agora,
                'updated_at' => $agora,
            ];
        }
        Notification::query()->insert($rows);
        NotificationBadge::invalidate();

        Auditor::gravar('mensagem de campo registrada', $usuario->technician ?? $usuario, [], sprintf(
            '%s enviou relato de campo%s.',
            $remetenteNome,
            $ordemNumero ? ' ('.$ordemNumero.')' : '',
        ));

        return response()->json([
            'status' => 'ok',
            'direction' => 'technician_to_central',
            'mensagem' => 'Mensagem registrada com segurança na Central da empresa.',
            'enviado_em' => $agora->toIso8601String(),
        ], 201);
    }

    /**
     * Recebe a posição GPS do celular do técnico, telemetria de bateria e modelo do
     * aparelho, atualiza a posição atual e grava o breadcrumb em `technician_locations`.
     */
    public function localizacao(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90', 'decimal:0,7'],
            'longitude' => ['required', 'numeric', 'between:-180,180', 'decimal:0,7'],
            'accuracy' => ['nullable', 'integer', 'min:0', 'max:50000'],
            'speed' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'service_order_id' => ['nullable', 'integer'],
            'battery_level' => ['nullable', 'integer', 'min:0', 'max:100'],
            'battery_charging' => ['nullable', 'boolean'],
            'device_model' => ['nullable', 'string', 'max:120'],
            'event_status' => ['nullable', Rule::in(['online', 'offline_buffered', 'reconnected', 'power_off'])],
            'recorded_at' => ['nullable', 'date'],
        ]);

        $tecnico = $request->user()->technician;

        abort_unless($tecnico !== null, 403, 'Somente quem tem ficha de campo compartilha posição.');

        $agora = now();
        $recordedAt = ! empty($validado['recorded_at'])
            ? Carbon::parse((string) $validado['recorded_at'])->min($agora)
            : $agora;

        $updateTecnico = [
            'latitude' => $validado['latitude'],
            'longitude' => $validado['longitude'],
            'last_location_at' => $agora,
        ];
        if (array_key_exists('battery_level', $validado) && $validado['battery_level'] !== null && SchemaCache::hasColumn('technicians', 'battery_level')) {
            $updateTecnico['battery_level'] = (int) $validado['battery_level'];
        }
        if (array_key_exists('battery_charging', $validado) && $validado['battery_charging'] !== null && SchemaCache::hasColumn('technicians', 'battery_charging')) {
            $updateTecnico['battery_charging'] = (bool) $validado['battery_charging'];
        }
        if (! empty($validado['device_model']) && SchemaCache::hasColumn('technicians', 'device_model')) {
            $updateTecnico['device_model'] = trim((string) $validado['device_model']);
        }
        if (! empty($validado['event_status']) && SchemaCache::hasColumn('technicians', 'last_signal_status')) {
            $updateTecnico['last_signal_status'] = (string) $validado['event_status'];
        }

        $tecnico->forceFill($updateTecnico)->save();

        $ordemId = null;
        if (! empty($validado['service_order_id'])) {
            $ordemAlvo = ServiceOrder::query()
                ->whereKey((int) $validado['service_order_id'])
                ->first(['id', 'company_id', 'technician_id']);
            if ($ordemAlvo !== null && RouteSequenceValidator::ordemPertenceAoTecnico($tecnico, $ordemAlvo)) {
                $ordemId = $ordemAlvo->id;
            }
        }

        if (SchemaCache::hasTable('technician_locations')) {
            $ponto = [
                'company_id' => $tecnico->company_id,
                'technician_id' => $tecnico->id,
                'service_order_id' => $ordemId,
                'latitude' => $validado['latitude'],
                'longitude' => $validado['longitude'],
                'accuracy' => $validado['accuracy'] ?? null,
                'speed' => $validado['speed'] ?? null,
                'recorded_at' => $recordedAt,
            ];
            if (SchemaCache::hasColumn('technician_locations', 'battery_level')) {
                $ponto['battery_level'] = $validado['battery_level'] ?? null;
                $ponto['battery_charging'] = $validado['battery_charging'] ?? null;
                $ponto['event_status'] = $validado['event_status'] ?? 'online';
                $ponto['device_model'] = $validado['device_model'] ?? null;
                $ponto['is_offline_sync'] = false;
            }
            TechnicianLocation::query()->create($ponto);
        }

        $alertaAtivo = RouteBatteryAlertService::avaliarTelemetria(
            $tecnico,
            (float) $validado['latitude'],
            (float) $validado['longitude'],
            isset($validado['battery_level']) ? (int) $validado['battery_level'] : null,
            array_key_exists('battery_charging', $validado) && $validado['battery_charging'] !== null
                ? (bool) $validado['battery_charging']
                : null,
            $ordemId,
            $validado['device_model'] ?? null,
        );

        return response()->json([
            'status' => 'ok',
            'atualizado_em' => $agora->toIso8601String(),
            'alerta_ativo' => $alertaAtivo?->toPayload(),
        ]);
    }

    /**
     * Recebe um lote de eventos do buffer offline após reconexão/religamento do aparelho.
     */
    public function syncOffline(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'events.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'events.*.accuracy' => ['nullable', 'integer', 'min:0', 'max:50000'],
            'events.*.speed' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'events.*.battery_level' => ['nullable', 'integer', 'min:0', 'max:100'],
            'events.*.battery_charging' => ['nullable', 'boolean'],
            'events.*.event_status' => ['nullable', Rule::in(['online', 'offline_buffered', 'reconnected', 'power_off'])],
            'events.*.device_model' => ['nullable', 'string', 'max:120'],
            'events.*.service_order_id' => ['nullable', 'integer'],
            'events.*.recorded_at' => ['required', 'date'],
        ]);

        $tecnico = $request->user()->technician;
        abort_unless($tecnico !== null, 403, 'Somente quem tem ficha de campo sincroniza telemetria offline.');

        $temTabela = SchemaCache::hasTable('technician_locations');
        $temExtras = $temTabela && SchemaCache::hasColumn('technician_locations', 'is_offline_sync');
        $agora = now();
        $maisRecente = null;
        $sincronizados = 0;

        $ordemIdsValidas = ServiceOrder::query()
            ->whereIn('id', collect($validado['events'])->pluck('service_order_id')->filter()->unique()->all())
            ->get(['id', 'company_id', 'technician_id'])
            ->filter(static fn (ServiceOrder $o): bool => RouteSequenceValidator::ordemPertenceAoTecnico($tecnico, $o))
            ->pluck('id')
            ->all();
        $mapaOrdens = array_flip($ordemIdsValidas);

        DB::transaction(function () use ($validado, $tecnico, $temTabela, $temExtras, $agora, $mapaOrdens, &$maisRecente, &$sincronizados): void {
            foreach ($validado['events'] as $evt) {
                $recordedAt = Carbon::parse((string) $evt['recorded_at'])->min($agora);
                $ordemId = isset($evt['service_order_id'], $mapaOrdens[(int) $evt['service_order_id']])
                    ? (int) $evt['service_order_id']
                    : null;

                if ($temTabela) {
                    $dados = [
                        'company_id' => $tecnico->company_id,
                        'technician_id' => $tecnico->id,
                        'service_order_id' => $ordemId,
                        'latitude' => round((float) $evt['latitude'], 7),
                        'longitude' => round((float) $evt['longitude'], 7),
                        'accuracy' => $evt['accuracy'] ?? null,
                        'speed' => $evt['speed'] ?? null,
                        'recorded_at' => $recordedAt,
                    ];
                    if ($temExtras) {
                        $dados['battery_level'] = $evt['battery_level'] ?? null;
                        $dados['battery_charging'] = $evt['battery_charging'] ?? null;
                        $dados['event_status'] = $evt['event_status'] ?? 'offline_buffered';
                        $dados['device_model'] = isset($evt['device_model']) ? trim((string) $evt['device_model']) : null;
                        $dados['is_offline_sync'] = true;
                    }
                    TechnicianLocation::query()->create($dados);
                }

                if ($maisRecente === null || $recordedAt->greaterThan($maisRecente['recorded_at'])) {
                    $maisRecente = [
                        'recorded_at' => $recordedAt,
                        'latitude' => round((float) $evt['latitude'], 7),
                        'longitude' => round((float) $evt['longitude'], 7),
                        'battery_level' => $evt['battery_level'] ?? null,
                        'battery_charging' => $evt['battery_charging'] ?? null,
                        'device_model' => $evt['device_model'] ?? null,
                    ];
                }

                $sincronizados++;
            }

            if ($maisRecente !== null) {
                $atual = $tecnico->last_location_at;
                if ($atual === null || $maisRecente['recorded_at']->greaterThanOrEqualTo($atual)) {
                    $update = [
                        'latitude' => $maisRecente['latitude'],
                        'longitude' => $maisRecente['longitude'],
                        'last_location_at' => $maisRecente['recorded_at'],
                    ];
                    if ($maisRecente['battery_level'] !== null && SchemaCache::hasColumn('technicians', 'battery_level')) {
                        $update['battery_level'] = (int) $maisRecente['battery_level'];
                    }
                    if ($maisRecente['battery_charging'] !== null && SchemaCache::hasColumn('technicians', 'battery_charging')) {
                        $update['battery_charging'] = (bool) $maisRecente['battery_charging'];
                    }
                    if (! empty($maisRecente['device_model']) && SchemaCache::hasColumn('technicians', 'device_model')) {
                        $update['device_model'] = trim((string) $maisRecente['device_model']);
                    }
                    if (SchemaCache::hasColumn('technicians', 'last_signal_status')) {
                        $update['last_signal_status'] = 'reconnected';
                    }
                    $tecnico->forceFill($update)->save();
                }
            }
        });

        Auditor::gravar(
            'sincronização GPS offline',
            $tecnico,
            [],
            sprintf('%d ponto(s) offline sincronizados para %s.', $sincronizados, $tecnico->name),
        );

        $alertaAtivo = null;
        if ($maisRecente !== null) {
            $alertaAtivo = RouteBatteryAlertService::avaliarTelemetria(
                $tecnico,
                (float) $maisRecente['latitude'],
                (float) $maisRecente['longitude'],
                $maisRecente['battery_level'] !== null ? (int) $maisRecente['battery_level'] : null,
                $maisRecente['battery_charging'] !== null ? (bool) $maisRecente['battery_charging'] : null,
                null,
                $maisRecente['device_model'] ?? null,
            );
        }

        return response()->json([
            'status' => 'ok',
            'sincronizados' => $sincronizados,
            'atualizado_em' => $agora->toIso8601String(),
            'alerta_ativo' => $alertaAtivo?->toPayload(),
        ]);
    }

    /**
     * Registra no banco que o modal obrigatório e os canais de som/vibração foram exibidos no celular.
     */
    public function markAlertDisplayed(Request $request, FieldRouteAlert $alerta): JsonResponse
    {
        $usuario = $request->user();
        $tecnico = $usuario->technician;
        abort_unless($tecnico !== null && $alerta->technician_id === $tecnico->id, 403, 'Acesso restrito ao colaborador vinculado ao alerta.');

        $validado = $request->validate([
            'channels' => ['nullable', 'array', 'max:10'],
            'channels.*' => ['string', Rule::in(array_keys(FieldRouteAlert::CHANNEL_LABELS))],
        ]);

        $atualizado = RouteBatteryAlertService::registrarExibicaoModal($alerta, $validado['channels'] ?? []);

        return response()->json([
            'status' => 'ok',
            'alerta' => $atualizado->toPayload(),
        ]);
    }

    /**
     * Grava a justificativa do motivo de saída de rota e a confirmação de recarga do aparelho.
     */
    public function justifyAlert(Request $request, FieldRouteAlert $alerta): JsonResponse
    {
        $usuario = $request->user();
        $tecnico = $usuario->technician;
        abort_unless($tecnico !== null && $alerta->technician_id === $tecnico->id, 403, 'Acesso restrito ao colaborador vinculado ao alerta.');

        $validado = $request->validate([
            'justification' => ['required', 'string', 'min:5', 'max:1000'],
            'charger_confirmed' => ['nullable', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'battery_level' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], [
            'justification.required' => 'Informe o motivo da saída de rota.',
            'justification.min' => 'Descreva o motivo com pelo menos 5 caracteres.',
        ]);

        $atualizado = RouteBatteryAlertService::registrarJustificativa(
            $alerta,
            (string) $validado['justification'],
            (bool) ($validado['charger_confirmed'] ?? false),
            isset($validado['latitude']) ? (float) $validado['latitude'] : null,
            isset($validado['longitude']) ? (float) $validado['longitude'] : null,
            isset($validado['battery_level']) ? (int) $validado['battery_level'] : null,
        );

        return response()->json([
            'status' => 'ok',
            'mensagem' => sprintf('Justificativa do protocolo %s registrada com sucesso.', $atualizado->protocol),
            'alerta' => $atualizado->toPayload(),
        ]);
    }

    /**
     * Grava a comprovação fotográfica obrigatória (fachada + produto entregue) com
     * validação de sequência de rota e geofencing (Haversine 50m configurável) no servidor.
     */
    public function storeEvidence(Request $request, ServiceOrder $ordem): JsonResponse
    {
        $usuario = $request->user();
        $tecnico = $usuario->technician;

        abort_unless($tecnico !== null, 403, 'Somente técnicos vinculados podem registrar comprovação de entrega.');
        if (! RouteSequenceValidator::ordemPertenceAoTecnico($tecnico, $ordem)) {
            SecurityLogger::event('rbac.idor_attempt', [
                'resource' => 'service_order',
                'resource_id' => $ordem->id,
                'action' => 'field.evidence.store',
            ], 'warning', $request);
            abort(403, 'Você não tem permissão para registrar comprovação em uma ordem atribuída a outro técnico.');
        }
        abort_unless(SchemaCache::hasTable('delivery_evidences'), 503, 'Módulo de evidências ainda não foi migrado neste ambiente.');

        $validado = $request->validate([
            'receiver_name' => ['required', 'string', 'max:160'],
            'receiver_role' => ['required', Rule::in([DeliveryEvidence::ROLE_EMPLOYEE, DeliveryEvidence::ROLE_OWNER])],
            'facade_photo_data' => [
                'required',
                'string',
                'max:'.self::MAX_PHOTO_DATA_URL_LENGTH,
                'regex:#^data:image/(jpeg|jpg|png|webp);base64,[A-Za-z0-9+/=]+$#',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || ! SafeImageUpload::validateDataUrl($value, 1_048_576)) {
                        $fail('A foto da fachada não é uma imagem PNG, JPG ou WebP válida.');
                    }
                },
            ],
            'product_photo_data' => [
                'required',
                'string',
                'max:'.self::MAX_PHOTO_DATA_URL_LENGTH,
                'regex:#^data:image/(jpeg|jpg|png|webp);base64,[A-Za-z0-9+/=]+$#',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || ! SafeImageUpload::validateDataUrl($value, 1_048_576)) {
                        $fail('A foto do produto entregue não é uma imagem PNG, JPG ou WebP válida.');
                    }
                },
            ],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'address_snapshot' => ['nullable', 'string', 'max:255'],
            'battery_level' => ['nullable', 'integer', 'min:0', 'max:100'],
            'device_model' => ['nullable', 'string', 'max:120'],
            'captured_at' => ['nullable', 'date'],
            'synced_from_offline' => ['nullable', 'boolean'],
        ], [
            'facade_photo_data.required' => 'A foto da fachada do local de entrega é obrigatória.',
            'product_photo_data.required' => 'A foto do produto entregue é obrigatória.',
            'facade_photo_data.regex' => 'A foto da fachada deve ser enviada pela câmera integrada (JPEG, PNG ou WebP).',
            'product_photo_data.regex' => 'A foto do produto deve ser enviada pela câmera integrada (JPEG, PNG ou WebP).',
            'receiver_role.in' => 'Selecione se quem recebeu é funcionário da empresa recebedora ou proprietário.',
        ]);

        try {
            $validacao = RouteSequenceValidator::validarPresencaESequencia(
                $tecnico,
                $ordem,
                (float) $validado['latitude'],
                (float) $validado['longitude'],
            );
        } catch (Recusa $recusa) {
            return response()->json([
                'message' => $recusa->getMessage(),
                'code' => 'ROUTE_OR_GEOFENCE_BLOCKED',
                'geofence_radius_meters' => RouteSequenceValidator::raioConfigurado(),
            ], 422);
        }

        $agora = now();
        $capturedAt = ! empty($validado['captured_at'])
            ? Carbon::parse((string) $validado['captured_at'])->min($agora)
            : $agora;

        $evidencia = DB::transaction(function () use ($tecnico, $ordem, $usuario, $validado, $validacao, $agora, $capturedAt): DeliveryEvidence {
            $evidencia = DeliveryEvidence::query()->create([
                'company_id' => $tecnico->company_id,
                'technician_id' => $tecnico->id,
                'service_order_id' => $ordem->id,
                'receiver_name' => trim((string) $validado['receiver_name']),
                'receiver_role' => (string) $validado['receiver_role'],
                'facade_photo_data' => (string) $validado['facade_photo_data'],
                'product_photo_data' => (string) $validado['product_photo_data'],
                'latitude' => round((float) $validado['latitude'], 7),
                'longitude' => round((float) $validado['longitude'], 7),
                'address_snapshot' => isset($validado['address_snapshot']) ? trim((string) $validado['address_snapshot']) : null,
                'distance_meters' => $validacao['distancia_metros'],
                'geofence_radius_meters' => $validacao['raio_metros'],
                'battery_level' => isset($validado['battery_level']) ? (int) $validado['battery_level'] : null,
                'device_model' => isset($validado['device_model']) ? trim((string) $validado['device_model']) : null,
                'captured_at' => $capturedAt,
                'server_recorded_at' => $agora,
                'synced_from_offline' => (bool) ($validado['synced_from_offline'] ?? false),
            ]);

            if ($ordem->podeMudarPara('completed')) {
                $ordem->mudarStatus(
                    'completed',
                    $usuario,
                    'Entrega comprovada via Radar de Campo com 2 fotos e carimbo via satélite.',
                );
            }

            return $evidencia;
        });

        Auditor::gravar(
            'comprovação fotográfica registrada',
            $evidencia,
            [],
            sprintf(
                'Ordem %s comprovada por %s. Recebido por %s (%s).',
                $ordem->number,
                $tecnico->name,
                $evidencia->receiver_name,
                $evidencia->receiverRoleLabel(),
            ),
        );

        return response()->json([
            'status' => 'ok',
            'evidencia' => [
                'id' => $evidencia->id,
                'service_order_id' => $evidencia->service_order_id,
                'receiver_name' => $evidencia->receiver_name,
                'receiver_role' => $evidencia->receiver_role,
                'receiver_role_label' => $evidencia->receiverRoleLabel(),
                'latitude' => $evidencia->latitude,
                'longitude' => $evidencia->longitude,
                'distance_meters' => $evidencia->distance_meters,
                'geofence_radius_meters' => $evidencia->geofence_radius_meters,
                'captured_at' => $evidencia->captured_at?->toIso8601String(),
                'server_recorded_at' => $evidencia->server_recorded_at?->toIso8601String(),
            ],
            'paradas' => RouteSequenceValidator::paradasDaRota($tecnico),
        ], 201);
    }

    /**
     * Lista as últimas comprovações fotográficas vinculadas ao perfil do técnico.
     */
    public function evidences(Request $request, Technician $tecnico): JsonResponse
    {
        $usuario = $request->user();
        $permitido = $this->tecnicos($usuario)->whereKey($tecnico->id)->exists();
        abort_unless($permitido, 404, 'Técnico fora do seu alcance.');

        if (! SchemaCache::hasTable('delivery_evidences')) {
            return response()->json(['evidencias' => []]);
        }

        $evidenciasQuery = DeliveryEvidence::query()
            ->with('serviceOrder:id,number,title')
            ->where('technician_id', $tecnico->id);

        if ($usuario->client_id !== null && $usuario->technician === null) {
            $evidenciasQuery->whereHas(
                'serviceOrder',
                fn (Builder $q) => $q->where('client_id', $usuario->client_id),
            );
        }

        $evidencias = $evidenciasQuery
            ->latest('captured_at')
            ->limit(20)
            ->get()
            ->map(static fn (DeliveryEvidence $ev): array => [
                'id' => $ev->id,
                'service_order_id' => $ev->service_order_id,
                'order_number' => $ev->serviceOrder?->number,
                'order_title' => $ev->serviceOrder?->title,
                'receiver_name' => $ev->receiver_name,
                'receiver_role' => $ev->receiver_role,
                'receiver_role_label' => $ev->receiverRoleLabel(),
                'facade_photo_data' => $ev->facade_photo_data,
                'product_photo_data' => $ev->product_photo_data,
                'latitude' => $ev->latitude,
                'longitude' => $ev->longitude,
                'address_snapshot' => $ev->address_snapshot,
                'distance_meters' => $ev->distance_meters,
                'geofence_radius_meters' => $ev->geofence_radius_meters,
                'battery_level' => $ev->battery_level,
                'device_model' => $ev->device_model,
                'captured_at' => $ev->captured_at?->toIso8601String(),
                'server_recorded_at' => $ev->server_recorded_at?->toIso8601String(),
                'synced_from_offline' => $ev->synced_from_offline,
            ])
            ->all();

        return response()->json([
            'tecnico' => [
                'id' => $tecnico->id,
                'nome' => $tecnico->name,
                'telefone' => $tecnico->phone,
                'aparelho' => $tecnico->device_model ?? null,
                'avatar' => $tecnico->avatar_data ?? null,
            ],
            'evidencias' => $evidencias,
        ]);
    }

    /**
     * Ordens de serviço ativas com coordenadas reais para plotagem no Radar e no Mapa GPS.
     *
     * @return array<int, array<string, mixed>>
     */
    private function carregarOrdensNoMapa(User $usuario): array
    {
        if (! SchemaCache::hasTable('service_orders')) {
            return [];
        }

        $query = ServiceOrder::query()
            ->with(['client:id,name', 'technician:id,name'])
            ->whereIn('status', ['open', 'in_progress', 'on_hold'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');

        if ($usuario->technician !== null) {
            $tecnicoId = $usuario->technician->id;
            $query->where(function (Builder $q) use ($tecnicoId): void {
                $q->where('technician_id', $tecnicoId)
                    ->orWhereHas('assignments', fn (Builder $a) => $a
                        ->where('technician_id', $tecnicoId)
                        ->whereNull('released_at'));
            });
        } elseif ($usuario->client_id !== null) {
            $query->where('client_id', $usuario->client_id);
        }

        return $query
            ->latest('scheduled_starts_at')
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(static fn (ServiceOrder $ordem): array => [
                'id' => $ordem->id,
                'numero' => $ordem->number,
                'titulo' => $ordem->title,
                'cliente' => $ordem->client?->name ?? 'Cliente',
                'endereco' => $ordem->address ?? null,
                'status' => $ordem->status,
                'status_label' => StatusCatalog::label('order', $ordem->status),
                'tecnico_nome' => $ordem->technician?->name,
                'lat' => (float) $ordem->latitude,
                'lng' => (float) $ordem->longitude,
                'url' => route('orders.show', $ordem),
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function carregarTecnicos(User $usuario): array
    {
        $temHistorico = SchemaCache::hasTable('technician_locations');
        $temEvidencias = SchemaCache::hasTable('delivery_evidences');

        $tecnicos = $this->tecnicos($usuario)
            ->with([
                'checkins' => function ($q) {
                    return $q
                        ->whereNotNull('checkin_latitude')
                        ->whereNotNull('checkin_longitude')
                        ->with('serviceOrder:id,number')
                        ->orderBy('checkin_at');
                },
            ])
            ->orderBy('name')
            ->get();

        $trilhasPorTecnico = collect();
        if ($temHistorico && $tecnicos->isNotEmpty()) {
            $trilhasPorTecnico = TechnicianLocation::query()
                ->whereIn('technician_id', $tecnicos->pluck('id'))
                ->where('recorded_at', '>=', now()->subHours(24))
                ->with('serviceOrder:id,number')
                ->orderBy('recorded_at')
                ->limit(800)
                ->get()
                ->groupBy('technician_id');
        }

        $evidenciasHojePorTecnico = collect();
        if ($temEvidencias && $tecnicos->isNotEmpty()) {
            $evidenciasHojePorTecnico = DeliveryEvidence::query()
                ->whereIn('technician_id', $tecnicos->pluck('id'))
                ->where('captured_at', '>=', now()->startOfDay())
                ->selectRaw('technician_id, COUNT(*) as total')
                ->groupBy('technician_id')
                ->pluck('total', 'technician_id');
        }

        $ordensAtuaisPorTecnico = collect();
        if ($tecnicos->isNotEmpty()) {
            $ordensAtuaisPorTecnico = ServiceOrder::query()
                ->with('client:id,name')
                ->whereIn('technician_id', $tecnicos->pluck('id'))
                ->whereIn('status', ['in_progress', 'open', 'on_hold'])
                ->orderByRaw("CASE WHEN status = 'in_progress' THEN 0 ELSE 1 END")
                ->latest('scheduled_starts_at')
                ->get(['id', 'technician_id', 'client_id', 'number', 'title', 'status'])
                ->groupBy('technician_id')
                ->map(static fn (Collection $grupo): ?ServiceOrder => $grupo->first());
        }

        $alertasRotaPorTecnico = collect();
        if ($tecnicos->isNotEmpty() && SchemaCache::hasTable('field_route_alerts')) {
            $alertasRotaPorTecnico = FieldRouteAlert::query()
                ->with(['technician:id,name,phone,avatar_data', 'serviceOrder:id,number'])
                ->whereIn('technician_id', $tecnicos->pluck('id'))
                ->where('status', FieldRouteAlert::STATUS_PENDING)
                ->where('triggered_at', '>=', now()->subHours(RouteBatteryAlertService::JANELA_PENDENTE_HORAS))
                ->orderByDesc('triggered_at')
                ->get()
                ->groupBy('technician_id')
                ->map(static fn (Collection $grupo): ?FieldRouteAlert => $grupo->first());
        }

        return $tecnicos
            ->map(fn (Technician $tecnico) => $this->cartao(
                $tecnico,
                $trilhasPorTecnico->get($tecnico->id, collect()),
                (int) ($evidenciasHojePorTecnico->get($tecnico->id, 0)),
                $ordensAtuaisPorTecnico->get($tecnico->id),
                $alertasRotaPorTecnico->get($tecnico->id),
            ))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $tecnicos
     * @return array{total_ativos: int, online_agora: int, com_alerta: int, desligados_lista: list<array<string, mixed>>}
     */
    private function montarResumoAlertas(array $tecnicos): array
    {
        $comAlerta = array_values(array_filter($tecnicos, static fn (array $t): bool => ! empty($t['celular_desligado'])));
        $online = count($tecnicos) - count($comAlerta);

        return [
            'total_ativos' => count($tecnicos),
            'online_agora' => max(0, $online),
            'com_alerta' => count($comAlerta),
            'desligados_lista' => $comAlerta,
        ];
    }

    /** Quem aparece no mapa, com o mesmo recorte da listagem de visitas. */
    private function tecnicos(User $usuario): Builder
    {
        $query = Technician::query()->active();

        if ($usuario->client_id !== null) {
            return $query->whereHas(
                'checkins.serviceOrder',
                fn (Builder $ordem) => $ordem->where('client_id', $usuario->client_id),
            );
        }

        if ($tecnico = $usuario->technician) {
            return $query->whereKey($tecnico->id);
        }

        return $query;
    }

    /**
     * @param  Collection<int, TechnicianLocation>  $trilha
     * @return array<string, mixed>
     */
    private function cartao(
        Technician $tecnico,
        $trilha,
        int $evidenciasHoje = 0,
        ?ServiceOrder $ordemAtual = null,
        ?FieldRouteAlert $alertaRotaBateria = null,
    ): array {
        $pontosCheckin = $tecnico->checkins
            ->flatMap(fn (ServiceOrderCheckin $visita) => $this->pontos($visita));

        $pontosPercurso = $trilha->map(static fn (TechnicianLocation $p): array => [
            'lat' => (float) $p->latitude,
            'lng' => (float) $p->longitude,
            'hora' => $p->recorded_at?->toIso8601String(),
            'ordem' => $p->serviceOrder?->number ?? 'Em deslocamento',
            'tipo' => $p->is_offline_sync ? 'Sync offline' : 'Percurso GPS',
            'bateria' => $p->battery_level,
            'carregando' => $p->battery_charging,
            'status' => $p->event_status ?? 'online',
            'offline_sync' => (bool) ($p->is_offline_sync ?? false),
        ]);

        $rota = $pontosCheckin
            ->concat($pontosPercurso)
            ->sortBy('hora')
            ->values()
            ->all();

        $ultimo = $tecnico->last_location_at;
        $sinal = (string) ($tecnico->last_signal_status ?? 'online');
        $minutosSemSinal = $ultimo !== null ? (int) $ultimo->diffInMinutes(now()) : null;
        $celularDesligado = $sinal === 'power_off' || $ultimo === null || $minutosSemSinal > self::MINUTOS_LIMITE_SINAL;
        $onlineAgora = ! $celularDesligado;

        $alertaMotivo = match (true) {
            $sinal === 'power_off' => 'Celular desligado / aplicativo encerrado',
            $ultimo === null => 'Nunca transmitiu localização GPS',
            $minutosSemSinal > self::MINUTOS_LIMITE_SINAL => sprintf('Sem sinal há %d min — verifique o colaborador', $minutosSemSinal),
            default => null,
        };

        $posicaoAtual = $tecnico->latitude !== null && $tecnico->longitude !== null
            ? [
                'lat' => (float) $tecnico->latitude,
                'lng' => (float) $tecnico->longitude,
            ]
            : null;

        $telefoneDigitos = preg_replace('/\D+/', '', (string) ($tecnico->phone ?? '')) ?: '';

        return [
            'id' => $tecnico->id,
            'nome' => $tecnico->name,
            'funcao' => $tecnico->region !== null && $tecnico->region !== '' ? $tecnico->region : 'Campo',
            'situacao' => $tecnico->status,
            'telefone' => $tecnico->phone,
            'telefone_digitos' => $telefoneDigitos,
            'email' => $tecnico->email,
            'documento' => $tecnico->document,
            'aparelho' => $tecnico->device_model ?? null,
            'avatar' => $tecnico->avatar_data ?? null,
            'bateria' => $tecnico->battery_level ?? null,
            'carregando' => $tecnico->battery_charging ?? null,
            'sinal' => $sinal,
            'online_agora' => $onlineAgora,
            'celular_desligado' => $celularDesligado,
            'alerta_motivo' => $alertaMotivo,
            'alerta_rota_bateria' => $alertaRotaBateria?->toPayload(),
            'minutos_sem_sinal' => $minutosSemSinal,
            'ordem_atual' => $ordemAtual ? [
                'id' => $ordemAtual->id,
                'numero' => $ordemAtual->number,
                'titulo' => $ordemAtual->title,
                'cliente' => $ordemAtual->client?->name ?? 'Cliente',
            ] : null,
            'ficha_url' => route('technicians.show', $tecnico),
            'google_maps_url' => $posicaoAtual !== null
                ? sprintf('https://www.google.com/maps?q=%s,%s', $posicaoAtual['lat'], $posicaoAtual['lng'])
                : null,
            'evidencias_hoje' => $evidenciasHoje,
            'evidencias_url' => route('gps.evidences', $tecnico),
            'posicao' => $posicaoAtual,
            'atualizado_em' => $ultimo?->toIso8601String(),
            'rota' => $rota,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function pontos(ServiceOrderCheckin $visita): array
    {
        $numero = $visita->serviceOrder?->number ?? 'Ordem removida';
        $pontos = [];

        if ($visita->checkin_latitude !== null && $visita->checkin_longitude !== null) {
            $pontos[] = [
                'lat' => (float) $visita->checkin_latitude,
                'lng' => (float) $visita->checkin_longitude,
                'hora' => $visita->checkin_at?->toIso8601String(),
                'ordem' => $numero,
                'tipo' => 'Chegada',
            ];
        }

        if ($visita->checkout_latitude !== null && $visita->checkout_longitude !== null) {
            $pontos[] = [
                'lat' => (float) $visita->checkout_latitude,
                'lng' => (float) $visita->checkout_longitude,
                'hora' => $visita->checkout_at?->toIso8601String(),
                'ordem' => $numero,
                'tipo' => 'Saída',
            ];
        }

        return $pontos;
    }
}
