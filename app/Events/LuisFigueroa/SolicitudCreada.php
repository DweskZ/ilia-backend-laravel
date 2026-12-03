<?php

namespace App\Events\LuisFigueroa;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * IS-803 · Tema 3.4 · Luis Figueroa
 * Domain event emitted once a Solicitud has been persisted and committed.
 * Carries only primitives, so it serializes cleanly for queued listeners.
 */
class SolicitudCreada
{
    use Dispatchable;

    public function __construct(
        public readonly int $solicitudId,
        public readonly string $fecha,
        public readonly string $correlationId,
        public readonly string $eventoId,
    ) {}
}
