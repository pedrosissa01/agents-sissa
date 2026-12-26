# Servidor MCP — produção.
FROM node:22-bookworm-slim AS build
WORKDIR /workspace
RUN corepack enable
COPY pnpm-lock.yaml pnpm-workspace.yaml package.json ./
COPY apps/mcp-server/package.json apps/mcp-server/
RUN pnpm install --frozen-lockfile --filter @sissa/mcp-server --ignore-scripts
COPY apps/mcp-server apps/mcp-server
RUN pnpm --filter @sissa/mcp-server build \
 && pnpm --filter @sissa/mcp-server deploy --prod --legacy /out \
 && cp -r apps/mcp-server/dist /out/dist

FROM node:22-bookworm-slim AS runtime
ENV NODE_ENV=production PORT=3100
WORKDIR /app
COPY --from=build --chown=node:node /out ./
USER node
EXPOSE 3100
HEALTHCHECK --interval=30s --timeout=5s CMD node -e "fetch('http://127.0.0.1:3100/health').then(r=>process.exit(r.ok?0:1)).catch(()=>process.exit(1))"
CMD ["node", "dist/index.js"]
