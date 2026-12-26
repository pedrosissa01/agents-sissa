# apps/mcp-server

Servidor MCP da Sissa Agents (Streamable HTTP, sem estado). Documentação: `docs/MCP.md`.

```bash
pnpm --filter @sissa/mcp-server dev        # tsx watch (no Docker: serviço "mcp")
pnpm --filter @sissa/mcp-server test       # vitest (cliente MCP oficial em memória)
pnpm --filter @sissa/mcp-server typecheck
```

Variáveis: `PORT` (3100), `SISSA_API_URL` (http://nginx:8080), `MCP_ALLOWED_HOSTS` (localhost:8090,127.0.0.1:8090).
