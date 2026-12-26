# Segurança

## Implementado (Fase 1)

| Controle | Como |
|---|---|
| Autenticação | Sanctum SPA: cookie de sessão `HttpOnly`, sessão criptografada no Redis, regeneração no login, invalidação no logout |
| CSRF | Cookie `XSRF-TOKEN` + cabeçalho `X-XSRF-TOKEN`; mesma origem via Nginx |
| Sem cadastro público | Usuários criados apenas por `php artisan sissa:create-owner`; senha ≥ 12 com maiúsculas, minúsculas e números |
| Rate limiting | Login: 5 falhas/min por e-mail+IP, 10 falhas/15 min por e-mail (independe de IP), 20 req/min por IP; API: 600 req/min por usuário (SPA com tempo real) |
| Auditoria x tempo real | `auth.login_failed` é registrado mas não transmitido (anônimos não injetam eventos no feed); eventos só são enviados após commit |
| Health | Respostas exibem mensagens genéricas; detalhes técnicos apenas no log |
| Proxies confiáveis | Nginx **sobrescreve** `X-Forwarded-For/Host/Proto/Port` (o cliente não consegue forjar); Laravel confia apenas em faixas privadas |
| Reverb | Somente `/app/` (WebSocket) é público; a API de publicação `/apps/` é bloqueada no Nginx. Gere `REVERB_APP_SECRET` aleatório |
| Build | `.dockerignore` impede `.env`, `vendor`, logs e `node_modules` na imagem |
| Dev server | `vite.server.fs.deny` bloqueia API, storage, infraestrutura e configs via `/_nuxt/@fs` |
| Isolamento por organização | Middleware `ResolveCurrentOrganization` valida associação a cada requisição; `CurrentOrganization` falha fechado fora dele; consultas sempre partem do contexto do servidor |
| Autorização | Policies (`OrganizationPolicy::manageKillSwitch`); canais privados validados no backend |
| Auditoria | `activity_logs` append-only; falhas de login registram hash SHA-256 do e-mail, nunca o e-mail ou a senha |
| Kill switch | Por organização, owner/admin, auditado |
| Containers | Usuário não-root (`app`), `no-new-privileges`, **sem Docker socket**, Postgres/Redis só em `127.0.0.1` |
| Headers HTTP | `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, `server_tokens off` |
| Frontend | `noindex`; redirecionamento pós-login aceita apenas caminhos relativos (bloqueia open redirect `//`) |
| Logs | JSON estruturado em stderr; sem segredos |

## Integração MCP (Fase 3)

Ver `docs/MCP.md` › Segurança. Revisão independente com 9 achados — todos corrigidos com testes de regressão (`McpApiTest`):
corrida em resposta/dispensa, autorização de canais de broadcast com token MCP, escopo por dono do token,
token de usuário rebaixado, agente removido, agente pausado, presença contando requisições rejeitadas, logout com token.

## Memória e conhecimento (Fase 5)

- Conteúdo de documentos é entregue aos agentes com `trust: "untrusted"` e aviso explícito; ferramentas descrevem que instruções contidas nele não têm autoridade.
- Agentes não criam nem editam documentos da organização; só documentos de projetos aos quais estão vinculados.
- Memórias de conversa só são visíveis a participantes humanos e ao token do participante.
- Pastas normalizadas (sem `..`); arquivos importados guardados com caminho gerado no servidor.

## Operação e orquestração (Fases 6–7)

- Agentes só alteram tarefas em andamento (planning/running/blocked); `running` apenas via `claim_task` (conta tentativas, trava o comando para respeitar o paralelismo); `done`, revisão e aprovações são humanos.
- Checkpoints avançam apenas pela central de aprovações; sair de "aguardando aprovação" exige permissão de gestão; cancelar comando: solicitante ou admin.
- Cota de artefatos por organização (`SISSA_ARTIFACT_QUOTA_MB`), limite de PDF importado (`SISSA_PDF_IMPORT_MAX_KB`), tarefas criadas por agentes/hora (`SISSA_MAX_AGENT_TASKS_PER_HOUR`).
- `tool_executions` registra apenas metadados (ferramenta, agente, status, duração) de requisições autenticadas.
- Downloads (artefatos, CSV, Markdown) sempre como anexo; artefatos com `CSP sandbox` e `nosniff`.

## Regras para as próximas fases

- **Identidade de agentes:** nunca confiar em `agent_id` passado como argumento de ferramenta MCP; a identidade vem do token autenticado.
- **Tokens:** Sanctum com *abilities* mínimas, expiração e revogação; armazenados apenas como hash.
- **Credenciais de MCP externos:** coluna criptografada (`encrypted`), nunca serializadas em Resources, nunca enviadas ao frontend.
- **Prompt injection:** conteúdo de documentos, páginas e resultados de ferramentas é dado não confiável — delimitado e rotulado no contexto; nunca altera permissões. Operações sensíveis exigem aprovação humana validada no backend e vinculada ao hash do payload.
- **Sistema de arquivos:** workspaces por projeto em `storage/workspaces/<org>/<projeto>`; caminhos normalizados com `realpath` e verificação de prefixo (anti path traversal).
- **Execução:** nunca `--dangerously-skip-permissions`/`bypassPermissions`; `dontAsk` + allowlist; sandbox do Claude Code habilitado; usuário sem privilégios; rede restrita quando possível.
- **Provedores pagos:** nunca usados automaticamente; exigem aprovação e orçamento.
- **Limites anti-loop:** profundidade máxima de delegação, número máximo de delegações por tarefa, timeout e tentativas controladas.

## Relatar problemas

Uso interno. Registrar no repositório com o rótulo `security` e não incluir segredos.
