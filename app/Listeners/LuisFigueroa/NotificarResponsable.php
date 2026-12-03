<?php

namespace App\Listeners\LuisFigueroa;

use App\Events\LuisFigueroa\SolicitudCreada;
use App\Models\Solicitud;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * IS-803 · Tema 3.4 · Luis Figueroa
 * Queued listener: simulates notifying the person responsible (no real email).
 * Runs on a worker, only after the surrounding transaction committed.
 */
class NotificarResponsable implements ShouldQueue
{
    public const DESTINATARIO = 'responsable@ilia.test';

    public bool $afterCommit = true;

    public int $tries = 3;

    public function handle(SolicitudCreada $evento): void
    {
        Log::channel('luisfigueroa_reactivo')->info('notificacion simulada', [
            'evento_id' => $evento->eventoId,
            'solicitud_id' => $evento->solicitudId,
            'correlation_id' => $evento->correlationId,
            'destinatario' => self::DESTINATARIO,
            'listener' => static::class,
            'solicitud_persistida' => Solicitud::find($evento->solicitudId) !== null,
            'pid' => getmypid(),
        ]);
    }

    public function failed(SolicitudCreada $evento, Throwable $e): void
    {
        Log::channel('luisfigueroa_reactivo')->error('notificacion fallida', [
            'evento_id' => $evento->eventoId,
            'solicitud_id' => $evento->solicitudId,
            'correlation_id' => $evento->correlationId,
            'listener' => static::class,
            'motivo' => $e::class,
        ]);
    }
}
