# Práctica IS-803 · Tema 4.2: Despliegue y automatización de flujos

**Estudiante:** Luis Figueroa  
**Dominio:** ILIA (plataforma de formación docente).  
**Módulo individual:** sufijo `LuisFigueroa`.

GitHub Actions instala las dependencias de la API Laravel, valida la sintaxis y ejecuta las pruebas en **cada push y en cada pull request**. Entre esas pruebas está la de `GET /api/health` (`SaludTest`). Para comprobar que el flujo detecta errores, se introdujo un fallo controlado en el PR #1 y se corrigió en el commit siguiente.

![Diagrama](diagrama.png)

## a. Archivo de flujo

[`.github/workflows/ci.yml`](../../.github/workflows/ci.yml)

| Paso | Qué hace |
|---|---|
| Disparadores | `push` (cualquier rama) y `pull_request`. `concurrency` cancela una ejecución anterior de la misma rama. |
| Preparar PHP 8.4 | `shivammathur/setup-php@v2` con `mbstring`, `sockets` y `pdo_sqlite`. El lock exige PHP ≥ 8.4.1. |
| Validar Composer | `composer validate --no-check-publish` |
| Caché | `actions/cache@v5`, con clave basada en el hash de `composer.lock`. |
| Instalar dependencias | `composer install --no-interaction --prefer-dist` |
| Preparar el entorno | `cp .env.example .env` y `php artisan key:generate`. El `.env` real nunca está en el repositorio. |
| Validación sintáctica | `php -l` sobre `app`, `config`, `database`, `routes` y `tests`. |
| Ejecutar pruebas | `php artisan test`: 86 pruebas con SQLite en memoria (`phpunit.xml`). |

## b. Fallo controlado y corrección

| Commit | Cambio | Resultado |
|---|---|---|
| `a646af4` refactor(salud) | `/api/health` responde `"status":"up"` en lugar de `"ok"` | ✗ push y pull_request: `SaludTest` falla, 2 fallidas y 84 correctas |
| `14649c8` fix(salud) | Se restaura `"status":"ok"` | ✓ push y pull_request |
| merge del PR #1 | — | ✓ push a `main` |

La prueba `SaludTest` fija el contrato `{"status":"ok","instance":...}`. Sin actualizar el contrato, el cambio rompía a los clientes que dependen de esa respuesta: el `HEALTHCHECK` del contenedor (tema 4.1) y el balanceador (tema 4.4). Por eso la corrección fue restaurar el contrato y no modificar la prueba.

- Ejecución fallida: https://github.com/DweskZ/ilia-backend-laravel/actions/runs/46725601912
- Ejecución correcta: https://github.com/DweskZ/ilia-backend-laravel/actions/runs/46726052151
- Pull request: https://github.com/DweskZ/ilia-backend-laravel/pull/1

## c. Reproducir en local

```bash
composer install && cp .env.example .env && php artisan key:generate
php artisan test                         # lo mismo que ejecuta el job
```

Capturas en `capturas/` (01 a 07).
