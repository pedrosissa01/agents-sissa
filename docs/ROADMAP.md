# Roadmap

Legenda: ✅ concluído e verificado · 🟡 em andamento · ⏳ planejado

## Fase 1 — Fundação ✅ (2026-12-02)

**Entregue**
- Monorepo (pnpm workspaces + Laravel via container), Docker Compose com Nginx, php-fpm, Horizon, Reverb, Scheduler, Nuxt, PostgreSQL 17 + pgvector, Redis 8.
- Laravel 13: Sanctum (SPA por cookie), Horizon, Reverb, logs JSON em stderr, rate limiting, exceções JSON, proxies confiáveis restritos.
- Organizações e membros (owner/admin/member), contexto de organização com falha fechada.
- Autenticação (login/logout/me), comando `sissa:create-owner` (sem cadastro público, sem senha padrão).
- Auditoria append-only com broadcast em tempo real (`activity.logged`).
- Kill switch global por organização (Policy owner/admin, auditado).
- Status real do sistema (DB, Redis, Horizon, Reverb, storage) e integrações (`not_configured` honesto).
- Nuxt 4 + Nuxt UI 4: design tokens Sissa Studio, dark/light, sidebar persistente com os 14 módulos, header com breadcrumbs, busca, command palette (Ctrl+K), notificações, indicador de tempo real, status Claude/runner, menu do usuário.
- Páginas: login, visão geral, atividades, configurações (kill switch); módulos futuros com aviso explícito de fase.
- Pesquisa e documentação da integração com Claude (docs/CLAUDE-INTEGRATION.md).

**Critérios de aceite (verificados)**
- [x] `docker compose up -d` sobe todos os serviços; healthchecks `api`, `reverb`, `horizon` saudáveis.
- [x] Login funcional via Nginx (mesma origem) com CSRF; credenciais inválidas → 422; 6ª tentativa → 429.
- [x] Rotas protegidas redirecionam para `/login?redirect=…`.
- [x] Dashboard mostra somente dados reais; integrações não implementadas nunca aparecem como conectadas.
- [x] WebSocket conecta; canal de outra organização → 403; canal próprio → 200; novo login aparece no feed.
- [x] Testes: PHPUnit 20/20, Playwright 3/3; Larastan nível 6 sem erros; Pint; ESLint; `nuxt typecheck`; `nuxt build`.

- [x] Revisão independente de segurança (subagente) com 12 achados — todos corrigidos e verificados: cabeçalhos `X-Forwarded-*` sobrescritos pelo Nginx (spoofing de IP), API HTTP do Reverb (`/apps`) bloqueada, `.dockerignore`, `fs.deny` do Vite, detalhes técnicos fora das respostas de health, desempate estável no feed, falhas de login não transmitidas, limite por e-mail, e-mail case-insensitive, broadcast após commit, upsert atômico do kill switch, sincronização do kill switch entre sessões, desconexão do WebSocket em 401.

**Pendências / limitações conhecidas**
- Em 419 (CSRF expirado) o cookie é renovado, mas a ação precisa ser repetida pelo usuário (sem retry automático).
- Command palette: pressionar Enter imediatamente após digitar nem sempre confirma o primeiro resultado (comportamento do Nuxt UI 4.13); ↓ + Enter e clique funcionam.
- Avatares: recortes temporários da arte composta (`apps/web/public/brand/avatars/*.webp`, 512 px, ampliados de ~258 px). Substituir pelos arquivos originais individuais (mesmos nomes) quando disponíveis.
- Fonte Geist via `@nuxt/fonts` (download no build). Avaliar self-host definitivo.
- Imagem de produção do frontend e `docker-compose.prod.yml` ainda não criados (Fase 7).
- Armazenamento S3 (MinIO) não incluído no Compose — entra com artefatos na Fase 4.
- **Decisão pendente do proprietário:** habilitar ou não o Modo 2 (runner local com assinatura) — ver docs/CLAUDE-INTEGRATION.md §3.

## Fase 2 — Equipe digital 🟡

