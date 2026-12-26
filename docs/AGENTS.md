# Agentes

> Status: os 10 agentes oficiais estão cadastrados (seeder `AgentSeeder`, prompt v1). Edição pela interface: pendente.

## Modelo

Cada agente terá: UUID, nome, slug, avatar, cargo, descrição, personalidade, system prompt e instruções complementares (versionados em `agent_versions`), especialidades, modelo preferencial, provedor, nível de autonomia, limite de concorrência, ferramentas/servidores MCP/skills autorizados (via `permission_grants`), projetos vinculados, memórias, históricos, configurações e status operacional.

**Status:** `available` Disponível · `working` Trabalhando · `planning` Planejando · `waiting_agent` Aguardando outro agente · `waiting_approval` Aguardando aprovação · `paused` Pausado · `offline` Offline · `error` Erro · `rate_limited` Limite atingido.

**Níveis de autonomia (proposta):**
0. Somente sugere (sem ferramentas de escrita)
1. Executa leitura; escrita exige aprovação
2. Executa escrita em escopo do projeto; operações sensíveis exigem aprovação
3. Pode delegar a outros agentes (dentro dos limites de profundidade/quantidade)

## Equipe oficial (seeder da Fase 2)

| Slug | Nome | Cargo | Foco | Autonomia inicial |
|---|---|---|---|---|
| `atlas` | Atlas | CEO e Orquestrador | Interpretar, planejar, dividir, delegar, acompanhar, consolidar | 3 |
| `front` | Front | Desenvolvedora Frontend | Nuxt, Vue, TS, Tailwind, Nuxt UI, UX, acessibilidade, performance | 2 |
| `back` | Back | Desenvolvedor Backend | PHP, Laravel, PostgreSQL, Redis, APIs, segurança, filas | 2 |
| `nexus` | Nexus | IA e Inovação | IA, prompts, MCP, automação, multiagentes, pesquisa | 2 |
| `echo` | Echo | Marketing e Conteúdo | Marketing, redes sociais, copy, SEO, campanhas | 1 |
| `vektor` | Vektor | Comercial e Vendas | Prospecção, leads, propostas, follow-up, conversão | 1 |
| `aurum` | Aurum | Financeiro e Métricas | Fluxo de caixa, custos, indicadores, precificação, projeções | 1 |
| `axis` | Axis | Produto e Estratégia | Roadmaps, backlog, requisitos, user stories, critérios de aceite | 2 |
| `titan` | Titan | DevOps e Infraestrutura | Docker, Nginx, CI/CD, deploy, monitoramento, backups | 1 |
| `sentinel` | Sentinel | Qualidade e Segurança | Testes, code review, vulnerabilidades, E2E, auditoria | 2 |

Autonomia inicial conservadora para agentes com ações externas (Echo, Vektor, Aurum, Titan): publicações, mensagens comerciais, alterações financeiras e de infraestrutura sempre passam pela central de aprovações.

Avatares: `apps/web/public/brand/avatars/<slug>.webp`.
