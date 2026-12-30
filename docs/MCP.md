# Servidor MCP

Implementado na **Fase 3** em `apps/mcp-server` (TypeScript, SDK oficial `@modelcontextprotocol/sdk` 1.32, transporte **Streamable HTTP**, sem estado).

## Conectar o Claude Code

1. Na interface: **Servidores MCP › Conectar Claude Code**. Escolha o escopo (todos os agentes ou alguns) e a validade. O token aparece **uma única vez**.
2. No terminal (escopo de usuário — disponível em qualquer diretório):

   ```bash
   claude mcp add --transport http --scope user sissa-agents http://localhost:8090/mcp \
     --header "Authorization: Bearer <TOKEN>"
   ```

   Alternativa versionável (`.mcp.json` de um projeto), sem expor o token:

   ```json
   {
     "mcpServers": {
       "sissa-agents": {
         "type": "http",
         "url": "http://localhost:8090/mcp",
         "headers": { "Authorization": "Bearer ${SISSA_MCP_TOKEN}" }
       }
     }
   }
   ```

3. No Claude Code (logado com sua conta Max): `/mcp__sissa-agents__atender_mensagens`.

Opcional — subagentes por agente (prompt versionado do banco):

```bash
docker compose exec api php artisan sissa:claude-agents   # gera storage/claude-agents/sissa-<slug>.md
cp storage/claude-agents/*.md ~/.claude/agents/
```

Com mais de uma organização, indique qual exportar com `--organization=<slug>`.

## Atendimento contínuo (plantão)

O `/loop` do Claude Code **executa skills**, mas prompts MCP chegam a ele apenas como texto ("[MCP prompts] … reach Claude as plain text instead of executing" — code.claude.com/docs/en/scheduled-tasks.md). Por isso o plantão é uma skill:

```bash
docker compose exec api php artisan sissa:claude-agents          # gera storage/claude-skills/sissa-plantao/SKILL.md
mkdir -p ~/.claude/skills && cp -r storage/claude-skills/sissa-plantao ~/.claude/skills/
```

Em `~/.claude/settings.json`, permita as ferramentas do servidor para o loop não parar pedindo confirmação:

```json
{ "permissions": { "allow": ["mcp__sissa-agents"] } }
```

No Claude Code: `/loop 1m /sissa-plantao`.

A skill chama `wait_for_messages` (long-poll de até ~40 s em `GET /api/mcp/inbox/wait`, abaixo do limite padrão de 60 s por requisição MCP HTTP): só usa o modelo de fato quando há mensagens; fila vazia → a rodada termina. Latência medida: ~1,5 s entre a mensagem chegar e a espera retornar. A sessão também mantém a presença "Conectado".

Limites (documentação oficial): o loop só dispara com o Claude Code aberto e ocioso; intervalo mínimo de 1 minuto; expira em 30 dias. Cada resposta consome o limite do plano Max. Respostas sem nenhuma sessão aberta exigiriam o Modo 3 (API paga).

## Como funciona

```text
Usuário (chat) ──mensagem──► Laravel cria message_deliveries (fila por agente)
                                   │
Claude Code ──MCP──► mcp-server ──Bearer──► /api/mcp/*  (token: org + escopo de agentes)
   list_pending_messages → claim_message ("digitando…") → get_agent_context → reply_to_message
                                   │
Laravel publica a resposta como o agente ──Reverb──► chat atualiza em tempo real (✓✓)
```

**Roteamento das entregas**
- Conversa direta → o agente da conversa.
- Grupo com `@menções` → os agentes mencionados.
- Grupo sem menção → **Atlas** (se participar); senão, todos os agentes do grupo.
- Resposta de agente mencionando outro agente do grupo → nova entrega (profundidade +1, **máx. 3** — prevenção de loops).
- Reivindicação sem resposta expira em **15 min** e volta à fila (job `SyncAgentPresence`, a cada minuto).

**Presença real:** a integração aparece como *Conectado* quando algum token MCP foi usado nos últimos 10 minutos; os agentes do escopo ficam *Disponíveis*. Sem uso, voltam a *Offline*. Nada é simulado.

## Ferramentas

