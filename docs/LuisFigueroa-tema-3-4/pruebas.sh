#!/usr/bin/env bash
# IS-803 · Tema 3.4 · Luis Figueroa — Arquitecturas reactivas y de eventos.
#
# Requisitos:
#   php artisan serve --port=8090            # productor (API)
#   php artisan queue:work --queue=default   # consumidor en cola (NotificarResponsable)
# Uso:  ./pruebas.sh            # E, P1, P2, V, F1, F2
#       ./pruebas.sh P1         # un solo caso
cd "$(dirname "$0")/../.." || exit 1
BASE="${BASE:-http://127.0.0.1:8090}"
LOG=storage/logs/luisfigueroa-reactivo.log

# psql reads the connection from .env (variables already exported take precedence); the password is never printed.
while IFS='=' read -r k v; do [ -z "${!k}" ] && export "$k=$v"; done < <(rg '^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=' .env)
sql() { PGPASSWORD="$DB_PASSWORD" psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d "$DB_DATABASE" -P pager=off -c "$1"; }

crear() { # $1 correlation id  $2 asunto  [$3 base]
  local base="${3:-$BASE}"
  echo "\$ curl -i -X POST $base/api/solicitudes -H 'X-Correlation-ID: $1' -d '{\"asunto\":\"$2\"}'"
  curl -s -i -X POST "$base/api/solicitudes" -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "X-Correlation-ID: $1" -d "{\"asunto\":\"$2\"}" \
    | rg -v '^(Date|Host|Connection|X-Powered|Access-Control|Cache-Control|X-Content|Content-Type|X-Frame|Referrer|Permissions|Strict|Content-Security|Cross-Origin)'
  echo
}
seguir() { # $1 correlation id
  echo "\$ rg '$1' $LOG"
  # Compact view: time, level, message and the relevant context (listener class without namespace).
  rg "$1" "$LOG" | sd '^\[[0-9-]+ ([0-9:]+)\] local\.' '[$1] ' \
    | sd '"listener":"[^"]*?([A-Za-z]+)"' '"listener":"$1"' | sd ',"destinatario":"[^"]*"' '' | sd '"evento":"SolicitudCreada",' ''
}

E() {
  echo "### E — Registro de los consumidores (descubrimiento automático de Laravel 13)"
  echo '$ php artisan event:list --event=SolicitudCreada'
  php artisan event:list --event=SolicitudCreada
}

P() { # $1 caso  $2 correlation id  $3 asunto
  echo "### $1 — Solicitud con X-Correlation-ID: $2"
  crear "$2" "$3"
  sleep 2   # deja que el worker procese el trabajo en cola
  seguir "$2"; echo
  sql "select s.id as solicitud, s.created_at as guardada, a.evento, a.created_at as auditada
       from solicitud s join auditoria_solicitud a on a.solicitud_id = s.id where s.correlation_id = '$2';"
}
P1() { P P1 cli-sol-0001 'Revisión de la planificación del curso'; }
P2() { P P2 cli-sol-0002 'Habilitar acceso al módulo 3'; }

V() {
  echo "### V — El evento se emite después de guardar: orden en el log y en la base de datos"
  echo "\$ rg -o '(solicitud guardada|evento emitido|auditoria registrada|notificacion simulada).*correlation_id\":\"cli-sol-000[12]' $LOG"
  rg -o '\] local\.INFO: (solicitud guardada|evento emitido|auditoria registrada|notificacion simulada) .*?"correlation_id":"cli-sol-000[12]"' "$LOG" \
    | sd '^\] local\.INFO: ' '' | sd '\{.*"solicitud_id":(\d+).*"correlation_id":"([^"]+)"' 'solicitud_id=$1 correlation_id=$2'
  echo
  sql "select a.evento_id, a.solicitud_id, a.correlation_id, a.created_at >= s.created_at as despues_de_guardar
       from auditoria_solicitud a join solicitud s on s.id = a.solicitud_id order by a.id desc limit 2;"
}

F1() {
  echo "### F1 — Fallo de validación (422): no se guarda nada y no se emite el evento"
  local antes; antes=$(wc -l < "$LOG")
  echo "\$ curl -i -X POST $BASE/api/solicitudes -H 'X-Correlation-ID: cli-sol-0422' -d '{\"asunto\":\"\"}'"
  curl -s -i -X POST "$BASE/api/solicitudes" -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H 'X-Correlation-ID: cli-sol-0422' -d '{"asunto":""}' | rg '^(HTTP|X-Correlation|\{)'
  echo; echo
  echo "\$ rg -c cli-sol-0422 $LOG   # líneas nuevas en el log de eventos: $(( $(wc -l < "$LOG") - antes ))"
  rg -c cli-sol-0422 "$LOG" || echo 0
  sql "select count(*) as solicitudes_cli_sol_0422 from solicitud where correlation_id = 'cli-sol-0422';"
}

F2() {
  echo "### F2 — Base de datos no disponible (503): la solicitud no se guarda y el evento NO se emite"
  lsof -ti:8091 | xargs kill 2>/dev/null
  (DB_PORT=5999 php artisan serve --port=8091 > /dev/null 2>&1 &)
  sleep 1.5
  echo '# segunda instancia de la API apuntando a un puerto de PostgreSQL sin servicio (DB_PORT=5999)'
  crear cli-sol-0503 'Solicitud que no se puede guardar' http://127.0.0.1:8091
  seguir cli-sol-0503
  lsof -ti:8091 | xargs kill 2>/dev/null
  sql "select count(*) as auditorias_cli_sol_0503 from auditoria_solicitud where correlation_id = 'cli-sol-0503';"
}

if [ $# -gt 0 ]; then for c in "$@"; do "$c"; echo; done; else E; echo; P1; echo; P2; echo; V; echo; F1; echo; F2; fi
