<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Service;
use App\Services\Field\RouteSequenceValidator;
use App\Support\DashboardMetrics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $usuario = $request->user();

        // O painel reunia dezenas de contagens no TiDB a cada abertura. Em banco
        // remoto isso dominava o tempo da página. O TTL curto mantém os números
        // vivos sem pagar o preço das consultas em cada clique. A chave inclui as
        // permissões para uma mudança de papel aparecer na hora.
        $chave = 'painel:v2:'.$usuario->id.':'.md5(implode('|', $usuario->permissionSlugs()));

        $carregar = static function () use ($usuario): array {
            $painel = (new DashboardMetrics($usuario))->toArray();

            $painel['clientes_recentes'] = $usuario->hasPermission('clients.view')
                ? Client::query()
                    ->withCount('serviceOrders')
                    ->latest('id')
                    ->limit(5)
                    ->get(['id', 'name', 'phone', 'email', 'status'])
                    ->map(static fn (Client $cli): array => [
                        'id' => $cli->id,
                        'name' => $cli->name,
                        'phone' => $cli->phone,
                        'email' => $cli->email,
                        'service_orders_count' => (int) ($cli->service_orders_count ?? 0),
                    ])
                    ->all()
                : [];

            $painel['servicos_destaque'] = $usuario->hasPermission('services.view')
                ? Service::query()
                    ->where('status', 'active')
                    ->orderByDesc('price')
                    ->limit(5)
                    ->get(['id', 'name', 'description', 'price', 'estimated_minutes'])
                    ->map(static fn (Service $srv): array => [
                        'id' => $srv->id,
                        'name' => $srv->name,
                        'price' => (float) $srv->price,
                        'estimated_minutes' => $srv->estimated_minutes !== null ? (int) $srv->estimated_minutes : null,
                    ])
                    ->all()
                : [];

            return $painel;
        };

        // Nos testes cada caso monta seu próprio banco e espera ler o que acabou
        // de gravar; o memo de produção esconderia essa mudança.
        $painel = app()->runningUnitTests()
            ? $carregar()
            : Cache::remember($chave, now()->addSeconds(45), $carregar);

        return view('dashboard', [
            'usuario' => $usuario,
            'painel' => $painel,
            'raioGeofence' => RouteSequenceValidator::raioConfigurado(),
        ]);
    }
}
