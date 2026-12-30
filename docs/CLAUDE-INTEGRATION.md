# Integração com Claude (Claude Code, Claude Max e API)

> Pesquisa realizada em **2026-12-02** na documentação oficial da Anthropic. Termos e
> capacidades mudam: **revalide este documento antes de cada fase que dependa dele**
> (Fases 3, 4 e 6). Citações literais estão entre aspas.

## 1. Resumo executivo

| Modo | Descrição | Consome | Situação nos termos | Decisão |
|---|---|---|---|---|
| **1 — Claude Code + MCP** | O Claude Code (CLI oficial, logado pelo próprio usuário) atua como **cliente MCP** do servidor MCP da Sissa Agents. | Assinatura Max do usuário | Uso comum do Claude Code; nenhuma restrição documentada | **Prioritário.** Fase 3. |
| **2 — Runner local** | Processo na máquina do proprietário que invoca `claude -p` (headless) com o login do próprio proprietário. | Assinatura Max do usuário | **Zona cinzenta** (ver §3). Defensável para uso pessoal, local e de baixo volume; não explicitamente autorizado para loops não supervisionados. | **Fase 4, desligado por padrão**, opt-in explícito do proprietário, com salvaguardas. Requer confirmação do proprietário antes da implementação. |
| **3 — API oficial** | Chamadas à API da Anthropic com `ANTHROPIC_API_KEY` (cobrança separada). | Créditos de API | Explicitamente endossado para produtos/serviços | **Fase 4**, via camada de provedores. Nunca usado como fallback automático. |

Além dos modos com Claude, há o executor opcional de **IA local** (`apps/agent-runner`), que não usa
serviços da Anthropic: ver [IA-LOCAL](IA-LOCAL.md).

**Regras invioláveis implementadas/planejadas:**

1. Nunca extrair, armazenar, transmitir ou intermediar tokens OAuth/sessão do claude.ai.
2. Nunca usar endpoints privados ou engenharia reversa.
3. Nunca alternar automaticamente para um provedor pago (Modo 3) sem autorização explícita registrada como aprovação.
4. Nunca exibir percentuais de consumo da assinatura Max que não sejam fornecidos por meio oficial — exibir **"indisponível"**.
5. O backend Laravel (servidor) **nunca** executa o Claude Code com credenciais de assinatura. Execução com assinatura só ocorre na máquina do proprietário (Modo 1 ou Modo 2).

## 2. Fatos verificados

### 2.1 Claude Code com plano Max

- Login com a conta claude.ai é suportado para Pro/Max: "log in with your claude.ai account."
  — https://code.claude.com/docs/en/authentication.md
- Limites: Pro e Max têm "a five-hour session limit and a weekly limit", compartilhados entre Claude e Claude Code.
  — https://support.claude.com/en/articles/11145838-using-claude-code-with-your-pro-max-plan
- O OAuth "is intended exclusively for purchasers of Claude Free, Pro, Max, Ultra, Team, and Enterprise subscription plans and is designed to support ordinary use of Claude Code and other native Anthropic applications." e "Advertised usage limits for Pro, Max, and Ultra plans assume ordinary, individual usage of Claude Code and the Agent SDK."
  — https://code.claude.com/docs/en/legal-and-compliance.md
- Automação consome o mesmo limite: "A single burst of heavy activity, such as a large workflow fanout, can exhaust the weekly allowance."
  — https://code.claude.com/docs/en/errors.md
- **Atenção:** se `ANTHROPIC_API_KEY` estiver definida no ambiente, o Claude Code passa a usá-la (cobrança de API) em vez da assinatura. O runner (Modo 2) deve **remover** essa variável do ambiente do processo filho.

### 2.2 Restrições relevantes

- Consumer Terms: é proibido acessar os serviços "through automated or non-human means, whether through a bot, script, or otherwise", **"Except when you are accessing our Services via an Anthropic API Key or where we otherwise explicitly permit it"**. Também é proibido compartilhar credenciais da conta.
  — https://www.anthropic.com/legal/consumer-terms
