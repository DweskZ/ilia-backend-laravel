# Práctica IS-803 · Tema 3.3: Orquestación y composición de capacidades

**Estudiante:** Luis Figueroa  
**Dominio:** ILIA (plataforma de formación docente).  
**Módulo individual:** sufijo `LuisFigueroa`.

Un orquestador Laravel (`GET /api/resumen-solicitud/101`) consulta dos servicios independientes, el de **usuarios** y el de **estados**, valida sus respuestas y entrega al cliente **una sola respuesta unificada**. Si alguno falla, el cliente recibe un 502 con un mensaje controlado (sin trazas) y el detalle técnico queda en el log con el mismo `correlation_id`.

## a. Cómo ejecutar

```bash
# Servicios de prueba: una API PHP independiente (no es Laravel), un proceso por servicio
php -S 127.0.0.1:8081 servicios/LuisFigueroa/index.php      # usuarios
php -S 127.0.0.1:8082 servicios/LuisFigueroa/index.php      # estados

# Orquestador
php artisan serve --port=8080

docs/LuisFigueroa-tema-3-3/pruebas.sh          # S, P1..P5 y L (el script levanta/detiene los servicios)
docs/LuisFigueroa-tema-3-3/pruebas.sh PM       # colección de Postman con newman
php artisan test --filter=OrquestacionSolicitud
```

Postman: importar `postman_collection.json` (variables `base`, `usuarios`, `estados`). Para el caso de fallo, detener el proceso de `:8082` antes de enviar la última petición.

Variables opcionales (`config/services.php`): `LUISFIGUEROA_USUARIOS_URL`, `LUISFIGUEROA_ESTADOS_URL`, `LUISFIGUEROA_SERVICIOS_TIMEOUT` (3 s por defecto).

## b. Servicios de prueba (`servicios/LuisFigueroa/index.php`)

| Ruta | Respuesta |
|---|---|
| `GET /usuarios/7` | `{"id":7,"nombre":"Ana"}` |
| `GET /estados/101` | `{"solicitud_id":101,"estado":"pendiente"}` |
| otra | 404 `{"error":"No encontrado"}` |

Cada proceso registra en su salida la petición y el `X-Correlation-ID` que recibió (así se comprueba la propagación) y lo devuelve en la cabecera. Simulación de fallos por proceso: `FALLO=error` (responde 500), `FALLO=lento` (responde a los 5 s) o detener el proceso (sin conexión).

## c. Orquestador

| Pieza | Responsabilidad |
|---|---|
| `ResumenSolicitudController` | Resuelve el `correlation_id`, llama al orquestador y traduce el resultado a 200 / 404 / 502. |
| `Orquestacion\OrquestadorSolicitudes` | Consulta cada servicio con `Http::timeout(3)->get(...)` y propaga `X-Correlation-ID`; valida código HTTP y campos obligatorios; compone el resumen. |
| `Orquestacion\ServicioNoDisponibleException` | Lleva el servicio que falló, un motivo apto para el cliente y el detalle técnico, que solo va al log. |
| canal de log `luisfigueroa_orquestacion` | `storage/logs/luisfigueroa-orquestacion.log`: una línea INFO por servicio que responde y una ERROR por fallo. |

El orquestador guarda su propio registro de qué usuario presentó cada solicitud (`SOLICITANTES = [101 => 7]`), porque el servicio de estados no lo informa. Una solicitud desconocida responde 404 sin consultar a nadie.

**Validación de cada servicio:** cualquiera de estas situaciones se trata como fallo del servicio y produce 502:

| Situación | Motivo registrado |
|---|---|
| No hay proceso escuchando | `sin conexión` |
| Tarda más de 3 s | `tiempo de espera agotado` |
| Código distinto de 2xx | `respondió HTTP <código>` |
| JSON sin los campos esperados | `respuesta con formato inesperado` |

## d. Correlation ID

- Si el cliente envía `X-Correlation-ID` válido (8 a 64 caracteres `A-Za-z0-9._-`), se **propaga**; si no lo envía o es inválido, se **genera** un UUID.
- Se reenvía a los dos servicios, se devuelve en el cuerpo (`correlation_id`) y en la cabecera de la respuesta, y aparece en cada línea del log. Con ese valor se sigue una petición de punta a punta.

## e. Respuestas

| Caso | HTTP | Cuerpo |
|---|---|---|
| Ambos servicios responden | 200 | `{"solicitud_id":101,"usuario":{"id":7,"nombre":"Ana"},"estado":"pendiente","correlation_id":"…"}` |
| Un servicio falla | 502 | `{"mensaje":"No fue posible obtener el resumen de la solicitud: el servicio de estados no está disponible.","servicio":"estados","correlation_id":"…"}` |
| Solicitud desconocida | 404 | `{"mensaje":"La solicitud no existe.","correlation_id":"…"}` |

## f. Diagrama de secuencia

![Secuencia cliente → orquestador → servicios → respuesta unificada](diagrama.png)

Fuente mermaid: [`seq.mmd`](seq.mmd).

## g. Casos de prueba (`pruebas.sh`)

| Caso | Escenario | Observado |
|---|---|---|
| S | Servicios directos | `/usuarios/7` y `/estados/101` devuelven el JSON pedido |
| P1 | Flujo normal con `X-Correlation-ID: cli-demo-0001` | 200 unificado; ambos servicios registran `cli-demo-0001`; 3 líneas INFO |
| P2 | Sin cabecera | 200 con un UUID generado, que también recibe el servicio de estados |
| P3 | Servicio de estados detenido | 502 controlado en ~15 ms; log ERROR `sin conexión` |
| P4 | Servicio de estados lento (5 s) | 502 a los **3,0 s** (corta el timeout); log ERROR `tiempo de espera agotado` |
| P5 | Servicio de usuarios responde 500 | 502 controlado; log ERROR `respondió HTTP 500` |
| L | Comparación en el log | INFO para el flujo normal y ERROR con el motivo técnico para cada fallo |
| PM | Colección de Postman (newman) | 7/7 aserciones correctas, incluido el caso con un servicio caído |

Pruebas automatizadas: `tests/Feature/LuisFigueroa/OrquestacionSolicitudTest.php` (7 tests con `Http::fake`: flujo normal, propagación, ID inválido, 500, servicio caído sin trazas, formato inesperado, 404).

## h. Límites

- Las dos llamadas son secuenciales: el tiempo total es la suma de ambos servicios (como máximo unos 6 s si ambos se acercan al timeout). Con `Http::pool` se podrían hacer en paralelo.
- No hay reintentos ni *circuit breaker*: un fallo del servicio devuelve 502 de inmediato.
- No hay respuesta parcial: si un servicio falla, no se devuelve la mitad del resumen.

## Capturas

![S](capturas/S.png)
![P1](capturas/P1.png)
![P2](capturas/P2.png)
![P3](capturas/P3.png)
![P4](capturas/P4.png)
![P5](capturas/P5.png)
![L](capturas/L.png)
![PM-a](capturas/PMa.png)
![PM-b](capturas/PMb.png)
![Tests](capturas/T.png)
