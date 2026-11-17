<?php

/*
 * IS-803 · Tema 3.3 · Luis Figueroa: independent test services consumed by the orchestrator.
 *
 * This is NOT part of the Laravel app: it is a tiny standalone API run with PHP's built-in server.
 * Run one process per service so each one can fail on its own:
 *
 *   php -S 127.0.0.1:8081 servicios/LuisFigueroa/index.php     # servicio de usuarios
 *   php -S 127.0.0.1:8082 servicios/LuisFigueroa/index.php     # servicio de estados
 *
 * Failure simulation (optional, per process):
 *   FALLO=error php -S ...   -> responds 500
 *   FALLO=lento php -S ...   -> waits 5 s before answering (longer than the orchestrator's 3 s timeout)
 *   stopping the process (Ctrl+C) -> connection refused
 */

$usuarios = [7 => ['id' => 7, 'nombre' => 'Ana']];
$estados = [101 => ['solicitud_id' => 101, 'estado' => 'pendiente']];

$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$correlacion = $_SERVER['HTTP_X_CORRELATION_ID'] ?? '-';
$fallo = getenv('FALLO') ?: '';

function responder(int $codigo, array $cuerpo, string $correlacion, string $ruta): void
{
    http_response_code($codigo);
    header('Content-Type: application/json');
    header('X-Correlation-ID: '.$correlacion);
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
    error_log(sprintf('GET %s -> %d  X-Correlation-ID: %s', $ruta, $codigo, $correlacion));
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder(405, ['error' => 'Método no permitido'], $correlacion, $ruta);

    return;
}

if ($fallo === 'lento') {
    sleep(5);
}

if ($fallo === 'error') {
    responder(500, ['error' => 'Fallo interno simulado'], $correlacion, $ruta);

    return;
}

if (preg_match('#^/usuarios/(\d+)$#', $ruta, $m) && isset($usuarios[(int) $m[1]])) {
    responder(200, $usuarios[(int) $m[1]], $correlacion, $ruta);
} elseif (preg_match('#^/estados/(\d+)$#', $ruta, $m) && isset($estados[(int) $m[1]])) {
    responder(200, $estados[(int) $m[1]], $correlacion, $ruta);
} else {
    responder(404, ['error' => 'No encontrado'], $correlacion, $ruta);
}
