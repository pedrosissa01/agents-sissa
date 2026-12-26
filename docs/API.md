# API REST

Base: mesma origem (`/api`). Respostas JSON no formato `{ "data": ... }`. Erros: `{ "message", "errors"? }`.
Autenticação de humanos: sessão Sanctum (obter `GET /sanctum/csrf-cookie` antes de requisições mutáveis e enviar `X-XSRF-TOKEN`).
Tipos TypeScript correspondentes: `packages/contracts/src/index.ts`.

## Autenticação

| Método | Rota | Descrição |
|---|---|---|
| POST | `/api/auth/login` | `{email, password, remember?}` → `User`. 422 credenciais inválidas; 429 após 5 falhas/min |
| POST | `/api/auth/logout` | 204 |
| GET | `/api/auth/me` | `User` com `current_organization {id,name,slug,role}` |

## Sistema

| Método | Rota | Descrição |
|---|---|---|
| GET | `/up` | Health check do framework (público) |
| GET | `/api/system/status` | `SystemStatus`: `status`, `services[]` (database, redis, queue, realtime, storage), `integrations[]` (claude_mcp, agent_runner, anthropic_api), `kill_switch.active` |
| GET | `/api/kill-switch` | Estado atual `{active, reason, changed_at, changed_by}` |
| PUT | `/api/kill-switch` | `{active: bool, reason?: string}` — somente owner/admin (403 caso contrário) |

## Atividades e notificações

| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/activity?limit=1..100` | Feed da organização atual (cursor pagination: `links.next`) |
| GET | `/api/notifications` | Últimas 30 + `meta.unread` |
| POST | `/api/notifications/read-all` | 204 |
| POST | `/api/notifications/{uuid}/read` | 204 (escopo: notificações do próprio usuário) |

## Agentes

| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/agents` | Agentes da organização atual |
| GET | `/api/agents/{uuid\|slug}` | Agente + `current_version` (prompt) |

## Conversas

| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/conversations` | Conversas em que o usuário participa (com `last_message`, `unread_count`) |
| POST | `/api/conversations/direct/{agent}` | Abre ou cria a conversa direta com o agente (idempotente) |
| POST | `/api/conversations/groups` | `{title, agent_ids[]}` — agentes da organização atual |
| GET/PATCH | `/api/conversations/{id}` | Detalhe / renomear (somente grupos) |
| POST | `/api/conversations/{id}/agents` | `{agent_ids[]}` adiciona agentes (somente grupos) |
| DELETE | `/api/conversations/{id}/agents/{agent}` | Remove agente (somente grupos) |
| POST | `/api/conversations/{id}/read` | Marca como lida |
| GET | `/api/conversations/{id}/messages?before={msgId}` | 50 mensagens em ordem cronológica + `meta.has_more` |
| POST | `/api/conversations/{id}/messages` | `{body, reply_to_id?}` → 201; menções `@nome` resolvidas no servidor; limite 60/min |

Não participantes recebem 403. Eventos: `message.created` e `conversation.updated` no canal `private-App.Models.User.{id}`.

## Tarefas

| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/tasks?project=&assignee=&status[]=&q=&top_level=` | Lista (até 500) |
| POST | `/api/tasks` | `{project_id, title, description?, status?, priority?, assignee_agent_id?, collaborator_ids?, parent_id?, acceptance_criteria?[{text,done}], due_at?, source_message_id?}` |
| GET/PATCH/DELETE | `/api/tasks/{uuid \| CAS-12}` | Detalhe (com subtarefas, dependências, comentários, histórico) / edição / exclusão (admin) |
| POST | `/api/tasks/{id}/comments` | `{body}` |
| POST/DELETE | `/api/tasks/{id}/dependencies[/{dep}]` | `{depends_on: "CAS-3"}`; ciclos → 422 |
| POST | `/api/tasks/{id}/artifacts` | multipart `file` |

## Aprovações e artefatos

| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/approvals?status=pending\|resolved` | + `meta.pending` |
| POST | `/api/approvals/{id}/resolve` | `{decision: approved\|rejected\|changes_requested, note?}` — owner/admin; nota obrigatória exceto ao aprovar |
| GET | `/api/artifacts?task=` | Artefatos (exceto anexos de conversa) |
| GET | `/api/artifacts/{id}/download` | Download (anexo de conversa: somente participantes) |
| POST | `/api/conversations/{id}/attachments` | multipart `file`, `body?` → mensagem com anexo |

## Orquestração, operação e conversas (Fases 6–7)

| Método | Rota | Descrição |
|---|---|---|
| GET/POST | `/api/commands` | Lista / novo pedido ao Atlas `{project_id, request, title?, max_parallel?}` → 201 |
| GET | `/api/commands/{id}` | Detalhe: etapas, dependências, aprovações, artefatos, atualizações, relatório |
| POST | `/api/commands/{id}/cancel` · `/notes` | Cancelar (solicitante/admin) · nota na linha do tempo |
| GET/POST/PUT/DELETE | `/api/workflows[/{id}]` | Workflows (escrita: admin; edição gera nova versão) |
| POST | `/api/workflows/{id}/run` | `{project_id, note?}` → comando com plano |
| GET | `/api/usage?days=7\|30\|90` | Utilização real + limites + itens indisponíveis |
| GET | `/api/activity?event=&actor_type=` · `/api/activity/export?days=` | Feed filtrado · CSV (admin) |
| PATCH | `/api/conversations/{id}/messages/{msg}` | Editar a própria mensagem |
| GET | `/api/conversations/{id}/search?q=` · `/export` | Busca no histórico · Markdown |
| GET/POST/PATCH/DELETE | `/api/memories[/{id}]` | Memórias (excluir: admin) |
| GET/POST/PATCH/DELETE | `/api/knowledge[/{id}]`, `/import`, `/{id}/versions`, `/{id}/versions/{v}/restore` | Base de conhecimento |

## Tokens MCP (owner/admin)

| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/mcp-tokens` | Tokens da organização (sem o valor) |
| POST | `/api/mcp-tokens` | `{name, agent_ids?: uuid[] \| null, expires_in_days?}` → 201 com `plain_text_token` (exibido uma vez) |
| DELETE | `/api/mcp-tokens/{id}` | Revoga |

API consumida pelo servidor MCP: ver `docs/MCP.md` (`/api/mcp/*`, somente tokens com ability `mcp`).

## Tempo real

| Item | Valor |
|---|---|
| WebSocket | `ws(s)://<origem>/app/<REVERB_APP_KEY>` (protocolo Pusher) |
| Autorização de canal | `POST /api/broadcasting/auth` (sessão + CSRF) |
| Canais | `private-organization.{organizationId}`, `private-App.Models.User.{id}` |
| Eventos (organização) | `activity.logged` → `{ activity }`, `agent.status.updated` → `{ agent_id, status }` |
| Eventos (usuário) | `message.created`, `message.updated` → `{ message }` (com `deliveries`), `conversation.updated` → `{ conversation_id }` |

Eventos futuros estão listados em `REALTIME_EVENTS` (`packages/contracts`).
