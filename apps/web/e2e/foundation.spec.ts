import { expect, test } from '@playwright/test'

const email = process.env.E2E_EMAIL
const password = process.env.E2E_PASSWORD
const shots = process.env.E2E_SCREENSHOTS_DIR

test.skip(!email || !password, 'Defina E2E_EMAIL e E2E_PASSWORD')

test('rotas protegidas redirecionam para o login', async ({ page }) => {
  await page.goto('/tarefas')
  // Timeout maior: a primeira carga em dev inclui a otimização de dependências do Vite.
  await expect(page).toHaveURL(/\/login\?redirect=(%2F|\/)tarefas/, { timeout: 30_000 })
  await expect(page.getByRole('heading', { name: 'Entrar' })).toBeVisible()
})

test('credenciais inválidas exibem erro', async ({ page }) => {
  await page.goto('/login')
  await page.getByLabel('E-mail').fill(email!)
  await page.getByLabel('Senha').fill('senha-incorreta')
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page.getByText('Credenciais inválidas.')).toBeVisible()
})

test('login, dashboard com dados reais, tempo real, command palette e logout', async ({ page }) => {
  await page.goto('/login')
  await expect(page.getByRole('heading', { name: 'Entrar' })).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/01-login.png` })
  await page.getByLabel('E-mail').fill(email!)
  await page.getByLabel('Senha').fill(password!)
  await page.getByRole('button', { name: 'Entrar' }).click()

  await expect(page).toHaveURL('/')
  await expect(page.getByRole('heading', { name: 'Saúde do sistema' })).toBeVisible()
  await expect(page.getByText('PostgreSQL')).toBeVisible()
  await expect(page.getByText('Operacional', { exact: true }).first()).toBeVisible({ timeout: 15_000 })
  await expect(page.getByText('Minha equipe')).toBeVisible()

  // WebSocket conectado via Reverb.
  await expect(page.getByRole('status', { name: 'Tempo real ativo' })).toBeVisible({ timeout: 15_000 })

  // O próprio login aparece no feed de auditoria.
  await expect(page.getByText('entrou na plataforma').first()).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/02-dashboard-light.png`, fullPage: true })

  // Command palette (Ctrl+K) navega entre módulos.
  await page.keyboard.press('Control+k')
  const palette = page.getByPlaceholder('Buscar páginas e ações…')
  await expect(palette).toBeVisible()
  await palette.fill('Agentes')
  // Aguarda o filtro (debounce) estabilizar com "Agentes" como primeiro resultado.
  await expect(page.getByRole('option').first()).toHaveText(/^Agentes/)
  const result = page.getByRole('option').first()
  if (shots) await page.screenshot({ path: `${shots}/03-command-palette.png` })
  // Pendência conhecida: Enter logo após digitar nem sempre confirma (ver ROADMAP); ↓ + Enter e clique funcionam.
  await result.click()
  await expect(page).toHaveURL('/agentes')
  await expect(page.getByRole('heading', { name: 'Agentes', level: 1 })).toBeVisible()

  // Tema escuro.
  await page.getByRole('button', { name: 'Alternar tema' }).click()
  await expect(page.locator('html')).toHaveClass(/dark/)
  await page.goto('/')
  await expect(page.getByText('Operacional', { exact: true }).first()).toBeVisible({ timeout: 15_000 })
  if (shots) await page.screenshot({ path: `${shots}/04-dashboard-dark.png`, fullPage: true })

  await page.goto('/configuracoes')
  await expect(page.getByRole('heading', { name: 'Kill switch global' })).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/05-configuracoes-dark.png`, fullPage: true })

  // Logout.
  await page.getByRole('button', { name: /Menu do usuário/ }).click()
  await page.getByRole('menuitem', { name: 'Sair' }).click()
  await expect(page).toHaveURL(/\/login/)
})
