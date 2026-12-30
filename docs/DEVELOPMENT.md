# Desenvolvimento

## Pré-requisitos

- Docker + Docker Compose v2
- Node.js ≥ 22 e pnpm (versão em `package.json#packageManager`)
- **Não** é necessário PHP/Composer no host: tudo roda no container `api`.

## Primeira execução

O atalho é `./scripts/setup.sh`. Os passos manuais equivalentes:

```bash
pnpm install                                   # dependências JS (host)
cp apps/api/.env.example apps/api/.env
docker compose build                           # imagem PHP (UID/GID do host)
docker compose run --rm --no-deps api composer install
docker compose run --rm --no-deps api php artisan key:generate
# gere um segredo para o Reverb:
sed -i "s/^REVERB_APP_SECRET=.*/REVERB_APP_SECRET=$(openssl rand -hex 24)/" apps/api/.env
docker compose up -d
docker compose exec api php artisan migrate --seed
docker compose exec api php artisan sissa:create-owner   # interativo
```

Acesse **http://localhost:8090**.

> Se seu UID/GID não for 1000: `export UID GID=$(id -g)` antes do `docker compose`.

## Comandos úteis

| Tarefa | Comando |
|---|---|
| Logs | `docker compose logs -f api horizon reverb web` |
| Artisan | `docker compose exec api php artisan <cmd>` |
| Composer | `docker compose exec api composer <cmd>` |
| Testes backend | `docker compose exec api php artisan test` |
| Análise estática | `docker compose exec api vendor/bin/phpstan analyse --memory-limit=1G` |
| Formatação PHP | `docker compose exec api vendor/bin/pint` |
| Lint frontend | `pnpm --filter @sissa/web lint` |
| Typecheck frontend | `pnpm --filter @sissa/web typecheck` |
| Build frontend | `pnpm --filter @sissa/web build` |
| E2E | ver abaixo |

## Testes end-to-end (Playwright)

Rodam contra a stack em execução, numa **organização isolada** (ninguém real recebe notificações de teste). O WSL normalmente não possui as bibliotecas do Chromium; use a imagem oficial:

```bash
docker compose exec -T api php artisan sissa:e2e > /tmp/e2e.env      # cria org, usuário, projeto e token MCP
docker run --rm --network host -u $(id -u):$(id -g) -e HOME=/tmp \
  -v $PWD:/workspace -w /workspace/apps/web --env-file /tmp/e2e.env \
  mcr.microsoft.com/playwright:v1.65.1-noble node_modules/.bin/playwright test
docker compose exec -T api php artisan sissa:e2e --teardown          # remove tudo
```

A versão da imagem deve coincidir com `@playwright/test` em `apps/web/package.json`.

## Banco de testes

PHPUnit usa `sissa_agents_test` (criado em `infrastructure/postgres/init`). Se o volume do Postgres já existia antes desse script, crie manualmente:

```bash
docker compose exec postgres psql -U sissa -c "CREATE DATABASE sissa_agents_test"
```

## Portas (host, apenas 127.0.0.1)

| Serviço | Porta |
|---|---|
| Aplicação (Nginx) | 8090 (`APP_PORT`) |
| PostgreSQL | 54330 (`DB_FORWARD_PORT`) |
| Redis | 63790 (`REDIS_FORWARD_PORT`) |

## Fluxo de trabalho

1. Branch a partir de `main` (`feat/…`, `fix/…`).
2. Código + testes; rode a checklist de qualidade (skill `/phase-check` do Claude Code).
3. Atualize a documentação afetada (`docs/`).
4. Commits pequenos e descritivos (Conventional Commits).
