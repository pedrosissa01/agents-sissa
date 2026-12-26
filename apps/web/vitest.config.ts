import { defineConfig } from 'vitest/config'

// Testes unitários em test/. Os specs de e2e/ são do Playwright.
export default defineConfig({
  test: { include: ['test/**/*.test.ts'] },
})
