<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** IS-803 · Tema 3.4 · Luis Figueroa: audit trail of emitted domain events. */
class AuditoriaSolicitud extends Model
{
    protected $table = 'auditoria_solicitud';

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ocurrido_en' => 'datetime'];
    }
}
