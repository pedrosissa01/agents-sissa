#!/usr/bin/env bash
# Instalação da Sissa Agents. Pode ser executado novamente: não sobrescreve
# apps/api/.env nem chaves já geradas.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

fail() { echo "Erro: $*" >&2; exit 1; }

for cmd in docker pnpm openssl; do
  command -v "$cmd" >/dev/null 2>&1 || fail "'$cmd' não encontrado. Instale antes de continuar."
done
docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 não encontrado."
docker info >/dev/null 2>&1 || fail "O Docker não está em execução."

# Os containers rodam com o usuário do host.
export UID
GID="${GID:-$(id -g)}"
export GID

pnpm install

ENV_FILE=apps/api/.env
[ -f "$ENV_FILE" ] || cp apps/api/.env.example "$ENV_FILE"

docker compose build
docker compose run --rm --no-deps api composer install

grep -q '^APP_KEY=base64:' "$ENV_FILE" || docker compose run --rm --no-deps api php artisan key:generate

if grep -q '^REVERB_APP_SECRET=change-me' "$ENV_FILE"; then
  secret="$(openssl rand -hex 24)"
  sed -i.bak "s/^REVERB_APP_SECRET=.*/REVERB_APP_SECRET=${secret}/" "$ENV_FILE"
  rm -f "$ENV_FILE.bak"
fi

docker compose up -d
docker compose exec api php artisan migrate --seed

if [ -t 0 ]; then
  read -r -p "Criar o usuário proprietário agora? [S/n] " answer
  case "$answer" in
    [nN]*) ;;
    *) docker compose exec api php artisan sissa:create-owner ;;
  esac
else
  echo "Sem terminal interativo. Crie o usuário com: docker compose exec api php artisan sissa:create-owner"
fi

echo
echo "Pronto. Abra http://localhost:${APP_PORT:-8090} (ou a porta definida em APP_PORT)."
