#!/usr/bin/env bash
# IS-803 · Tema 4.1 · Luis Figueroa
# Builds the image, starts two containers on different host ports, stops one
# and checks which address keeps answering. Run from the project root.
set -u
IMG=is803-api:v1

[ -f .env.docker ] || { echo "Falta .env.docker: cp .env.docker.example .env.docker y complete APP_KEY"; exit 1; }

docker rm -f api-a api-b >/dev/null 2>&1

echo "### Construcción"
docker build -t "$IMG" . >/dev/null && docker image ls "$IMG"

echo "### Dos contenedores desde la misma imagen"
docker run -d --name api-a -p 8001:8000 --env-file .env.docker -e INSTANCE_ID=api-a "$IMG" >/dev/null
docker run -d --name api-b -p 8002:8000 --env-file .env.docker -e INSTANCE_ID=api-b "$IMG" >/dev/null
sleep 4

consultar() {
  for p in 8001 8002; do
    printf ':%s  ' "$p"
    curl -sS -m 3 -w '  -> HTTP %{http_code}\n' "http://localhost:$p/api/health" 2>&1
  done
}

echo "### Antes de detener"; consultar
docker stop api-a >/dev/null
echo "### Después de detener api-a"; consultar
docker start api-a >/dev/null; sleep 3
echo "### api-a arrancado de nuevo"; consultar

docker rm -f api-a api-b >/dev/null
