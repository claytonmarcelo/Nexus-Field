<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderCheckin;
use App\Models\Technician;
use App\Models\TechnicianLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * O mapa do campo e o aplicativo mobile (PWA): quem está na rua, em tempo real,
 * e todo o percurso realizado até cada local de atendimento.
 */
class GpsController extends Controller
{
    public function index(Request $request): View
    {
        $usuario = $request->user();
        $tecnicos = $this->carregarTecnicos($usuario);

        return view('gps.index', [
            'tecnicos' => $tecnicos,
            'comPartilhar' => $usuario->technician !== null,
            'rotaCompartilhamento' => route('gps.localizacao'),
            'rotaAoVivo' => route('gps.live'),
            'totalRotas' => collect($tecnicos)->sum(fn (array $t) => count($t['rota'])),
        ]);
    }

    /**
     * Feed JSON em tempo real para atualização automática do mapa da empresa.
     */
    public function live(Request $request): JsonResponse
    {
        $tecnicos = $this->carregarTecnicos($request->user());

        return response()->json([
            'atualizado_em' => now()->toIso8601String(),
            'tecnicos' => $tecnicos,
            'total_pontos' => collect($tecnicos)->sum(fn (array $t) => count($t['rota'])),
        ]);
    }

    /**
     * Aplicativo de Campo (PWA) para celulares de técnicos e funcionários externos.
     * Utiliza o mesmo login e senha do sistema, permite instalar na tela inicial
     * e transmite a localização GPS em tempo real para a empresa.
     */
    public function app(Request $request): View
    {
        $usuario = $request->user();
        $tecnico = $usuario->technician;

        // Colunas/relações reais de ServiceOrder: scheduled_starts_at, client,
        // technician_id direto e assignments (não há address/technicians).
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
        if ($tecnico !== null && Schema::hasTable('technician_locations')) {
            $pontosHoje = TechnicianLocation::query()
                ->where('technician_id', $tecnico->id)
                ->where('recorded_at', '>=', now()->startOfDay())
                ->count();
        }

        return view('field.app', [
            'usuario' => $usuario,
            'tecnico' => $tecnico,
            'ordens' => $ordens,
            'pontosHoje' => $pontosHoje,
            'rotaCompartilhamento' => route('gps.localizacao'),
        ]);
    }

    /**
     * Recebe a posição GPS do celular do técnico, atualiza a posição atual e
     * registra o ponto no histórico de percurso (`technician_locations`).
     */
    public function localizacao(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90', 'decimal:0,7'],
            'longitude' => ['required', 'numeric', 'between:-180,180', 'decimal:0,7'],
            'accuracy' => ['nullable', 'integer', 'min:0', 'max:50000'],
            'speed' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'service_order_id' => ['nullable', 'integer'],
        ]);

        $tecnico = $request->user()->technician;

        abort_unless($tecnico !== null, 403, 'Somente quem tem ficha de campo compartilha posição.');

        $agora = now();

        $tecnico->forceFill([
            'latitude' => $validado['latitude'],
            'longitude' => $validado['longitude'],
            'last_location_at' => $agora,
        ])->save();

        $ordemId = null;
        if (! empty($validado['service_order_id'])) {
            $ordemId = ServiceOrder::query()
                ->whereKey((int) $validado['service_order_id'])
                ->value('id');
        }

        if (Schema::hasTable('technician_locations')) {
            TechnicianLocation::query()->create([
                'company_id' => $tecnico->company_id,
                'technician_id' => $tecnico->id,
                'service_order_id' => $ordemId,
                'latitude' => $validado['latitude'],
                'longitude' => $validado['longitude'],
                'accuracy' => $validado['accuracy'] ?? null,
                'speed' => $validado['speed'] ?? null,
                'recorded_at' => $agora,
            ]);
        }

        return response()->json([
            'status' => 'ok',
            'atualizado_em' => $agora->toIso8601String(),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function carregarTecnicos(User $usuario): array
    {
        $temHistorico = Schema::hasTable('technician_locations');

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

        return $tecnicos
            ->map(fn (Technician $tecnico) => $this->cartao($tecnico, $trilhasPorTecnico->get($tecnico->id, collect())))
            ->values()
            ->all();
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
    private function cartao(Technician $tecnico, $trilha): array
    {
        $pontosCheckin = $tecnico->checkins
            ->flatMap(fn (ServiceOrderCheckin $visita) => $this->pontos($visita));

        $pontosPercurso = $trilha->map(static fn (TechnicianLocation $p): array => [
            'lat' => (float) $p->latitude,
            'lng' => (float) $p->longitude,
            'hora' => $p->recorded_at?->toIso8601String(),
            'ordem' => $p->serviceOrder?->number ?? 'Em deslocamento',
            'tipo' => 'Percurso GPS',
        ]);

        $rota = $pontosCheckin
            ->concat($pontosPercurso)
            ->sortBy('hora')
            ->values()
            ->all();

        $ultimo = $tecnico->last_location_at;
        $posicaoAtual = $tecnico->latitude !== null && $tecnico->longitude !== null
            ? [
                'lat' => (float) $tecnico->latitude,
                'lng' => (float) $tecnico->longitude,
            ]
            : null;

        return [
            'id' => $tecnico->id,
            'nome' => $tecnico->name,
            'funcao' => $tecnico->region !== null && $tecnico->region !== '' ? $tecnico->region : 'Campo',
            'situacao' => $tecnico->status,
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
