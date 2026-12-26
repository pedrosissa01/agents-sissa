# Banco de dados

PostgreSQL 17 com extensões `vector` (pgvector) e `pg_trgm` habilitadas em `infrastructure/postgres/init`.
Convenções: PK `uuid` (v7), FKs com `constrained()`, `jsonb` para estruturas flexíveis, `CHECK` para enums críticos, `timestamps` UTC.

## Implementado (Fase 1)

| Tabela | Finalidade | Notas |
|---|---|---|
| `users` | Usuários humanos | `current_organization_id` → organizations (`nullOnDelete`) |
| `organizations` | Empresas / tenants | `slug` único, `settings jsonb` |
| `organization_members` | Associação usuário × organização | `role` ∈ owner/admin/member (CHECK), único (org, user) |
| `activity_logs` | Auditoria append-only + feed | `actor_type` ∈ user/agent/system (CHECK); `subject` morph UUID; índices (org, created_at), (actor), (event) |
| `settings` | Chave/valor por organização | único (org, key); usado pelo kill switch |
| `notifications` | Notificações (Laravel) | `notifiable` morph UUID |
| `personal_access_tokens` | Tokens Sanctum (Fase 3+) | `id bigint` (formato do token), `tokenable` UUID |
| `sessions`, `cache`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens` | Infra Laravel | Sessão/cache/filas efetivos ficam no Redis |

## Implementado (Fase 2 — parcial)

| Tabela | Notas |
|---|---|
| `agents` | único (org, slug); `status` CHECK (9 estados); `autonomy_level` 0–3; soft delete; `current_version_id` → agent_versions |
| `agent_versions` | imutável; único (agent_id, version) |
| `conversations` | `type` ∈ direct/group; `direct_key` único por org garante 1 conversa direta por (usuário, agente); `last_message_id`/`last_message_at` desnormalizados para a lista |
| `conversation_participants` | polimórfico user/agent; `last_read_at` para não lidas; único (conversa, tipo, id) |
| `messages` | `sender_type` ∈ user/agent/system; `reply_to_id` autorreferente; `metadata.mentions` |

## Implementado (Fase 3)

| Tabela | Notas |
|---|---|
| `personal_access_tokens` (+colunas) | `organization_id`, `agent_ids jsonb` (null = todos) |
| `message_deliveries` | fila por (mensagem, agente) — único; `status` ∈ pending/claimed/replied/dismissed; `depth` (delegação); `claimed_at`, `claimed_by_token_id`, `reply_message_id` |
| `projects`, `project_agents` | (Fase 2) projetos e vínculo com agentes; `repositories` em jsonb em vez de `project_repositories` (lista pequena, sem consultas relacionais) |

## Implementado (Fase 4)

| Tabela | Notas |
|---|---|
| `projects` (+`key`, `task_counter`) | chave curta única por organização; contador travado (`lockForUpdate`) para numeração |
| `tasks` | único (project_id, number); CHECKs de status/prioridade/progresso; `parent_id` autorreferente; `source_message_id` |
| `task_collaborators`, `task_dependencies` | dependência sem auto-referência (CHECK) e sem ciclos (BFS no serviço) |
| `task_comments` | `kind` ∈ comment/progress/result/system |
| `task_events` | histórico append-only (campo, de, para, ator) |
| `approvals` | `action_hash` (sha256 canônico), status CHECK, `expires_at`, `consumed_at` |
| `artifacts` | metadados; binário no disco `artifacts`/`artifacts_s3`; `sha256` |

## Implementado (Fase 5)

| Tabela | Notas |
|---|---|
| `memories` | `scope` CHECK + coerência com FKs; `search tsvector` gerado (português) + GIN; `embedding vector(1536)` opcional |
| `knowledge_documents` | `folder` normalizado, `kind` CHECK, `version`, `search` ponderado (título A, conteúdo B), soft delete |
| `knowledge_versions` | imutável, único (document_id, version) |

## Implementado (Fase 6)

| Tabela | Notas |
|---|---|
| `workflows` | `steps jsonb`, `max_parallel`, `version`, `is_system`, soft delete |
| `commands` | pedido/execução; `status` CHECK; `workflow_version`; `plan_summary`, `report` |
| `command_updates` | linha do tempo do comando (append-only) |
| `tasks` (+colunas) | `command_id`, `step_key`, `kind` ∈ work/checkpoint (CHECK), `timeout_minutes`, `attempts`, `max_attempts` |

`workflow_steps`, `workflow_executions` e `workflow_step_executions` da lista original foram substituídas por `workflows.steps` + `commands` + `tasks` (ver docs/WORKFLOWS.md).

## Modelagem planejada (validada)

Avaliação da lista original — mantidas, fundidas ou adiadas:

| Original | Decisão | Motivo |
|---|---|---|
| organizations, organization_members | ✅ Fase 1 | Base do isolamento |
| agents, agent_versions | ✅ Fase 2 | `agent_versions` guarda snapshot imutável de prompt+config; `agents.current_version_id` |
| agent_skills | ✅ Fase 2 | N:N com catálogo `skills` (tabela nova) |
| agent_permissions | 🔀 **Fundida** em `permission_grants` | Uma tabela polimórfica (agente/runner/token × recurso × ação) evita 3 tabelas quase iguais (agent_permissions, mcp_tool_permissions, project access) |
| agent_memories, project_memories | 🔀 **Fundidas** em `memories` | Mesma estrutura; `scope` ∈ agent/project/organization/execution/conversation + FKs opcionais. Facilita busca única e pgvector |
| projects, project_members, project_agents, project_repositories | ✅ Fase 2 | `project_repositories` separado (N repositórios por projeto) |
| conversations, conversation_participants, messages, message_attachments | ✅ Fase 4 | Participantes polimórficos (user/agent) |
| tasks, task_dependencies, task_assignments, task_comments, task_executions | ✅ Fase 4 | `task_assignments` com papel (responsável/colaborador); `task_executions` registra cada tentativa |
| workflows, workflow_steps, workflow_executions, workflow_step_executions | ✅ Fase 6 | Definição versionada em `workflow_steps`; execuções imutáveis |
| mcp_servers, mcp_tools | ✅ Fase 3 | Credenciais em coluna `encrypted:array`, nunca serializadas |
| mcp_tool_permissions | 🔀 Fundida em `permission_grants` | Ver acima |
| tool_executions | ✅ Fase 3 | Entrada/saída resumidas e sanitizadas; vínculo com task_execution |
| knowledge_documents, knowledge_versions | ✅ Fase 5 | Conteúdo versionado; `embedding vector` opcional |
| artifacts | ✅ Fase 4 | Metadados no PG, binário no storage (local/S3) |
| approvals | ✅ Fase 4 | Vinculada à operação por `action_hash` (hash do payload exato) + expiração |
| runners, runner_heartbeats | ✅ Fase 4 | Heartbeats com retenção curta (poda via scheduler) |
| ai_providers | ⏸ **Adiada** | Provedores são configuração (env/config); tabela só quando houver múltiplas contas configuráveis via UI |
| ai_sessions, ai_usage | ✅ Fase 4/7 | `ai_usage` registra apenas dados oficialmente retornados (tokens, custo estimado, duração) |
| activity_logs, notifications, settings | ✅ Fase 1 | — |

### Entidades planejadas (esboço)

```text
agents(id, organization_id, slug, name, role_title, avatar_path, description, personality,
       specialties jsonb, preferred_model, provider, autonomy_level, max_concurrency,
       status, current_version_id, last_activity_at, is_system bool, timestamps, soft deletes)
  unique(organization_id, slug)
agent_versions(id, agent_id, version int, system_prompt, instructions, settings jsonb,
       created_by, created_at)  unique(agent_id, version)
projects(id, organization_id, slug, name, logo_path, description, status, stack jsonb,
       instructions text, workspace_path, settings jsonb, timestamps)
permission_grants(id, organization_id, grantee_type, grantee_id, resource_type, resource_id null,
       ability, constraints jsonb, granted_by, expires_at, timestamps)
memories(id, organization_id, scope, agent_id null, project_id null, source, category,
       tags text[], content, importance smallint, embedding vector null, created_by_type,
       created_by_id, timestamps)   índice GIN trigram em content; ivfflat/hnsw em embedding
tasks(id, organization_id, project_id, number int, title, description, status, priority,
       due_at, acceptance_criteria jsonb, parent_id null, owner_agent_id null,
       started_at, completed_at, timestamps) unique(project_id, number)  → identificador "CSH-42"
approvals(id, organization_id, requested_by_type/id, project_id, action, justification,
       affected_resources jsonb, risks jsonb, payload jsonb, action_hash, status,
       expires_at, resolved_by, resolved_at, resolution_note, timestamps)
```

Os detalhes finais de cada tabela serão registrados aqui ao implementar a fase correspondente.