**Entregue (2026-12-02)**
- Tabelas `agents` e `agent_versions` (prompt/config versionados, `publishVersion`), seeder idempotente dos 10 agentes oficiais (status inicial real: `offline`), agentes semeados automaticamente ao criar a organização.
- Página **Agentes** (cards com avatar, status, "Conversar", perfil com system prompt da versão atual) e seção **Minha equipe** no dashboard com dados reais.
- **Conversas estilo WhatsApp** (antecipado da Fase 4 a pedido do proprietário): lista com prévia/horário/não lidas, chat com balões, separadores de dia, respostas, menções `@agente` com autocompletar, grupos (criar, renomear, adicionar/remover agentes, mensagens de sistema), tempo real via canal privado do usuário, paginação para trás, layout responsivo (lista OU chat no celular).
- Aviso explícito no chat: agentes não respondem enquanto nenhum executor estiver conectado (nenhuma resposta simulada).
- Testes: PHPUnit 34/34 (isolamento entre organizações e usuários, grupos, menções, respostas na mesma conversa, paginação); Playwright 5/5 (inclui fluxo direto e de grupo).

**Pendente na Fase 2**
- Criar/editar agentes pela interface com histórico e restauração de versões.
- Projetos (inicial: Sissa Studio), instruções por projeto, `permission_grants`.
- Conversas: anexos, edição de mensagens, busca no histórico, exportação (Fase 4).

- CRUD de agentes, versionamento de prompt/config (`agent_versions`), perfis individuais.
- Seeder dos 10 agentes oficiais (docs/AGENTS.md) com avatares.
- Projetos (inicial: Sissa Studio), instruções por projeto, membros e agentes vinculados.
- `permission_grants` e Policies por agente/projeto.
- Dashboard: cards "Minha equipe" com dados reais.

**Critérios de aceite:** criar agente sem alterar código; editar prompt gera nova versão e permite restaurar; agente vinculado só ao projeto A não acessa B (teste); seeder idempotente.

## Fase 3 — Integração MCP ✅ (2026-12-02)

**Entregue**
- `apps/mcp-server` (SDK oficial 1.32, Streamable HTTP, sem estado) com 13 ferramentas, 2 prompts e resource de agentes; rota `/mcp` no Nginx; serviço `mcp` no Compose.
- Fila `message_deliveries` com roteamento (direta / menções / Atlas), reivindicação com expiração, resposta como agente, dispensa, delegação entre agentes limitada a 3 níveis.
- Tokens MCP por organização com escopo de agentes, exibidos uma vez, revogáveis; isolados da API comum.
- Presença real (uso do token) → status da integração e dos agentes em tempo real.
- Chat: ✓/✓✓ por entrega, "digitando…" quando o Claude Code assume, Markdown sanitizado com realce de código.
- Páginas **Servidores MCP** (conectar Claude Code, tokens) e **Ferramentas** (catálogo).
- `php artisan sissa:claude-agents` exporta os agentes como subagentes do Claude Code.
- Decisão registrada: Modo 2 (runner com assinatura) não implementado.

**Critérios de aceite (verificados)**
- [x] Cliente MCP oficial via HTTP lista ferramentas, lê a fila, assume e responde; resposta aparece no chat em tempo real (Playwright `mcp.spec.ts`).
- [x] Token sem acesso a projeto não vinculado (403), a agente fora do escopo (403/404) e a outra organização (404).
- [x] Sem token / token inválido / revogado → 401; Host forjado → rejeitado.
- [x] Kill switch → escritas MCP 423.
- [x] PHPUnit 56/56, Vitest (mcp-server 7/7, web 3/3), Playwright 6/6, Larastan 6, ESLint, typecheck, build.

**Pendências**
- Cadastro de servidores MCP externos (seção 17 da especificação) — próxima etapa.
- Conexão com o Claude Code real feita pelo proprietário (não executada automaticamente nesta sessão para não consumir a assinatura sem a presença dele); o protocolo foi validado com o cliente oficial do SDK.

## Fase 3 (planejamento original)

- `apps/mcp-server` com SDK oficial (Streamable HTTP), autenticação por token Sanctum com escopo.
- Ferramentas iniciais: agentes, projetos, tarefas (consulta/atualização), atividades; Resources e Prompts.
- Geração de `.claude/agents/*.md` a partir do banco; UI "Conectar Claude Code".
- Revalidar docs/CLAUDE-INTEGRATION.md.

