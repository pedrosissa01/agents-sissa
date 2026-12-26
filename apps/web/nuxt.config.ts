// Sissa Agents — frontend (SPA).
// Decisão: ssr:false. Aplicação privada atrás de login; autenticação por cookie de
// sessão (Sanctum SPA) na mesma origem via Nginx. SSR não traz ganho de SEO aqui e
// exigiria repasse de cookies no servidor. Ver docs/ARCHITECTURE.md (ADR-004).
export default defineNuxtConfig({
  modules: ['@nuxt/ui', '@nuxt/eslint'],
  ssr: false,
  devtools: { enabled: false },

  app: {
    head: {
      title: 'Sissa Agents',
      htmlAttrs: { lang: 'pt-BR' },
      meta: [
        { name: 'robots', content: 'noindex, nofollow' },
        { name: 'theme-color', content: '#171717' },
      ],
      link: [{ rel: 'icon', type: 'image/png', href: '/brand/favicon.png' }],
    },
  },
  css: ['~/assets/css/main.css'],

  runtimeConfig: {
    public: {
      // Conexão WebSocket (Reverb). Host/porta vazios = mesma origem da página.
      reverbKey: '',
      reverbHost: '',
      reverbPort: '',
      reverbScheme: '',
    },
  },
  compatibilityDate: '2026-11-01',

  vite: {
    server: {
      // O container de dev monta o monorepo inteiro; bloqueia leitura de arquivos
      // fora do frontend via /_nuxt/@fs (logs, storage, API, infraestrutura).
      fs: {
        deny: ['.env', '.env.*', '*.{crt,pem,key}', '**/.git/**', '**/apps/api/**', '**/storage/**', '**/infrastructure/**', '**/docker-compose*.yml', '**/.github/**', '**/.claude/**', '**/docs/**'],
      },
      // Atrás do Nginx em desenvolvimento, o HMR precisa usar a porta pública.
      hmr: process.env.NUXT_HMR_CLIENT_PORT
        ? { clientPort: Number(process.env.NUXT_HMR_CLIENT_PORT) }
        : undefined,
    },
  },

  typescript: { strict: true },
  telemetry: false,

  eslint: { config: { stylistic: true } },

  fonts: {
    families: [
      { name: 'Geist', provider: 'google', weights: [400, 500, 600, 700] },
      { name: 'Geist Mono', provider: 'google', weights: [400, 500] },
    ],
  },

  icon: {
    // Ícones servidos localmente (sem chamadas externas em runtime).
    serverBundle: 'local',
    // Fora de /api: esse prefixo é roteado pelo Nginx para o Laravel.
    localApiEndpoint: '/_nuxt_icon',
    // Inclui ícones declarados em arquivos .ts (ex.: app/utils/navigation.ts).
    clientBundle: { scan: { globInclude: ['app/**/*.vue', 'app/**/*.ts'] } },
  },
})
