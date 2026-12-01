<?php

namespace App\Http\Middleware\LuisFigueroa;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * IS-803 · Tema 4.4 · Luis Figueroa
 * Propagates (or generates) X-Correlation-ID and writes one structured log line
 * per request: correlation id, instant, instance, method, route, status, duration.
 * No headers, bodies or credentials are logged.
 */
class CorrelacionSolicitud
{
    public const CABECERA = 'X-Correlation-ID';

    public function handle(Request $request, Closure $next): Response
    {
        $entrante = (string) $request->headers->get(self::CABECERA, '');
        $correlationId = preg_match('/^[A-Za-z0-9._-]{8,64}$/', $entrante) ? $entrante : (string) Str::uuid();
        $request->attributes->set('correlation_id', $correlationId);

        $inicio = hrtime(true);
        $response = $next($request);
        $response->headers->set(self::CABECERA, $correlationId);

        Log::channel('luisfigueroa_observabilidad')->info('solicitud', [
            'correlation_id' => $correlationId,
            'instance' => config('app.instance_id') ?: gethostname(),
            'metodo' => $request->method(),
            'ruta' => '/'.$request->path(),
            'estado' => $response->getStatusCode(),
            'duracion_ms' => round((hrtime(true) - $inicio) / 1e6, 1),
        ]);

        return $response;
    }
}