- Agent SDK: "Unless previously approved, Anthropic does not allow third party developers to offer claude.ai login or rate limits for their products, including agents built on the Claude Agent SDK. Use the API key authentication methods [...]"
  — https://code.claude.com/docs/en/agent-sdk/overview.md
- Desenvolvedores "may not collect, store, or intermediate Claude.ai credentials or session tokens"; porém nada impede "an end user from signing in to the unmodified Claude Code binary with their own Claude subscription."
  — https://code.claude.com/docs/en/legal-and-compliance.md

### 2.3 `claude setup-token`

- "For CI pipelines, scripts, or other environments where interactive browser login isn't available, generate a one-year OAuth token with `claude setup-token`." Requer plano pago; não funciona no modo `--bare`.
  — https://code.claude.com/docs/en/authentication.md
- **Decisão:** a Sissa Agents **não** coleta nem armazena esse token. Se o proprietário optar por usá-lo no runner, ele permanece no ambiente local da máquina do proprietário (variável de ambiente do runner), nunca no banco ou no servidor.

### 2.4 MCP no Claude Code

- Adição de servidor remoto: `claude mcp add --transport http <nome> <url> --header "Authorization: Bearer <token>"`.
- Escopos: `local` (padrão, `~/.claude.json`), `project` (`.mcp.json` versionado), `user`.
- `.mcp.json` suporta expansão `${VAR}` / `${VAR:-padrão}` em `url` e `headers` — o token fica fora do repositório.
- "HTTP servers are the recommended option for connecting to remote MCP servers." / SSE está **deprecated**.
  — https://code.claude.com/docs/en/mcp.md
- Versão corrente do protocolo: **2026-07-28** — https://modelcontextprotocol.io/docs/learn/versioning.md
- SDK oficial TypeScript: `@modelcontextprotocol/sdk` (npm `latest` = 1.32.2 em 2026-12-02). A documentação do Claude Code menciona "MCP TypeScript SDK 2.0" para a revisão 2026-07-28, mas nenhuma 2.x estava publicada no npm na data da pesquisa. **Revalidar no início da Fase 3.**

### 2.5 Subagents e Skills

- Subagents: `.claude/agents/<nome>.md`, frontmatter com `name` e `description` obrigatórios; opcionais `tools`, `disallowedTools`, `model`, `permissionMode`, `maxTurns`, `skills`, `mcpServers`, `hooks`, `memory`, `isolation`, `effort`, `color`, entre outros. — https://code.claude.com/docs/en/sub-agents.md
- Skills: `.claude/skills/<nome>/SKILL.md`; `description` recomendado; `allowed-tools`, `disable-model-invocation`, `context`, `paths` etc. — https://code.claude.com/docs/en/skills.md
- **Plano (Fase 3):** gerar `.claude/agents/*.md` a partir dos agentes cadastrados no banco (fonte da verdade = banco), com ferramentas MCP restritas às permissões de cada agente.

### 2.6 Permissões e segurança no Claude Code

- Avaliação de regras: "deny, then ask, then allow". — https://code.claude.com/docs/en/permissions.md
- `--dangerously-skip-permissions` = `bypassPermissions`, indicado apenas para "Isolated containers and VMs only"; recusado como root. **Proibido neste projeto.**
- Para execução não interativa: `--permission-mode dontAsk` + allowlist explícita (`--allowedTools`), ou `--permission-prompts none` (v2.1.259+).
- Sandbox de shell: desligado por padrão; habilitar com `"sandbox": {"enabled": true}` (Linux/macOS/WSL2). Cobre apenas comandos de shell; leituras de arquivos continuam amplas — por isso o runner usará workspaces isolados e usuário sem privilégios.
  — https://code.claude.com/docs/en/permission-modes.md · https://code.claude.com/docs/en/sandboxing.md

### 2.7 Dados de utilização disponíveis

- `--output-format json`/`stream-json` retorna `total_cost_usd` ("client-side estimates"), `usage`, `modelUsage`, `duration_ms`, `num_turns`, `session_id`, `is_error`, subtipos de erro (`error_max_turns`, `error_max_budget_usd`...).
  — https://code.claude.com/docs/en/headless.md · https://code.claude.com/docs/en/agent-sdk/typescript.md
