---
name: phase-check
description: Checklist de qualidade obrigatório antes de declarar uma funcionalidade ou fase concluída na Sissa Agents (testes, análise estática, lint, typecheck, build e documentação).
disable-model-invocation: false
---

Execute, nesta ordem, e corrija o que falhar antes de seguir:

1. `docker compose exec api vendor/bin/pint --test`
2. `docker compose exec api vendor/bin/phpstan analyse --memory-limit=1G --no-progress`
3. `docker compose exec api php artisan test`
4. `pnpm --filter @sissa/web lint`
5. `pnpm --filter @sissa/web typecheck`
6. `pnpm --filter @sissa/web build` e `pnpm --filter @sissa/web test`
6b. `pnpm --filter @sissa/mcp-server typecheck && pnpm --filter @sissa/mcp-server test`
7. E2E com Playwright (ver `docs/DEVELOPMENT.md`) se a interface mudou.
8. Atualize `docs/ROADMAP.md` (critérios de aceite, pendências) e os documentos afetados.

Relate o resultado de cada passo com a saída real. Nunca declare sucesso de um passo que não foi executado.
