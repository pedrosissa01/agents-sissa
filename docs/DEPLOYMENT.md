# Deploy

## Arquitetura de produção

`docker-compose.prod.yml` — imagens imutáveis (código embutido, sem bind mounts):

| Serviço | Imagem | Função |
|---|---|---|
| `migrate` | `sissa-agents-api` (target `production`) | Executa uma vez: migrations, seeders idempotentes, caches de config/rotas/eventos |
| `api` | `sissa-agents-api` | php-fpm (opcache sem revalidação) |
| `horizon` | `sissa-agents-api` | Filas (broadcasts, notificações) |
| `scheduler` | `sissa-agents-api` | Presença MCP, timeouts, expiração de aprovações, heartbeat, retenção |
| `reverb` | `sissa-agents-api` | WebSocket |
| `web` | `sissa-agents-web` | Nuxt (SPA servida pelo Nitro), usuário `node` |
| `mcp` | `sissa-agents-mcp` | Servidor MCP (Streamable HTTP), usuário `node` |
| `nginx` | `nginx-unprivileged` | Entrada única em `127.0.0.1:${APP_PORT}` |
| `postgres`, `redis` | oficiais | Dados (volumes nomeados) |
| `backup` | `pgvector` | `pg_dump` diário comprimido + retenção (`BACKUP_RETENTION_DAYS`) |

TLS é terminado no proxy de borda (Caddy, Traefik ou Cloudflare Tunnel) apontando para `127.0.0.1:${APP_PORT}`. O Nginx interno já envia HSTS e encaminha `X-Forwarded-Proto: https`.

## Passo a passo

```bash
# 1. Segredos (nunca versionados)
cp apps/api/.env.example apps/api/.env.production
#   APP_ENV=production, APP_DEBUG=false, APP_URL=https://<domínio>, FRONTEND_URL igual
#   APP_KEY=$(docker run --rm sissa-agents-api php artisan key:generate --show)
#   DB_PASSWORD forte, REVERB_APP_SECRET=$(openssl rand -hex 32), REVERB_APP_KEY aleatório
#   SESSION_SECURE_COOKIE=true, SANCTUM_STATEFUL_DOMAINS=<domínio>
#   LOG_LEVEL=info
cat > .env.production <<ENV
APP_PORT=8090
PUBLIC_HOST=<domínio>
DB_PASSWORD=<mesmo do .env.production da API>
REVERB_APP_KEY=<mesmo REVERB_APP_KEY>
IMAGE_TAG=$(git rev-parse --short HEAD)
ENV

# 2. Build e subida
docker compose -f docker-compose.prod.yml --env-file .env.production build
docker compose -f docker-compose.prod.yml --env-file .env.production up -d

# 3. Primeiro usuário
docker compose -f docker-compose.prod.yml --env-file .env.production run --rm api php artisan sissa:create-owner
```

Atualização: `git pull`, novo `IMAGE_TAG`, `build`, `up -d` (o `migrate` roda antes de `api`, `horizon` e `scheduler`).

## Backup e restauração

- Arquivos: volume `backups` (dev: `storage/backups/`), nome `sissa_agents-<UTC>.sql.gz`, gravação atômica (arquivo `.part` renomeado).
- Saúde: `/api/system/status` → serviço **Backup do banco** fica *degradado* sem backup nas últimas 26 h.
- Restauração (testada em 2026-12-02 em banco temporário):

```bash
gunzip -c sissa_agents-<data>.sql.gz | docker compose exec -T postgres psql -U sissa -d sissa_agents
```

- Artefatos (volume `artifacts`) devem entrar no backup do host/volume ou usar `ARTIFACTS_DISK=artifacts_s3` (bucket com versionamento).

## Monitoramento

`GET /api/system/status` (autenticado) verifica em tempo real: PostgreSQL, Redis, Horizon (+ fila e falhas em 24 h), **Agendador** (heartbeat a cada minuto; degradado após 3 min), Reverb, armazenamento e backup. Logs JSON em stderr em todos os serviços PHP; `docker compose logs -f`.

## Checklist de produção

- [x] Imagens multi-stage sem root (`app`, `node`); sem Docker socket.
- [x] Migrations automáticas no `migrate`; caches de config/rotas/eventos.
- [x] Backups diários com retenção e restauração verificada.
- [x] Healthchecks em todos os serviços de aplicação.
- [ ] Proxy TLS de borda configurado (fora deste repositório).
- [ ] Gate do Horizon (`viewHorizon`) com e-mails autorizados se o painel for exposto (não é roteado pelo Nginx).
- [ ] Backup externo (off-site) dos volumes `backups` e `artifacts`.
