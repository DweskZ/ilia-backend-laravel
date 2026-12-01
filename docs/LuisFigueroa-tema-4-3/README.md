# Práctica IS-803 · Tema 4.3: Configuraciones y aprovisionamiento de entornos

**Estudiante:** Luis Figueroa  
**Dominio:** ILIA (plataforma de formación docente).  
**Módulo individual:** sufijo `LuisFigueroa`.

El laboratorio tiene cinco nodos, cada uno en su propio contenedor: **cliente**, **proxy inverso NGINX**, **backend Laravel**, **PostgreSQL** y **servidor de archivos**. Están repartidos en dos redes de Docker. El cliente solo alcanza al proxy, y el proxy es el único nodo con un puerto publicado en el equipo anfitrión (`8080`). La base de datos no publica el `5432` y vive en una red `internal`, sin salida al exterior.

![Diagrama](diagrama.png)

## a. Cómo ejecutar

```bash
cd infra/luisfigueroa
cp .env.lab.example .env.lab          # APP_KEY y DB_PASSWORD; ignorado por Git y por Docker
docker build -t is803-api:v1 ../..    # imagen del tema 4.1
docker compose --env-file .env.lab up -d
docker exec lab-api php artisan migrate --force
../../docs/LuisFigueroa-tema-4-3/pruebas.sh
```

## b. Nodos, direcciones y puertos

| # | Nodo | Contenedor | Red · IP | Puerto | Responsabilidad |
|---|---|---|---|---|---|
| 1 | Cliente | `lab-cliente` | publica · 172.30.10.10 | — | Hace las peticiones (curl). |
| 2 | Proxy inverso | `lab-proxy` | publica · 172.30.10.20 / interna · 172.30.20.20 | **8080** (publicado) | Único punto de entrada. `/api/` → api:8000 y `/archivos/` → archivos:80; cualquier otra ruta → 404. |
| 3 | Backend | `lab-api` | interna · 172.30.20.30 | 8000 | API Laravel (`is803-api:v1`). |
| 4 | Base de datos | `lab-db` | interna · 172.30.20.40 | 5432 (no publicado) | PostgreSQL 17 con el volumen `datos_db`. |
| 5 | Servidor de archivos | `lab-archivos` | interna · 172.30.20.50 | 80 | NGINX estático, de solo lectura. |

**Ruta de una solicitud:** cliente → `proxy:8080/api/health` → `api:8000` → (PostgreSQL solo si el endpoint lo necesita) → respuesta con `X-Request-ID`.

**Orden de arranque:** `db` (healthy) → `api` (healthy) → `proxy`. El cliente y el servidor de archivos no dependen de otros nodos. Compose lo garantiza con `depends_on: condition: service_healthy`.

## c. Variables (sin valores)

| Variable | Nodo | Dónde se define |
|---|---|---|
| `APP_KEY` | api | `.env.lab` |
| `DB_PASSWORD` | api y db (`POSTGRES_PASSWORD`) | `.env.lab` |
| `DB_CONNECTION=pgsql`, `DB_HOST=db`, `DB_PORT=5432`, `DB_DATABASE=ilia`, `DB_USERNAME=ilia` | api | `compose.yml` |
| `INSTANCE_ID=api-lab` | api | `compose.yml` |

## d. Comprobaciones

| Desde | Hacia | Resultado |
|---|---|---|
| proxy | `api:8000/api/health` | 200 `{"status":"ok","instance":"api-lab"}` |
| anfitrión | `localhost:8080/api/health` | 200, con la cabecera `X-Request-ID` |
| cliente | `proxy:8080/api/health` y `/archivos/guia-docente.txt` | 200 y 200 |
| cliente | `proxy:8080/admin` | 404 (ruta no publicada) |
| cliente | `db:5432` / `api:8000` | `curl: (6) Could not resolve host` |
| cliente | `172.30.20.40:5432` | `curl: (28) Connection timed out` |
| anfitrión | `127.0.0.1:5432` | `Connection refused` |
| api | `db:5432` | migraciones aplicadas (`migrate:status`) |

`nginx -t` valida la configuración y `nginx -s reload` la aplica sin cortar el servicio. Capturas en `capturas/` (01 a 04).
