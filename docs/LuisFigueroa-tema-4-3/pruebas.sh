#!/usr/bin/env bash
# IS-803 · Tema 4.3 · Luis Figueroa: checks of the five-node laboratory.
# Run from infra/luisfigueroa after: docker compose --env-file .env.lab up -d
set -u
p() { printf '\n$ %s\n' "$*"; eval "$*"; }
p "docker exec lab-proxy nginx -t"
p "docker exec lab-proxy wget -qO- http://api:8000/api/health"
p "curl -si http://localhost:8080/api/health | head -1"
p "docker exec lab-cliente curl -sS -w ' -> %{http_code}\n' http://proxy:8080/api/health"
p "docker exec lab-cliente curl -sS -w ' -> %{http_code}\n' http://proxy:8080/archivos/guia-docente.txt"
p "docker exec lab-cliente curl -sS -m 3 http://db:5432"
p "docker exec lab-cliente curl -sS -m 3 http://172.30.20.40:5432"
p "nc -zv -w 2 127.0.0.1 5432"
p "docker exec lab-api php artisan migrate:status | head -4"
