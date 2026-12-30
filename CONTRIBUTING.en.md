[Português](CONTRIBUTING.md) · **English**

# Contributing

1. Open an issue before large or structural changes, and read [ARCHITECTURE](docs/ARCHITECTURE.md) and [ROADMAP](docs/ROADMAP.md) (Portuguese).
2. Fork the repository and branch from `main` (`feat/…`, `fix/…`).
3. Set up the environment with `./scripts/setup.sh` (details in [DEVELOPMENT](docs/DEVELOPMENT.md)).
4. Write code and tests, and update the affected docs.
5. Run the checks:

   ```bash
   docker compose exec api php artisan test
   docker compose exec api vendor/bin/phpstan analyse --memory-limit=1G
   docker compose exec api vendor/bin/pint
   pnpm lint && pnpm typecheck && pnpm test && pnpm build
   ```

6. Use [Conventional Commits](https://www.conventionalcommits.org/) and open a pull request.

## Project rules

- Never fake data, metrics or AI runs.
- Every domain entity belongs to an organization; never accept `organization_id` from the client.
- Never commit secrets, tokens or `.env` files.

The remaining rules are in [CLAUDE.md](CLAUDE.md). Contributions are licensed under [MIT](LICENSE).
