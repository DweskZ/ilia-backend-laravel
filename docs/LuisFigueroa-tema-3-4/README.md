# Práctica IS-803 · Tema 3.4: Arquitecturas reactivas y de eventos

**Estudiante:** Luis Figueroa  
**Guía:** Grupo 02 (`SolicitudCreada` con dos consumidores independientes).  
**Dominio:** ILIA (plataforma de formación docente).  
**Módulo individual:** sufijo `LuisFigueroa`.

`POST /api/solicitudes` valida el asunto, guarda la solicitud en PostgreSQL y, **solo después del commit**, emite el evento de dominio `SolicitudCreada`. Dos consumidores reaccionan de forma independiente: `RegistrarAuditoria` (síncrono, escribe en la tabla `auditoria_solicitud`) y `NotificarResponsable` (en cola `database`, simula la notificación en el log). Cada solicitud se sigue de punta a punta con su `correlation_id`.

![Diagrama de secuencia](diagrama.png)

## a. Cómo ejecutar

```bash
php artisan migrate                       # crea solicitud y auditoria_solicitud (jobs ya existe)
php artisan serve --port=8090             # productor
php artisan queue:work                    # consumidor en cola (otra terminal)
php artisan event:list --event=SolicitudCreada

docs/LuisFigueroa-tema-3-4/pruebas.sh     # E, P1, P2, V, F1, F2
php artisan test --filter=EventoSolicitudCreada
```

Requiere `QUEUE_CONNECTION=database` en `.env`. Sin el worker, la auditoría se registra igual y la notificación queda pendiente en la tabla `jobs` hasta que se inicia `queue:work`.

## b. Piezas

| Pieza | Papel | Responsabilidad |
|---|---|---|
| `Http\Controllers\api\LuisFigueroa\SolicitudController` | Productor | Valida (`StoreSolicitudRequest`), guarda en una transacción y después emite `SolicitudCreada`. Si la BD falla, responde 503 sin emitir el evento. |
| `Events\LuisFigueroa\SolicitudCreada` | Evento | `solicitudId`, `fecha` (ISO-8601), `correlationId` y `eventoId` (UUID de cada emisión). Solo datos primitivos, por lo que se serializa sin problema para la cola. |
| `Listeners\LuisFigueroa\RegistrarAuditoria` | Consumidor 1 (síncrono) | Inserta una fila en `auditoria_solicitud` (FK a `solicitud`) y registra `auditoria registrada`. |
| `Listeners\LuisFigueroa\NotificarResponsable` | Consumidor 2 (`ShouldQueue`, `afterCommit`, 3 intentos) | Lo ejecuta `queue:work` en otro proceso. Registra `notificacion simulada` con el `pid` del worker y, si falla, `notificacion fallida`. |
| canal `luisfigueroa_reactivo` | Log | `storage/logs/luisfigueroa-reactivo.log` |

**Registro de los listeners:** Laravel 13 descubre automáticamente los listeners de `app/Listeners` por el tipo del parámetro de `handle()`. No se usa `Event::listen`, porque registraría cada listener dos veces. `php artisan event:list` lo confirma (captura E).

## c. Respuestas

| Caso | HTTP | Evento |
|---|---|---|
| Solicitud válida | 201 `{"id","asunto","estado":"pendiente","evento":"SolicitudCreada","evento_id","correlation_id"}` | Se emite una vez |
| Sin asunto o fuera de 5 a 150 caracteres | 422 `{"mensaje","errores"}` | No se emite |
| BD no disponible (`QueryException` o `PDOException`) | 503 `{"mensaje":"No fue posible registrar la solicitud.","correlation_id"}` | No se emite. El log registra solo la clase de la excepción |

## d. Cómo se comprobó que el evento se emite después de guardar

1. **Código:** `SolicitudCreada::dispatch(...)` está después de `DB::transaction(...)`, que ya devolvió la solicitud confirmada. Si la transacción lanza una excepción, el `dispatch` nunca se ejecuta.
2. **Log:** para cada `correlation_id` el orden es `solicitud guardada`, después `auditoria registrada` y `evento emitido`, y al final `notificacion simulada` (captura V). La auditoría aparece antes de `evento emitido` porque el dispatcher ejecuta el listener síncrono dentro de la misma llamada.
3. **Los consumidores leen la solicitud:** ambos registran `solicitud_persistida: true`, calculado con `Solicitud::find($id)` dentro del listener.
4. **Base de datos:** `auditoria_solicitud.solicitud_id` tiene una FK a `solicitud`, así que no puede existir una auditoría de una solicitud no guardada. Además, `auditoria.created_at >= solicitud.created_at` (columna `despues_de_guardar = t`).
5. **Caso de fallo:** con la BD inaccesible (F2) la respuesta es 503, el log dice `evento no emitido` y no hay auditoría ni notificación para `cli-sol-0503`.
6. **Pruebas:** `Event::assertNotDispatched` en los casos 422, tabla inexistente y conexión rechazada.

## e. Eventos síncronos frente a trabajos en cola

- `RegistrarAuditoria` corre **en el mismo proceso y la misma petición HTTP** que el productor. Si falla, la petición lo nota.
- `NotificarResponsable` solo se **encola** durante la petición (una fila en `jobs`). Lo ejecuta `queue:work` en otro proceso (otro `pid`), segundos después (captura W). Si falla, se reintenta hasta 3 veces sin afectar al cliente.
- *Publish/subscribe:* el productor no conoce a sus consumidores. Agregar un tercero es crear otra clase con `handle(SolicitudCreada $e)`, sin tocar el controlador.

## f. Casos de prueba (`pruebas.sh`)

| Caso | Escenario | Observado |
|---|---|---|
| E | `event:list` | `SolicitudCreada` tiene 2 listeners; `NotificarResponsable` aparece como `(ShouldQueue)` |
| P1 | Solicitud 1, `cli-sol-0001` | 201; auditoría en BD y notificación del worker con el mismo `evento_id` |
| P2 | Solicitud 2, `cli-sol-0002` | 201; otro `evento_id`; ambas reacciones con su propia correlación |
| W | Worker `queue:work` | Dos ejecuciones de `NotificarResponsable` con `DONE` |
| V | Orden de log y BD | guardada, auditoría, emitido y notificación; `despues_de_guardar = t` |
| F1 | Asunto vacío | 422; 0 líneas en el log de eventos y 0 filas |
| F2 | BD inaccesible (`DB_PORT=5999`) | 503 sin detalle técnico; `evento no emitido`; 0 auditorías |
| T | `EventoSolicitudCreadaTest` | 8 pruebas, 40 aserciones |

## Capturas

![E](capturas/E.png)
![P1](capturas/P1.png)
![P2](capturas/P2.png)
![W](capturas/W.png)
![V](capturas/V.png)
![F1](capturas/F1.png)
![F2](capturas/F2.png)
![T](capturas/T.png)
