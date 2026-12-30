<p align="center"><img src="apps/web/public/brand/sissa-studio-logo.png" width="72" alt="Sissa Studio"></p>

<p align="center"><a href="README.md">Português</a> · <strong>English</strong></p>

# Sissa Agents

A self-hosted hub for AI agents, built by **Sissa Studio**: a digital team, tasks, projects, memory, MCP tools and human approvals, designed primarily around Claude Code.

> **Important:** the project ships no AI model and no API key. Agents reply through **your own** Claude Code over MCP, or through a local model running on your machine.

> **Language:** the interface, agent prompts and detailed documentation are currently in Portuguese (pt-BR).

## Features

- **Agent team** with roles, personalities and versioned prompts
- **Messenger-style conversations**, direct or group, with mentions and delegation
- **Tasks, human approvals and artifacts**
- **Persistent memory and knowledge base**
- **Orchestration** with workflows and a dependency graph
- **Built-in MCP server** for Claude Code

Stack: Laravel 13, Nuxt 4, PostgreSQL 17 (pgvector), Redis and Docker Compose.

## Quick start

Requirements: Docker with Compose v2, Node.js 22+, pnpm, `openssl` and a Bash shell (Linux, macOS or WSL2).

```bash
git clone <REPOSITORY-URL> sissa-agents
cd sissa-agents
./scripts/setup.sh
```

The script installs dependencies, generates keys, starts the containers, prepares the database and offers to create the owner user. Then open http://localhost:8090.

## Connecting Claude Code

1. In the web app, open **Servidores MCP › Conectar Claude Code** and generate a token.
2. Run the command it shows:

   ```bash
   claude mcp add --transport http --scope user sissa-agents http://localhost:8090/mcp \
     --header "Authorization: Bearer <TOKEN>"
   ```

3. Send a message to an agent in the web app, then run this inside `claude`:

   ```text
   /mcp__sissa-agents__atender_mensagens
   ```

Full guide (Portuguese): [docs/GUIA-MCP.md](docs/GUIA-MCP.md).

## Local AI (optional)

Any OpenAI-compatible server works (Ollama, LM Studio, llama.cpp).

1. Generate a token in **Servidores MCP**, choosing which agents the local model should serve.
2. `cp apps/agent-runner/.env.example apps/agent-runner/.env` and fill in `SISSA_TOKEN` and `LOCAL_AI_MODEL`.
3. `pnpm --filter @sissa/local-ai start`

The local model only replies to messages: no tools, tasks or planning. Full guide (Portuguese): [docs/IA-LOCAL.md](docs/IA-LOCAL.md).

## Contributing and security

See [CONTRIBUTING](CONTRIBUTING.en.md). To report a vulnerability, follow the [security policy](SECURITY.md) instead of opening a public issue.

## License

[MIT](LICENSE) © 2026 Sissa Studio.