- Eventos de rate limit (`SDKRateLimitEvent`: `status` allowed/allowed_warning/rejected, `resetsAt`, `utilization`) existem no SDK; **não verificado** se o CLI em `stream-json` emite exatamente esses tipos — validar na Fase 4.
- **Não existe API oficial documentada de "cota restante" do plano Max.** `/usage` é interativo. → A tela de Utilização exibirá "indisponível" para cota restante da assinatura.
- `total_cost_usd` em execuções com assinatura é uma **estimativa equivalente em API**, não uma cobrança — a interface deve rotulá-lo assim.

## 3. Análise do Modo 2 (runner local)

**Argumentos a favor:** o binário oficial e não modificado é executado pelo próprio assinante, na própria máquina, com o próprio login; a documentação oficial descreve uso headless/scripted e `setup-token` "for [...] scripts".

**Riscos:** a cláusula de automação dos Consumer Terms; "ordinary, individual usage"; fan-out de workflows pode esgotar o limite semanal; nenhuma página autoriza explicitamente execução não supervisionada contínua.

**Salvaguardas obrigatórias se implementado (Fase 4):**

- Desligado por padrão; ativação exige ação explícita do proprietário com aceite registrado na trilha de auditoria.
- Executa **somente** na máquina do proprietário; nunca no servidor; o servidor apenas enfileira e recebe resultados.
- Runner autenticado na Sissa Agents por token próprio com escopo (Sanctum), sem relação com credenciais Anthropic.
- Remove `ANTHROPIC_API_KEY` do ambiente do processo `claude` (evita cobrança acidental de API).
- Concorrência padrão = 1; limite diário de execuções configurável; sem fan-out automático no Modo 2 sem aprovação.
- Kill switch verificado antes de cada execução e por heartbeat.
- `--permission-mode dontAsk` com allowlist mínima por agente; nunca `bypassPermissions`; usuário não-root; workspace isolado por projeto.
- Se a Anthropic publicar orientação contrária, o modo é desativado.

> **Decisão (2026-12-02, autorizada pelo proprietário a decidir sem consulta):** o Modo 2 **não será
> implementado** com credenciais da assinatura. A especificação do projeto determina não implementá-lo
> quando a documentação vigente não permitir o formato, e os Consumer Terms não autorizam explicitamente
> acesso automatizado sem supervisão. O atendimento automático de agentes usa o **Modo 1** (sessão do
> Claude Code iniciada pelo próprio usuário) e, futuramente, o **Modo 3** (API, com aprovação e orçamento).
> Reavaliar se a Anthropic publicar autorização explícita.

## 4. Arquitetura de provedores (contratos)

Contratos a implementar na Fase 4 (`packages/contracts` + `apps/api/app/Ai`):

```text
ExecutionMode      = 'claude_code_mcp' | 'local_runner' | 'api'
ProviderKey        = 'anthropic' | 'openai' | ... (futuro)
AiExecutor         ->start(ExecutionRequest): ExecutionHandle
                   ->cancel(ExecutionHandle)
                   ->capabilities(): {streaming, tools, cost_reporting, quota_reporting}
ExecutionRequest   {agent, project, task?, prompt, tools[], limits{timeout, max_turns, max_budget}}
ExecutionEvent     started | delta | tool_call | tool_result | usage | completed | failed | cancelled
```

- O Modo 1 **não** tem executor no servidor: o "executor" é o humano usando o Claude Code, que puxa tarefas via MCP (`claim_task`) e reporta via MCP.
- Executor simulado (`FakeExecutor`) **somente** em `APP_ENV=testing` ou com flag de demonstração visível na UI.
- Capacidades indisponíveis em um modo são exibidas na interface como limitação, não escondidas.

## 5. Como conectar o Claude Code

Implementado na Fase 3 — ver `docs/MCP.md`. Resumo: gere um token em **Servidores MCP**, rode
`claude mcp add --transport http --scope user sissa-agents http://localhost:8090/mcp --header "Authorization: Bearer <TOKEN>"`
e, no Claude Code, execute `/mcp__sissa-agents__atender_mensagens`.
