<p align="center"><img src="apps/web/public/brand/sissa-studio-logo.png" width="72" alt="Sissa Studio"></p>

<p align="center"><strong>Português</strong> · <a href="README.en.md">English</a></p>

# Sissa Agents

Central auto-hospedada de agentes de inteligência artificial, criada pela **Sissa Studio**: equipe digital, tarefas, projetos, memória, ferramentas MCP e aprovações humanas, com integração prioritária ao Claude Code.

> **Importante:** o projeto não inclui modelo de IA nem chave de API. Os agentes respondem pelo **seu** Claude Code, via MCP, ou por uma [IA local](docs/IA-LOCAL.md) rodando na sua máquina.

## O que tem

- **Equipe de agentes** com papéis, personalidades e prompts versionados
- **Conversas** em estilo mensageiro, diretas ou em grupo, com menções e delegação
- **Tarefas, aprovações humanas e artefatos**
- **Memória persistente e base de conhecimento**
- **Orquestração** com workflows e grafo de dependências
- **Servidor MCP próprio** para o Claude Code

Stack: Laravel 13, Nuxt 4, PostgreSQL 17 (pgvector), Redis e Docker Compose.

## Início rápido

Requisitos: Docker com Compose v2, Node.js 22+, pnpm, `openssl` e um terminal Bash (Linux, macOS ou WSL2).

```bash
git clone <URL-DO-REPOSITORIO> sissa-agents
cd sissa-agents
./scripts/setup.sh
```

O script instala as dependências, gera as chaves, sobe os containers, prepara o banco e oferece a criação do usuário proprietário. Depois abra http://localhost:8090.

Para conectar o Claude Code, siga o [guia do MCP](docs/GUIA-MCP.md). Instalação manual em [DEVELOPMENT](docs/DEVELOPMENT.md).

## Documentação

| Documento | Conteúdo |
|---|---|
| [GUIA-MCP](docs/GUIA-MCP.md) | Passo a passo para usar no Claude Code |
| [IA-LOCAL](docs/IA-LOCAL.md) | Responder com um modelo na sua máquina |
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

A interface, os agentes e a documentação estão em português.

## Contribuir e segurança

Veja [CONTRIBUTING](CONTRIBUTING.md). Para reportar uma falha de segurança, siga a [política de segurança](SECURITY.md) e não abra issue pública.

## Licença

[MIT](LICENSE) © 2026 Sissa Studio.
