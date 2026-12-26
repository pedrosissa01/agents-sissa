import { defineConfig, devices } from '@playwright/test'

/**
 * E2E contra a stack Docker (Nginx em http://localhost:8090).
 * Credenciais: E2E_EMAIL / E2E_PASSWORD (usuário criado com `php artisan sissa:create-owner`).
 */
export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  // Um worker: os testes compartilham o servidor de dev e dados (sessão, fila MCP).
  workers: 1,
  retries: 0,
  reporter: [['list']],
  use: {
    baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:8090',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
})