| Ferramenta | Tipo | Endpoint |
|---|---|---|
| `whoami` | leitura | `GET /api/mcp/whoami` |
| `list_agents` | leitura | `GET /api/mcp/agents` |
| `get_agent_context` | leitura | `GET /api/mcp/agents/{slug}/context` |
| `update_agent_status` | escrita | `PUT /api/mcp/agents/{slug}/status` |
| `list_pending_messages` | leitura | `GET /api/mcp/inbox` |
| `claim_message` | escrita | `POST /api/mcp/deliveries/{id}/claim` |
| `reply_to_message` | escrita | `POST /api/mcp/deliveries/{id}/reply` |
| `dismiss_message` | escrita | `POST /api/mcp/deliveries/{id}/dismiss` |
| `get_conversation_history` | leitura | `GET /api/mcp/conversations/{id}/messages` |
| `send_agent_message` | escrita | `POST /api/mcp/conversations/{id}/messages` |
| `list_projects` | leitura | `GET /api/mcp/projects` |
| `get_project_context` | leitura | `GET /api/mcp/projects/{slug}/context?agent=` |
| `register_activity` | escrita | `POST /api/mcp/activity` |

**Tarefas, aprovações e artefatos (Fase 4):** `list_tasks`, `get_task`, `create_task`, `create_subtask`, `claim_task`, `update_task_status`, `add_task_comment`, `report_task_progress`, `complete_task` (→ revisão humana), `fail_task`, `request_approval`, `get_approval_status`, `confirm_approved_action` (valida payload exato, uso único), `upload_artifact`, `get_artifact`. O agente precisa estar vinculado ao projeto; mudar status exige ser responsável ou colaborador.

**Prompts:** `atender_mensagens`, `trabalhar_tarefas` e `agir_como`.
**Resources:** `sissa://agents/{slug}` (perfil + prompt vigente).

Ferramentas das próximas fases (tarefas, memória, conhecimento, aprovações, workflows, artefatos) serão adicionadas quando o domínio correspondente existir — não há ferramentas "vazias".

## Segurança

- O servidor MCP **não acessa o banco**: repassa o Bearer token à API Laravel, que concentra autenticação, Policies, isolamento e auditoria.
- Token Sanctum com ability `mcp`, `organization_id` e `agent_ids` (escopo). Armazenado como hash; exibido uma vez; revogável; expiração configurável.
- **Identidade nunca vem de argumentos:** `agent`/`delivery_id` são seletores validados contra o escopo do token (403/404 fora dele).
- Tokens MCP **não** acessam a API comum nem `/api/broadcasting/auth` (403); a sessão do navegador **não** acessa `/api/mcp` (403).
- **Cada token atende apenas as conversas do seu dono**: a sessão do Claude Code (assinatura) de um usuário nunca lê nem responde conversas de outras pessoas.
- O token só vale enquanto o dono for owner/admin da organização.
- Resposta e dispensa travam a entrega e revalidam o estado (sem respostas duplicadas em retry/concorrência); reivindicação válida de outra sessão bloqueia.
- Agente removido do grupo perde as pendências daquele grupo; agente **pausado** é controle humano (fora da fila; o MCP não pausa/retoma).
- Delegação: máx. 3 níveis e 3 agentes por resposta.
- Presença usa `mcp_seen_at`, gravado somente após todas as validações (requisições rejeitadas não contam).
- `get_project_context` exige que o agente esteja vinculado ao projeto.
- Kill switch ativo → toda escrita MCP retorna **423**; leituras continuam.
- Rate limit: 120 req/min por token. Corpo máximo 1 MB. Proteção contra DNS rebinding (`MCP_ALLOWED_HOSTS`).
- Toda resposta de agente gera `activity_logs` (`agent.replied`, `via: mcp`).

## Testes

- `apps/api/tests/Feature/Api/McpApiTest.php` — escopo, isolamento entre organizações, kill switch, fila, delegação, expiração.
- `apps/mcp-server/test/server.test.ts` — protocolo via cliente oficial em memória (ferramentas, validação, erros).
- `apps/web/e2e/mcp.spec.ts` — fluxo real no navegador: mensagem → *digitando…* → resposta em tempo real.
