<?php

namespace App\Http\Controllers\Deploy;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Endpoint de readiness: verifica se a conexão com o banco responde sem expor
 * detalhes internos, stack trace ou credenciais em caso de falha.
 */
class ReadinessController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');

            return response()->json([
                'status' => 'ready',
                'timestamp' => now()->toIso8601String(),
            ]);
        } catch (Throwable) {
            return response()->json([
                'status' => 'degraded',
                'timestamp' => now()->toIso8601String(),
            ], 503);
        }
    }
}
