# Frontend Nuxt (SPA servida pelo Nitro) — produção.
FROM node:22-bookworm-slim AS build
WORKDIR /workspace
RUN corepack enable
COPY pnpm-lock.yaml pnpm-workspace.yaml package.json ./
COPY packages/contracts/package.json packages/contracts/
COPY apps/web/package.json apps/web/
RUN pnpm install --frozen-lockfile --filter @sissa/web... --ignore-scripts
COPY packages/contracts packages/contracts
COPY apps/web apps/web
RUN pnpm --filter @sissa/web exec nuxt prepare && pnpm --filter @sissa/web build

FROM node:22-bookworm-slim AS runtime
ENV NODE_ENV=production NUXT_TELEMETRY_DISABLED=1 PORT=3000 HOST=0.0.0.0
WORKDIR /app
COPY --from=build --chown=node:node /workspace/apps/web/.output ./.output
USER node
EXPOSE 3000
HEALTHCHECK --interval=30s --timeout=5s CMD node -e "fetch('http://127.0.0.1:3000/login').then(r=>process.exit(r.ok?0:1)).catch(()=>process.exit(1))"
CMD ["node", ".output/server/index.mjs"]
