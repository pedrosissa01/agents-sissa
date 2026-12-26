# Arquitetura

## Visão geral

```text
                     Navegador (Nuxt SPA)
                             │  http://localhost:8090  (mesma origem)
                     ┌───────▼────────┐
                     │     Nginx      │  headers de segurança, roteamento
                     └─┬──────┬─────┬─┘
        /api /sanctum /up     /app (WS)     / (demais)
                       │      │             │
              ┌────────▼──┐ ┌─▼────────┐ ┌──▼──────────┐
              │ php-fpm   │ │ Reverb   │ │ Nuxt (dev)  │
              │ Laravel   │ │ WebSocket│ │ Nitro (prod)│
              └──┬─────┬──┘ └────▲─────┘ └─────────────┘
                 │     │ broadcast│
           ┌─────▼┐  ┌─▼─────────┴─┐      ┌────────────┐
           │ PG17 │  │   Redis     │◄─────┤  Horizon   │ filas / eventos
           │pgvec.│  │ sessão/cache│      │  Scheduler │
           └──────┘  └─────────────┘      └────────────┘

  Fase 3+: apps/mcp-server (TypeScript, SDK oficial MCP, Streamable HTTP) ──► API Laravel
  Fase 4+: apps/agent-runner (máquina do proprietário, opt-in) ──► API Laravel
```

## Monorepo

```text
apps/
  api/            Laravel 13 (PHP 8.5) — API REST, auth, domínio, filas, broadcasting
  web/            Nuxt 4 + Nuxt UI 4 (SPA) — interface
  mcp-server/     (Fase 3) servidor MCP próprio em TypeScript
  agent-runner/   (Fase 4) runner local opcional
packages/
  contracts/      tipos TS compartilhados (espelham API Resources)
  (agents, skills, tools, prompts, shared — criados quando houver conteúdo real)
infrastructure/   docker (imagem PHP), nginx, postgres (init), redis
storage/          workspaces/, artifacts/, knowledge/ (volumes persistentes)
.claude/          configuração do Claude Code para desenvolver este repositório
docs/             documentação
```

Ferramentas: **pnpm workspaces** para JS/TS; **Composer** dentro de container para PHP (o host não precisa de PHP).

## Decisões arquiteturais (ADRs)

### ADR-001 — Mesma origem via Nginx
Frontend, API e WebSocket são servidos pela mesma origem. Permite autenticação SPA por cookie (Sanctum) com proteção CSRF, sem CORS nem tokens no `localStorage`.

### ADR-002 — Sessão (cookie) para humanos; tokens com escopo para máquinas
Humanos: sessão Sanctum (cookie `HttpOnly`, criptografada, Redis). Servidor MCP e runners (Fases 3–4): tokens Sanctum com *abilities* mínimas, revogáveis, vinculados a uma identidade (agente/runner) validada no backend — nunca confiando em IDs enviados como argumento.

### ADR-003 — Multi-tenant por organização desde a Fase 1
Toda entidade de domínio terá `organization_id`. O middleware `ResolveCurrentOrganization` valida a associação do usuário a cada requisição e expõe `CurrentOrganization`; resolver esse contexto fora do middleware lança exceção (falha fechada). Projetos adicionam uma segunda camada de isolamento (Fase 2).

### ADR-004 — Nuxt em modo SPA (`ssr: false`)
Aplicação privada atrás de login, sem necessidade de SEO. SSR exigiria repasse de cookies no servidor Nitro e duplicaria a superfície de autenticação. Em produção, o Nitro serve o shell da SPA (ou Nginx serve os estáticos de `nuxt generate`).

### ADR-005 — UUID v7 como chave primária
`HasUuids` do Laravel 13 gera UUIDs ordenáveis no tempo (bons para índices B-tree). Exceção: `personal_access_tokens` mantém `bigint` (formato de token do Sanctum), com `tokenable` em UUID.

### ADR-006 — Auditoria append-only com broadcast
`ActivityLogger` é o ponto único de registro. Cada registro gera o evento `activity.logged` (fila → Reverb) no canal privado `organization.{id}`. O feed da interface recarrega do backend ao reconectar (eventos perdidos não são reenviados pelo Reverb).

### ADR-007 — Status real, nunca simulado
`/api/system/status` executa verificações reais (SQL, PING no Redis, supervisores do Horizon, conexão TCP com o Reverb, escrita no storage). Integrações não implementadas retornam `not_configured` com a fase prevista. Testes garantem que nenhuma integração é reportada como `connected` sem implementação.

### ADR-008 — Containers sem root e sem Docker socket
Todos os processos de aplicação rodam com UID/GID do usuário do host (`app`), `no-new-privileges`, e nenhum serviço monta `/var/run/docker.sock`. Postgres e Redis escutam somente em `127.0.0.1`.

### ADR-009 — Sem `env_file` nos containers PHP
O Laravel lê `apps/api/.env` do volume. Injetar variáveis reais no ambiente impediria o PHPUnit de sobrepor `APP_ENV`/`DB_DATABASE` (descoberto na Fase 1: os testes rodaram contra o banco de desenvolvimento). Testes usam o banco isolado `sissa_agents_test`.

### ADR-010 — TypeScript 5.x no frontend
TypeScript 7 (nativo) ainda não é compatível com `vue-tsc`. Fixado `typescript@^5` em `apps/web`. Reavaliar quando o `vue-tsc` suportar TS 7.

## Fluxos principais

**Login:** `GET /sanctum/csrf-cookie` → `POST /api/auth/login` (rate limit 5/min por e-mail+IP e 20/min por IP; auditoria de sucesso/falha sem gravar o e-mail em claro) → sessão regenerada.

**Tempo real:** Echo (pusher-js) conecta a `ws://<origem>/app/<key>`; autorização de canal em `POST /api/broadcasting/auth` (sessão + CSRF); callbacks em `routes/channels.php` validam associação real.

**Kill switch:** `settings(key=kill_switch)` por organização; só owner/admin alteram (Policy); exposto em `/api/system/status`. A partir da Fase 4, todo executor/runner verifica antes de iniciar e via heartbeat.
