<?php

namespace App\Http\Controllers\api\LuisFigueroa;

use App\Events\LuisFigueroa\SolicitudCreada;
use App\Http\Controllers\Controller;
use App\Http\Requests\LuisFigueroa\StoreSolicitudRequest;
use App\Models\Solicitud;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDOException;

/**
 * IS-803 · Tema 3.4 · Luis Figueroa: POST /api/solicitudes.
 * Persists first, emits SolicitudCreada only after the commit.
 */
class SolicitudController extends Controller
{
    public function store(StoreSolicitudRequest $request): JsonResponse
    {
        $correlationId = (string) $request->attributes->get('correlation_id');
        $log = Log::channel('luisfigueroa_reactivo');

        try {
            $solicitud = DB::transaction(fn () => Solicitud::create([
                'asunto' => $request->validated('asunto'),
                'descripcion' => $request->validated('descripcion'),
                'estado' => Solicitud::PENDIENTE,
                'correlation_id' => $correlationId,
            ]));
        } catch (QueryException|PDOException $e) {
            // QueryException: the statement failed. PDOException: no connection at all
            // (thrown by beginTransaction). Technical detail never reaches the client.
            $log->error('no se guardo la solicitud; evento no emitido', [
                'correlation_id' => $correlationId,
                'motivo' => $e::class,
            ]);

            return $this->json([
                'mensaje' => 'No fue posible registrar la solicitud.',
                'correlation_id' => $correlationId,
            ], 503, $correlationId);
        }

        $log->info('solicitud guardada', ['solicitud_id' => $solicitud->id, 'correlation_id' => $correlationId]);

        $eventoId = (string) Str::uuid();
        SolicitudCreada::dispatch($solicitud->id, now()->toIso8601String(), $correlationId, $eventoId);

        $log->info('evento emitido', [
            'evento' => 'SolicitudCreada',
            'evento_id' => $eventoId,
            'solicitud_id' => $solicitud->id,
            'correlation_id' => $correlationId,
        ]);

        return $this->json([
            'id' => $solicitud->id,
            'asunto' => $solicitud->asunto,
            'estado' => $solicitud->estado,
            'evento' => 'SolicitudCreada',
            'evento_id' => $eventoId,
            'correlation_id' => $correlationId,
        ], 201, $correlationId);
    }

    private function json(array $cuerpo, int $codigo, string $correlationId): JsonResponse
    {
        return response()->json($cuerpo, $codigo, ['X-Correlation-ID' => $correlationId], JSON_UNESCAPED_UNICODE);
    }
}
