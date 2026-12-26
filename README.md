<p align="center"><img src="apps/web/public/brand/sissa-studio-logo.png" width="72" alt="Sissa Studio"></p>

# Sissa Agents

Central auto-hospedada de agentes de inteligência artificial, criada pela **Sissa Studio**: equipe digital, tarefas, projetos, memória, ferramentas MCP e aprovações humanas — com integração prioritária ao Claude Code.

> **Status:** Fases 1–7 entregues (fundação, equipe digital, MCP, execução, memória, orquestração, operação). Pendências em [docs/ROADMAP.md](docs/ROADMAP.md).

**Como os agentes respondem:** conecte o Claude Code (sua assinatura) em *Servidores MCP* e execute `/mcp__sissa-agents__atender_mensagens`, `trabalhar_tarefas` ou `orquestrar`. Nada é respondido sem uma sessão sua — ver [CLAUDE-INTEGRATION](docs/CLAUDE-INTEGRATION.md).

## Início rápido

```bash
pnpm install
cp apps/api/.env.example apps/api/.env
docker compose build
docker compose run --rm --no-deps api composer install
docker compose run --rm --no-deps api php artisan key:generate
docker compose up -d
docker compose exec api php artisan migrate --seed
docker compose exec api php artisan sissa:create-owner
```

Abra http://localhost:8090. Detalhes em [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md).

## Documentação

| Documento | Conteúdo |
|---|---|
| [ARCHITECTURE](docs/ARCHITECTURE.md) | Visão geral e ADRs |
| [CLAUDE-INTEGRATION](docs/CLAUDE-INTEGRATION.md) | Claude Max × API, modos de execução, termos |
| [DATABASE](docs/DATABASE.md) | Modelagem atual e planejada |
| [API](docs/API.md) | Endpoints REST e tempo real |
| [MCP](docs/MCP.md) | Servidor MCP próprio |
| [AGENTS](docs/AGENTS.md) | Equipe oficial e modelo de agente |
| [WORKFLOWS](docs/WORKFLOWS.md) | Orquestração multiagente |
| [SECURITY](docs/SECURITY.md) | Controles de segurança |
| [DESIGN-SYSTEM](docs/DESIGN-SYSTEM.md) | Tokens, marca, componentes |
| [DEPLOYMENT](docs/DEPLOYMENT.md) | Produção |
| [DEVELOPMENT](docs/DEVELOPMENT.md) | Ambiente local |
| [ROADMAP](docs/ROADMAP.md) | Fases, critérios de aceite, pendências |

## Licença

[MIT](LICENSE) © 2026 Sissa Studio.
