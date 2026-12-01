# pedir <ruta> [correlation-id]: one line per request
pedir() {
  local -a h=()
  [ -n "${2:-}" ] && h=(-H "X-Correlation-ID: $2")
  local out=$(curl -s -m 8 -o /tmp/lab44.json -w '%{http_code} %{time_total}' "${h[@]}" "http://localhost:8080$1")
  local inst=$(jq -r '.instance // "-"' /tmp/lab44.json 2>/dev/null || echo "-")
  local extra=$(jq -c 'if has("ready") then {ready, checks} else empty end' /tmp/lab44.json 2>/dev/null)
  [ -z "$inst" ] && inst="-"
  printf '%s  %-26s HTTP %s  %6.3fs  instancia=%-6s %s\n' "$(date +%H:%M:%S)" "$1" ${out%% *} ${out##* } "$inst" "$extra"
}
