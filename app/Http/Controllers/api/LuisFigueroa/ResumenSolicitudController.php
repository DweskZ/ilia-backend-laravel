<?php

namespace App\Http\Controllers\api\LuisFigueroa;

use App\Http\Controllers\Controller;
use App\Services\LuisFigueroa\Orquestacion\OrquestadorSolicitudes;
use App\Services\LuisFigueroa\Orquestacion\ServicioNoDisponibleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** IS-803 · Tema 3.3 · Luis Figueroa: GET /api/resumen-solicitud/{id}, a single unified response. */
class ResumenSolicitudController extends Controller
{
    public function __construct(private readonly OrquestadorSolicitudes $orquestador) {}

    public function show(Request $request, int $id): JsonResponse
    {
        $correlationId = $this->correlationId($request);
        $log = Log::channel('luisfigueroa_orquestacion');

        if (! $this->orquestador->existe($id)) {
            return $this->json(['mensaje' => 'La solicitud no existe.', 'correlation_id' => $correlationId], 404, $correlationId);
        }

        try {
            $resumen = $this->orquestador->resumen($id, $correlationId);
        } catch (ServicioNoDisponibleException $e) {
            // Technical detail stays in the log; the client only gets a controlled message.
            $log->error('fallo al componer resumen', [
                'correlation_id' => $correlationId,
                'solicitud_id' => $id,
                'servicio' => $e->servicio,
                'motivo' => $e->motivo,
                'duracion_ms' => $e->duracionMs,
                'detalle' => $e->detalle,
            ]);

            return $this->json([
                'mensaje' => "No fue posible obtener el resumen de la solicitud: el servicio de {$e->servicio} no está disponible.",
                'servicio' => $e->servicio,
                'correlation_id' => $correlationId,
            ], 502, $correlationId);
        }

        $log->info('resumen compuesto', ['correlation_id' => $correlationId, 'solicitud_id' => $id]);

        return $this->json($resumen + ['correlation_id' => $correlationId], 200, $correlationId);
    }

    /** Propagates a valid incoming X-Correlation-ID or generates a new UUID. */
    private function correlationId(Request $request): string
    {
        $entrante = (string) $request->header('X-Correlation-ID', '');

        return preg_match('/^[A-Za-z0-9._-]{8,64}$/', $entrante) ? $entrante : (string) Str::uuid();
    }

    private function json(array $cuerpo, int $codigo, string $correlationId): JsonResponse
    {
        return response()->json($cuerpo, $codigo, ['X-Correlation-ID' => $correlationId], JSON_UNESCAPED_UNICODE);
    }
}
