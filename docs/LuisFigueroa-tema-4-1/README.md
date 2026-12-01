# Práctica IS-803 · Tema 4.1: Arquitecturas de ejecución y aislamiento

**Estudiante:** Luis Figueroa  
**Dominio:** ILIA (plataforma de formación docente).  
**Módulo individual:** sufijo `LuisFigueroa`.

La API Laravel se empaqueta en la imagen `is803-api:v1` y se ejecuta en **dos contenedores** creados a partir de esa misma imagen, publicados en puertos distintos del equipo anfitrión (`8001` y `8002`). `GET /api/health` responde `{"status":"ok","instance":"..."}`, y el campo `instance` indica qué contenedor contestó. Si se detiene uno de los contenedores, el otro sigue respondiendo.

![Diagrama](diagrama.png)

## a. Cómo ejecutar

```bash
cp .env.docker.example .env.docker                 # ignorado por Git y por Docker
php artisan key:generate --show                    # pegar el valor en APP_KEY de .env.docker

docker build -t is803-api:v1 .
docker run -d --name api-a -p 8001:8000 --env-file .env.docker -e INSTANCE_ID=api-a is803-api:v1
docker run -d --name api-b -p 8002:8000 --env-file .env.docker -e INSTANCE_ID=api-b is803-api:v1

curl http://localhost:8001/api/health              # {"status":"ok","instance":"api-a"}
curl http://localhost:8002/api/health              # {"status":"ok","instance":"api-b"}
docker stop api-a                                  # :8001 deja de responder, :8002 sigue respondiendo

docs/LuisFigueroa-tema-4-1/pruebas.sh              # la secuencia completa
php artisan test --filter=SaludTest
```

## b. Archivos

| Archivo | Para qué sirve |
|---|---|
| `Dockerfile` | Tiene dos etapas. La etapa `vendor` (`composer:2`) instala las dependencias con `--no-dev`. La etapa final (`php:8.4-cli`) agrega `sockets` y `pdo_pgsql`, copia `vendor/` y el código, genera el autoloader, se ejecuta con el usuario `www-data` y declara `EXPOSE 8000`, `HEALTHCHECK` y `CMD artisan serve`. |
| `.dockerignore` | Deja fuera del contexto de construcción `.env`, `.env.*`, `auth.json`, `storage/*.key`, `vendor/`, `.git`, `tests/`, `docs/` y los logs. |
| `.env.docker.example` | Variables necesarias, sin valores secretos: `APP_KEY`, `APP_ENV`, `LOG_CHANNEL=stderr`, `DB_*`, `SESSION_DRIVER`, `CACHE_STORE`. |
| `SaludController` + `routes/api.php` | `GET /api/health`. `instance` toma el valor de `INSTANCE_ID` y, si no está definido, el `hostname`. |
| `tests/Feature/LuisFigueroa/SaludTest.php` | 2 pruebas (5 aserciones). |

## c. Decisiones

- **PHP 8.4 en lugar de 8.3.** El `composer.lock` resuelve componentes de Symfony 8, que Laravel 13 requiere y que exigen PHP ≥ 8.4.1. Con `php:8.3-cli`, `composer dump-autoload` falla en la verificación de plataforma.
- **Dependencias en una etapa aparte.** La etapa de dependencias solo copia `composer.json` y `composer.lock`, así que la capa de `vendor/` se reutiliza mientras esos archivos no cambien. Las herramientas de desarrollo (PHPUnit, Pail) no entran en la imagen.
- **La configuración se pasa al arrancar.** La imagen no contiene `.env` ni `APP_KEY`; se entregan con `--env-file` y `-e`. Por eso la misma imagen sirve para varias instancias con un `INSTANCE_ID` distinto para cada una.
- **`artisan serve` solo sirve para el laboratorio.** En producción se usaría PHP-FPM detrás de NGINX, o FrankenPHP/Octane. Un detalle observado: `artisan serve` no termina con SIGTERM, así que `docker stop` espera los 10 s de gracia y termina el proceso con SIGKILL (`Exited (137)`).
- **Puerto 8000 dentro y puertos distintos fuera.** Cada contenedor tiene su propia pila de red, así que los dos escuchan en el `8000` sin conflicto. Lo que no puede repetirse es el puerto del equipo anfitrión.

## d. Resultados

| Momento | `:8001` (api-a) | `:8002` (api-b) |
|---|---|---|
| Antes de detener | 200 `{"status":"ok","instance":"api-a"}` | 200 `{"status":"ok","instance":"api-b"}` |
| Después de `docker stop api-a` | `curl: (7) Couldn't connect` · HTTP 000 | 200 `{"status":"ok","instance":"api-b"}` |
| Después de `docker start api-a` | 200 `{"status":"ok","instance":"api-a"}` | 200 |

Capturas en `capturas/` (01 a 05).
