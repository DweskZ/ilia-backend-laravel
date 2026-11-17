<?php

namespace App\Services\LuisFigueroa\Orquestacion;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Orchestrator: composes the request summary from two independent services (usuarios, estados).
 * Each call has its own timeout and its response code and body are validated before composing.
 */
class OrquestadorSolicitudes
{
    /** Local registry owned by the orchestrator: which user filed each request. */
    public const SOLICITANTES = [101 => 7];

    public function existe(int $solicitudId): bool
    {
        return isset(self::SOLICITANTES[$solicitudId]);
    }

    /**
     * @return array{solicitud_id:int, usuario:array{id:int, nombre:string}, estado:string}
     *
     * @throws ServicioNoDisponibleException
     */
    public function resumen(int $solicitudId, string $correlationId): array
    {
        $usuarioId = self::SOLICITANTES[$solicitudId];
        $cfg = config('services.luisfigueroa');

        $usuario = $this->consultar('usuarios', "{$cfg['usuarios_url']}/usuarios/{$usuarioId}", $correlationId, ['id', 'nombre']);
        $estado = $this->consultar('estados', "{$cfg['estados_url']}/estados/{$solicitudId}", $correlationId, ['solicitud_id', 'estado']);

        return [
            'solicitud_id' => (int) $estado['solicitud_id'],
            'usuario' => ['id' => (int) $usuario['id'], 'nombre' => (string) $usuario['nombre']],
            'estado' => (string) $estado['estado'],
        ];
    }

    /** @param list<string> $campos required fields in the service response */
    private function consultar(string $servicio, string $url, string $correlationId, array $campos): array
    {
        $inicio = hrtime(true);
        $ms = fn () => (int) ((hrtime(true) - $inicio) / 1_000_000);

        try {
            $respuesta = Http::timeout((int) config('services.luisfigueroa.timeout', 3))
                ->acceptJson()
                ->withHeaders(['X-Correlation-ID' => $correlationId])
                ->get($url);
        } catch (ConnectionException $e) {
            $agotado = str_contains($e->getMessage(), 'cURL error 28');
            throw new ServicioNoDisponibleException(
                $servicio,
                $agotado ? 'tiempo de espera agotado' : 'sin conexión',
                $e->getMessage(),
                $ms(),
            );
        }

        if (! $respuesta->successful()) {
            throw new ServicioNoDisponibleException($servicio, "respondió HTTP {$respuesta->status()}", mb_substr($respuesta->body(), 0, 200), $ms());
        }

        $cuerpo = $respuesta->json();
        if (! is_array($cuerpo) || array_diff($campos, array_keys($cuerpo)) !== []) {
            throw new ServicioNoDisponibleException($servicio, 'respuesta con formato inesperado', mb_substr($respuesta->body(), 0, 200), $ms());
        }

        Log::channel('luisfigueroa_orquestacion')->info('servicio respondió', [
            'correlation_id' => $correlationId,
            'servicio' => $servicio,
            'url' => $url,
            'status' => $respuesta->status(),
            'duracion_ms' => $ms(),
        ]);

        return $cuerpo;
    }
}
