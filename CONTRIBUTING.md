**Português** · [English](CONTRIBUTING.en.md)

# Como contribuir

1. Abra uma issue antes de mudanças grandes ou estruturais e leia [ARCHITECTURE](docs/ARCHITECTURE.md) e [ROADMAP](docs/ROADMAP.md).
2. Faça um fork e crie um branch a partir de `main` (`feat/…`, `fix/…`).
3. Prepare o ambiente com `./scripts/setup.sh` (detalhes em [DEVELOPMENT](docs/DEVELOPMENT.md)).
4. Escreva código e testes, e atualize a documentação afetada.
5. Rode as verificações:

   ```bash
   docker compose exec api php artisan test
   docker compose exec api vendor/bin/phpstan analyse --memory-limit=1G
   docker compose exec api vendor/bin/pint
   pnpm lint && pnpm typecheck && pnpm test && pnpm build
   ```

6. Use [Conventional Commits](https://www.conventionalcommits.org/pt-br/) e abra o pull request.

## Regras do projeto

- Nunca simular dados, métricas ou execuções de IA.
- Toda entidade de domínio pertence a uma organização; nunca aceite `organization_id` do cliente.
- Nunca versionar segredos, tokens ou arquivos `.env`.

As demais regras estão em [CLAUDE.md](CLAUDE.md). Contribuições são licenciadas sob [MIT](LICENSE).
