<?php

namespace App\Listeners\LuisFigueroa;

use App\Events\LuisFigueroa\SolicitudCreada;
use App\Models\AuditoriaSolicitud;
use App\Models\Solicitud;
use Illuminate\Support\Facades\Log;

/**
 * IS-803 · Tema 3.4 · Luis Figueroa
 * Synchronous listener: stores an audit row for the event and logs it.
 */
class RegistrarAuditoria
{
    public function handle(SolicitudCreada $evento): void
    {
        AuditoriaSolicitud::create([
            'evento' => 'SolicitudCreada',
            'evento_id' => $evento->eventoId,
            'solicitud_id' => $evento->solicitudId,
            'correlation_id' => $evento->correlationId,
            'ocurrido_en' => $evento->fecha,
        ]);

        Log::channel('luisfigueroa_reactivo')->info('auditoria registrada', [
            'evento' => 'SolicitudCreada',
            'evento_id' => $evento->eventoId,
            'solicitud_id' => $evento->solicitudId,
            'correlation_id' => $evento->correlationId,
            'listener' => static::class,
            'solicitud_persistida' => Solicitud::find($evento->solicitudId) !== null,
        ]);
    }
}