**Critérios de aceite:** `claude mcp add` conecta; Claude Code lista tarefas e atualiza status; token de agente A não altera tarefa de projeto não autorizado (teste); auditoria de toda chamada.

## Fase 4 — Execução e comunicação 🟡 (núcleo entregue em 2026-12-02)

**Entregue**
- **Tarefas** estilo Linear: identificador por projeto (chave curta: CAS-12, SN-3), status (10), prioridade, responsável (precisa estar vinculado ao projeto), colaboradores, prazo, critérios de aceite, progresso, resultado, subtarefas (máx. 3 níveis), dependências com detecção de ciclo e bloqueio de início, comentários e **histórico de alterações** campo a campo.
- Visões **Kanban** (arrastar e soltar) e **Lista**, filtros, busca, painel de detalhe, tempo real (`task.*`).
- **Aprovações**: solicitadas por agentes via MCP, vinculadas ao hash exato da operação, validade, aprovar/rejeitar/pedir alterações (nota obrigatória ao recusar), uso único (`confirm_approved_action`), notificação em tempo real aos admins, efeito no status da tarefa.
- **Artefatos**: upload por agentes (texto) e por usuários (tarefas e anexos no chat), caminho gerado no servidor, download como anexo com CSP sandbox, anexos de conversa privados aos participantes; disco local ou S3 (`ARTIFACTS_DISK`).
- Chat: anexos, **criar tarefa a partir de mensagem**; notificações em tempo real com toast.
- MCP: +15 ferramentas (tarefas, aprovações, artefatos) e prompt `trabalhar_tarefas`; "done" é sempre decisão humana; limite de 30 tarefas/hora criadas por agentes.
- Validação em pt-BR (`lang/pt_BR`).

**Critérios de aceite (verificados)**: PHPUnit 78/78 (inclui hash/uso único de aprovação, expiração, isolamento de anexos, dependências/ciclos, limites); Vitest mcp-server 7/7 e web 3/3; Playwright 9/9 (organização de teste isolada); Larastan 6; ESLint; typecheck.

**Pendente na Fase 4**
- Visões Timeline, Calendário e grafo de dependências.
- Chat: edição de mensagens, busca no histórico, exportação.
- Modo 3 (API Anthropic) — provider com orçamento e aprovação `paid_provider`.
- Runner local (Modo 2): **não será implementado** (decisão registrada em CLAUDE-INTEGRATION.md).


Conversas (streaming), tarefas (lista/kanban), eventos em tempo real, logs, artefatos (S3), aprovações vinculadas à operação, camada de provedores (Modo 3) e — se aprovado — runner local (Modo 2) com salvaguardas.

## Fase 5 — Memória e conhecimento ✅ (2026-12-02)

**Entregue**
- `memories` unificada (escopos: organização, projeto, agente, execução, conversa), categoria, tags, importância 1–5, CHECKs de coerência escopo×vínculo; revisão humana (criar, corrigir; excluir: admin).
- Base de conhecimento: documentos Markdown/texto/PDF (extração de texto), pastas normalizadas (sem `..`), tags, **versões imutáveis** com resumo e restauração, original guardado como artefato.
- Busca textual com `tsvector` em português (stemming) + GIN; colunas `embedding vector(1536)` reservadas — busca semântica **desativada** até haver provedor de embeddings explicitamente configurado (a assinatura Max não fornece embeddings).
- Regras de acesso centralizadas (`KnowledgeAccess`): agentes veem organização + próprios + projetos vinculados + execução + conversas do dono do token; documentos de outros projetos são invisíveis.
- MCP: `search_memory`, `get_agent_memory`, `save_agent_memory`, `get_project_memory`, `save_project_memory`, `search_knowledge`, `get_document` (marcado `trust: untrusted`), `create_document`, `update_document` (somente documentos de projeto; documentos da organização são editados só por humanos).
- UI: Base de conhecimento (Documentos | Memórias) e aba Memória no perfil do agente.

**Critérios (verificados)**: PHPUnit 85/85; Playwright 10/10; Larastan; ESLint; typecheck.

**Limitações**: o stemmer do PostgreSQL em português não normaliza plurais de palavras inglesas ("deploys" ≠ "deploy").


