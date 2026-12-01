# Práctica IS-803 · Tema 4.4: Estabilidad operativa y observabilidad

**Estudiante:** Luis Figueroa  
**Dominio:** ILIA (plataforma de formación docente).  
**Módulo individual:** sufijo `LuisFigueroa`.

Esta práctica cubre dos guías:

- **Grupo 6 (observabilidad):** `GET /api/health` (vida) y `GET /api/ready` (preparación, que verifica PostgreSQL), con `X-Correlation-ID` y una línea JSON de log por solicitud. Se compara su comportamiento antes, durante y después de detener la base de datos.
- **Grupo 7 (resiliencia):** NGINX reparte las solicitudes entre `api-a` y `api-b`. Se detiene una instancia, se observa la degradación con reintento y sin reintento, y se comprueba la recuperación.

![Diagrama](diagrama.png)

## a. Cómo ejecutar

```bash
docker build -t is803-api:v1 .
cd infra/luisfigueroa/balanceo
docker compose --env-file ../.env.lab up -d          # db, api-a (:8001), api-b (:8002), lb (:8080)
source ../../../docs/LuisFigueroa-tema-4-4/pedir.sh  # función pedir <ruta> [correlation-id]
pedir /api/ready mi-id-0001
docker stop lab44-db      # /api/ready -> 503, /api/health -> 200
docker stop lab44-api-b   # el balanceador sigue atendiendo con api-a
php artisan test --filter='SaludTest|ObservabilidadTest'
```

## b. Código

| Pieza | Responsabilidad |
|---|---|
| `SaludController@health` | 200 `{"status":"ok","instance":...}`. No consulta dependencias. |
| `SaludController@ready` | Ejecuta `select 1`. Responde 200 `{"ready":true,...}` o 503 `{"ready":false,"checks":{"database":"unavailable"}}`. La causa técnica solo va al log. |
| `Middleware\LuisFigueroa\CorrelacionSolicitud` | Reutiliza `X-Correlation-ID` si es válido (8 a 64 caracteres `A-Za-z0-9._-`) o genera un UUID. Lo devuelve en la respuesta y registra una línea por solicitud. |
| canal `luisfigueroa_observabilidad` | Logs JSON (Monolog `JsonFormatter`). En los contenedores se escriben en `php://stderr`. |
| `config/database.php` (pgsql) | `PDO::ATTR_TIMEOUT` (`DB_CONNECT_TIMEOUT`, 2 s en el laboratorio) para que `/ready` falle rápido. |
| `ObservabilidadTest` | 5 pruebas: ready 200 y 503 sin filtrar detalles, health en 200 con la BD caída, propagación y generación del ID. |

## c. Resultados del grupo 6

| Momento | `/api/health` | `/api/ready` |
|---|---|---|
| Antes | 200 ×3 (3 a 4 ms) | 200 ×3 `{"database":"ok"}` |
| Durante (`docker stop lab44-db`) | 200 ×3 | **503** ×3 `{"database":"unavailable"}` |
| Después (`docker start` + healthy) | 200 ×3 | 200 ×3 |

| Estado | Alerta o acción |
|---|---|
| health 200 y ready 200 | Ninguna. |
| health 200 y ready 503 | Advertencia: dependencia caída. Sacar la instancia del balanceo (no reiniciarla) y revisar PostgreSQL. |
| health sin respuesta o 5xx | Crítica: el proceso está caído. Reiniciar el contenedor. |

## d. Resultados del grupo 7

| Escenario | Respuestas | Instancias | Degradación |
|---|---|---|---|
| Dos instancias | 10/10 · 200 | api-a y api-b alternadas | ninguna |
| api-b detenida, con reintento | 10/10 · 200 | solo api-a | la primera solicitud tarda 2,03 s (`proxy_connect_timeout`) |
| api-b detenida, sin reintento | 8 · 200 y 2 · **504** | api-a | cada vez que vence el `fail_timeout` (5 s), una solicitud prueba api-b y falla |
| api-b restaurada | 10/10 · 200 | alternadas otra vez | ninguna |

NGINX solo reintenta solicitudes idempotentes. Desde la versión 1.9.13, un `POST` no se reenvía a otra instancia salvo que se agregue `non_idempotent`, porque podría registrarse dos veces la misma operación (por ejemplo, una entrega duplicada).

Capturas en `capturas/` (01 a 05).
