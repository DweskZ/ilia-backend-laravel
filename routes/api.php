<?php

use App\Http\Controllers\api\CursoController;
use App\Http\Controllers\api\EstadoController;
use App\Http\Controllers\api\EstudianteController;
use App\Http\Controllers\api\LuisFigueroa\AuthTokenController;
use App\Http\Controllers\api\LuisFigueroa\EntregaController;
use App\Http\Controllers\api\LuisFigueroa\EventoEntregaController;
use App\Http\Controllers\api\LuisFigueroa\IntegracionEntregaController;
use App\Http\Controllers\api\LuisFigueroa\ResumenSolicitudController;
use App\Http\Controllers\api\LuisFigueroa\RevisionController;
use App\Http\Controllers\api\LuisFigueroa\SaludController;
use App\Http\Controllers\api\LuisFigueroa\SolicitudController;
use App\Http\Middleware\LuisFigueroa\CorrelacionSolicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/estado', [EstadoController::class, 'index']);

Route::get('/cursos', [CursoController::class, 'index']);
Route::get('/cursos/{id}', [CursoController::class, 'show']);

Route::get('/estudiantes', [EstudianteController::class, 'index']);
Route::get('/estudiantes/{id}', [EstudianteController::class, 'show']);

// IS-803 · Tema 2.2 · Luis Figueroa: contrato JSON de entregas de taller
// Tema 2.4: all entregas routes require a Sanctum bearer token; EntregaPolicy decides who can do what.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/entregas', [EntregaController::class, 'index']);
    Route::post('/entregas', [EntregaController::class, 'store']);
    Route::get('/entregas/{id}', [EntregaController::class, 'show']);
    Route::delete('/entregas/{id}', [EntregaController::class, 'destroy']);
    Route::post('/auth/logout', [AuthTokenController::class, 'destroy']);
});

// IS-803 · Tema 2.4 · Luis Figueroa: public login that issues the bearer token (rate limited).
Route::post('/auth/token', [AuthTokenController::class, 'store'])->middleware('throttle:10,1');

// IS-803 · Tema 2.3 · Luis Figueroa: traducción de dos orígenes al contrato común
Route::post('/integracion/entregas/web', [IntegracionEntregaController::class, 'web']);
Route::post('/integracion/entregas/movil', [IntegracionEntregaController::class, 'movil']);

// IS-803 · Tema 3.1 · Luis Figueroa: revisión automática del pedido (asíncrona con RabbitMQ y su equivalente síncrono)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/revisiones', [RevisionController::class, 'store']);
    Route::post('/revisiones/sincronas', [RevisionController::class, 'sincrona']);
    Route::get('/revisiones/{correlation_id}', [RevisionController::class, 'show']);
});

// IS-803 · Tema 3.2 · Luis Figueroa: Message Filter + Content-Based Router sobre RabbitMQ (solo admin)
Route::middleware('auth:sanctum')->post('/eventos/entregas', [EventoEntregaController::class, 'store']);

// IS-803 · Tema 3.3 · Luis Figueroa: orquestador que compone usuarios + estados en una respuesta unificada
Route::get('/resumen-solicitud/{id}', [ResumenSolicitudController::class, 'show'])->whereNumber('id');

// IS-803 · Temas 4.1 y 4.4 · Luis Figueroa: liveness (health) and readiness (ready) probes with correlation id
Route::middleware(CorrelacionSolicitud::class)->group(function () {
    Route::get('/health', [SaludController::class, 'health']);
    Route::get('/ready', [SaludController::class, 'ready']);
});

// IS-803 · Tema 3.4 · Luis Figueroa: arquitectura de eventos. Persists a solicitud, then emits SolicitudCreada (auditoría síncrona + notificación en cola).
Route::middleware(CorrelacionSolicitud::class)->post('/solicitudes', [SolicitudController::class, 'store']);
