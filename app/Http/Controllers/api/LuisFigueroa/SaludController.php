<?php

namespace App\Http\Controllers\api\LuisFigueroa;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * IS-803 · Temas 4.1 y 4.4 · Luis Figueroa
 * health = liveness: the process answers. ready = readiness: its dependencies answer too.
 */
class SaludController extends Controller
{
    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'instance' => $this->instancia(),
        ]);
    }

    public function ready(Request $request): JsonResponse
    {
        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            // The technical cause goes to the log only; the client gets a generic state.
            Log::channel('luisfigueroa_observabilidad')->warning('dependencia no disponible', [
                'correlation_id' => $request->attributes->get('correlation_id'),
                'instance' => $this->instancia(),
                'dependencia' => 'database',
                'error' => class_basename($e),
                'detalle' => mb_substr($e->getMessage(), 0, 160),
            ]);
            DB::purge();

            return response()->json([
                'ready' => false,
                'checks' => ['database' => 'unavailable'],
                'instance' => $this->instancia(),
            ], 503);
        }

        return response()->json([
            'ready' => true,
            'checks' => ['database' => 'ok'],
            'instance' => $this->instancia(),
        ]);
    }

    private function instancia(): string
    {
        return config('app.instance_id') ?: gethostname();
    }
}
