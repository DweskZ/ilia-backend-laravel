<?php

namespace App\Services\LuisFigueroa\Orquestacion;

use RuntimeException;

/**
 * A downstream service failed (no connection, timeout, non-2xx or unexpected body).
 * $servicio and $motivo are safe to show to the client; $detalle is technical and only goes to the log.
 */
class ServicioNoDisponibleException extends RuntimeException
{
    public function __construct(
        public readonly string $servicio,
        public readonly string $motivo,
        public readonly string $detalle = '',
        public readonly int $duracionMs = 0,
    ) {
        parent::__construct("Servicio {$servicio}: {$motivo}");
    }
}
