<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** IS-803 · Tema 3.4 · Luis Figueroa: request that triggers the SolicitudCreada event. */
class Solicitud extends Model
{
    public const PENDIENTE = 'pendiente';

    protected $table = 'solicitud';

    protected $guarded = [];
}