`memories` unificada, base de conhecimento versionada, busca textual (pg_trgm), pgvector opcional com provedor de embeddings explicitamente configurado.

## Fase 6 — Orquestração ✅ (2026-12-02)

**Entregue**
- **Central de comando**: pedido ao Atlas → `create_plan` via MCP (agente com autonomia 3) → etapas viram tarefas com responsável e dependências → agentes executam → `complete_command` com relatório final. Pedido original, plano, agentes, status por etapa, progresso, resultados parciais, artefatos, aprovações, atualizações e relatório; **timeline** e **grafo de dependências** (DAG em camadas, sem bibliotecas).
- **Workflows reutilizáveis** com editor por formulário (etapas, agente, instruções, dependências, aprovação humana, timeout, tentativas, resultado esperado), versionamento e execução por projeto; os 4 modelos da especificação semeados.
- **Checkpoints humanos**: etapa `requires_approval` vira aprovação automaticamente quando as dependências terminam; aprovada = concluída.
- **Limites**: até 20 etapas, sem ciclos, agentes precisam estar vinculados ao projeto, paralelismo máximo por comando, tentativas controladas (falha volta para pendente enquanto houver tentativas), timeout por etapa (scheduler), delegação de mensagens até 3 níveis × 3 agentes, tarefas criadas por agentes limitadas por hora (`SISSA_MAX_AGENT_TASKS_PER_HOUR`).
- MCP: `list_pending_commands`, `get_command`, `create_plan`, `report_workflow_progress`, `complete_command`, `get_workflow` e prompt `orquestrar`. Comandos visíveis apenas ao token do solicitante.
- Tempo real: `workflow.progress.updated`.

**Critérios (verificados)**: PHPUnit 92/92 (ciclo completo com paralelismo, nova tentativa, checkpoint e relatório; timeout; validação de plano; privacidade); Playwright 12/12; Vitest; Larastan; ESLint; typecheck; build.

**Pendências**: editor visual de nós (arrastar) — o grafo atual é de visualização; workflows com gatilhos agendados/webhooks.


Atlas planejador, delegação com limites (profundidade, número de delegações), dependências, workflows por formulário, execuções paralelas controladas, timeline e grafo.

## Fase 7 — Operação ✅ (2026-12-02)

**Entregue**
- **Utilização** com dados reais: chamadas MCP por dia (registro `tool_executions`, sem payloads, retenção 90 dias), por ferramenta, por agente (respostas, tarefas, tempo médio), por projeto, aprovações e comandos; limites e proteções vigentes. Tokens, custos e cota do Max exibidos como **indisponíveis** com o motivo. Gráfico de série única com tooltip e tabela alternativa (cor validada nos dois temas).
- **Monitoramento**: heartbeat do agendador, fila e falhas em 24 h, idade do último backup em `/api/system/status`.
- **Backups**: serviço `backup` (pg_dump diário comprimido, gravação atômica, retenção); **restauração verificada**.
- **Auditoria**: filtros por evento e ator; exportação CSV (admin).
- **Chat**: editar a própria mensagem ("editada"), buscar no histórico com destaque, exportar em Markdown.
- **Produção**: imagens `api` (target production), `web` (Nitro) e `mcp`, sem root; `docker-compose.prod.yml` com `migrate` único, caches, healthchecks, Nginx com HSTS. **Stack de produção testada ponta a ponta** (login, status 7/7 ok, MCP) e removida.
- `php artisan sissa:e2e [--teardown]`: organização isolada para E2E.
- Revisão de segurança independente (fases 4–7): 10 achados corrigidos com testes (transições de status por agentes, "running" só via claim, nova tentativa com janela de timeout própria, checkpoints só via aprovação, cancelamento restrito, aprovação de agente em checkpoint bloqueada, "alterações solicitadas" reabre checkpoint, travas contra corridas, cota de artefatos, limite de PDF, logs MCP sem ruído).

**Critérios (verificados)**: PHPUnit 102/102; Vitest (mcp-server 7, web 3); Playwright 14/14; Larastan nível 6; Pint; ESLint; typecheck; build; 3 imagens de produção.


Monitoramento, utilização (somente dados oficiais), auditoria avançada, backups, CI/CD completo, imagens de produção e deploy.
