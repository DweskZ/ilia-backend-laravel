#!/usr/bin/env bash
# IS-803 · Tema 3.3 · Luis Figueroa — Orquestación y composición de capacidades.
#
# Requisitos: orquestador en :8080 (php artisan serve --port=8080).
# Los servicios de prueba (:8081 usuarios, :8082 estados) los levanta/detiene este script.
# Uso:  ./pruebas.sh            # S, P1..P5 y L
#       ./pruebas.sh P3         # un solo caso
cd "$(dirname "$0")/../.." || exit 1
BASE="${BASE:-http://127.0.0.1:8080}"
LOG=storage/logs/luisfigueroa-orquestacion.log
SLOG="${TMPDIR:-/tmp}/luisfigueroa-servicios"
mkdir -p "$SLOG"

levantar() { # $1 nombre  $2 puerto  $3 FALLO opcional
  detener "$2"
  (FALLO="$3" php -S "127.0.0.1:$2" servicios/LuisFigueroa/index.php > "$SLOG/$1.log" 2>&1 &)
  sleep 0.6
}
detener() { lsof -ti:"$1" | xargs kill 2>/dev/null; sleep 0.3; }
normal() { levantar usuarios 8081; levantar estados 8082; }
pedir() { # $1 correlation id opcional
  if [ -n "$1" ]; then
    echo "\$ curl -i $BASE/api/resumen-solicitud/101 -H 'X-Correlation-ID: $1'"
    curl -s -i -w '\n(tiempo total: %{time_total}s)\n' -H "X-Correlation-ID: $1" "$BASE/api/resumen-solicitud/101"
  else
    echo "\$ curl -i $BASE/api/resumen-solicitud/101"
    curl -s -i -w '\n(tiempo total: %{time_total}s)\n' "$BASE/api/resumen-solicitud/101"
  fi | rg -v '^(Date|Host|Connection|X-Powered|Access-Control|Cache-Control|X-Content|Content-Type)'
}
servicio_log() { # $1 nombre
  echo "--- registro del servicio de $1 ---"
  rg -o 'GET .*' "$SLOG/$1.log" | tail -n 2
}
log_orq() { # $1 líneas
  echo "\$ tail -n ${1:-2} $LOG"
  tail -n "${1:-2}" "$LOG" | cut -c1-260
}

S() {
  echo "### S — Servicios de prueba independientes (:8081 usuarios, :8082 estados)"
  normal
  echo '$ curl -s http://127.0.0.1:8081/usuarios/7'; curl -s http://127.0.0.1:8081/usuarios/7; echo
  echo '$ curl -s http://127.0.0.1:8082/estados/101'; curl -s http://127.0.0.1:8082/estados/101; echo
}

P1() {
  echo "### P1 — Flujo normal: el cliente envía X-Correlation-ID y se propaga a ambos servicios"
  normal
  pedir cli-demo-0001; echo
  servicio_log usuarios; servicio_log estados; echo
  log_orq 3
}

P2() {
  echo "### P2 — Sin X-Correlation-ID: el orquestador genera uno (UUID)"
  normal
  pedir; echo
  servicio_log estados
}

P3() {
  echo "### P3 — Servicio de estados detenido (no responde) → 502 controlado"
  normal; detener 8082
  echo "(proceso del servicio de estados detenido: nada escucha en :8082)"
  pedir cli-demo-0003; echo
  log_orq 1
  normal
}

P4() {
  echo "### P4 — Servicio de estados lento (5 s) → se corta a los 3 s con 502"
  levantar usuarios 8081; levantar estados 8082 lento
  echo "(servicio de estados levantado con FALLO=lento: responde a los 5 s)"
  pedir cli-demo-0004; echo
  log_orq 1
  normal
}

P5() {
  echo "### P5 — Servicio de usuarios responde 500 → 502 controlado (sin trazas)"
  levantar usuarios 8081 error; levantar estados 8082
  echo "(servicio de usuarios levantado con FALLO=error: responde 500)"
  pedir cli-demo-0005; echo
  log_orq 1
  normal
}

L() {
  echo "### L — Registro del orquestador: flujo normal vs. fallos (mismo correlation_id que el cliente)"
  echo "\$ rg 'cli-demo-000[1-5]' $LOG"
  rg 'cli-demo-000[1-5]' "$LOG" | sd '^\[[0-9-]+ ([0-9:]+)\] local\.' '$1 ' | cut -c1-200
}

COL=docs/LuisFigueroa-tema-3-3/postman_collection.json
PMa() {
  echo "### PM-a — Colección de Postman (newman, CLI oficial de Postman): flujo normal"
  normal
  npx -y newman@6.2.1 run "$COL" --folder "Servicio usuarios · GET /usuarios/7" --folder "Servicio estados · GET /estados/101" \
    --folder "Orquestador · flujo normal (propaga X-Correlation-ID)" --folder "Orquestador · sin cabecera (genera X-Correlation-ID)"
}
PMb() {
  echo "### PM-b — Colección de Postman (newman): un servicio no responde"
  normal; detener 8082; echo "(servicio de estados detenido)"
  npx -y newman@6.2.1 run "$COL" --folder "Orquestador · un servicio no responde (detener :8082 antes)"
  normal
}
PM() { PMa; PMb; }

if [ $# -eq 0 ]; then S; echo; P1; echo; P2; echo; P3; echo; P4; echo; P5; echo; L; else for c in "$@"; do "$c"; echo; done; fi
