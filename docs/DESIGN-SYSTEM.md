# Design system

Fonte única dos tokens: **`apps/web/app/assets/css/main.css`**. Mapeamento para cores semânticas do Nuxt UI: **`apps/web/app/app.config.ts`**.

## Paleta da marca

| Token | Valor | Uso |
|---|---|---|
| `--color-brand-terracota` | `#C97D60` | Cor principal da marca (= `terracota-500`) |
| `--color-brand-terracota-secondary` | `#D99A80` | `terracota-400`; primária no tema escuro |
| `--color-brand-terracota-light` | `#E4B39D` | `terracota-300`; detalhes |
| `--color-brand-offwhite` | `#F3F0E7` | `sand-100`; superfícies elevadas no tema claro |
| `--color-brand-graphite` | `#242120` | `sand-900`; superfícies elevadas no tema escuro |
| `--color-brand-black` | `#171717` | `sand-950`; fundo do tema escuro |
| `--color-brand-white` | `#FFFFFF` | — |

Escalas derivadas: `terracota-50…950` (primary) e `sand-50…950` (neutros quentes).

**Acessibilidade:** no tema claro, `--ui-primary` usa `terracota-600` (`#B5654A`, contraste ≈ 5,6:1 com branco) — o `#C97D60` puro tem ≈ 3:1 e não atende AA para texto. No tema escuro, `terracota-400` sobre `#171717` ≈ 7,6:1.

## Tipografia

- Sans: **Geist** (400/500/600/700) · Mono: **Geist Mono** (dados numéricos, latências).
- Títulos de página: `text-xl/2xl font-semibold tracking-tight`; títulos de card: `text-sm font-semibold`; apoio: `text-sm text-muted`.

## Princípios

- Bordas discretas (`border-default`), raio `0.375rem`, sombras mínimas, espaçamento generoso.
- Animações sutis, desativadas com `prefers-reduced-motion`.
- Sem gradientes decorativos, sem estética "futurista".
- Estados obrigatórios em toda lista: loading (skeleton), vazio (`UEmpty`), erro (`UAlert`).
- Nunca exibir números/estados fictícios; funcionalidade futura = aviso explícito de fase (`AppPlannedModule`).

## Marca e avatares

- Logo original: `apps/web/public/brand/sissa-studio-logo.png` — usada sem alteração de proporção.
- Favicons derivados (redimensionamento proporcional): `brand/favicon.png`, `brand/favicon-512.png`.
- Avatares: `apps/web/public/brand/avatars/<slug>.webp` (512×512, 1:1).
  **Temporários** — recortados da arte "Equipe digital em dez retratos" sem os rótulos de texto.
  Para substituir, coloque os originais com o mesmo nome (`atlas`, `front`, `back`, `nexus`, `echo`, `vektor`, `aurum`, `axis`, `titan`, `sentinel`).

## Componentes de aplicação (`apps/web/app/components`)

| Componente | Função |
|---|---|
| `AppHeader` | Navbar: breadcrumbs, indicador de tempo real, busca, "Novo", notificações |
| `AppSidebarStatus` | Status Claude/runner (dados reais) |
| `AppUserMenu` | Perfil, tema, sair |
| `AppStatusDot` | Indicador de estado (ok/warning/error/neutral) |
| `AppRealtimeIndicator` | Estado da conexão WebSocket |
| `AppNotifications` | Slideover de notificações |
| `AppPlannedModule` | Página honesta para módulos futuros |
| `DashboardServiceHealth`, `DashboardIntegrations`, `DashboardActivityFeed` | Blocos do dashboard |
