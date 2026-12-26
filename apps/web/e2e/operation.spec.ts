import { expect, test } from '@playwright/test'

const email = process.env.E2E_EMAIL
const password = process.env.E2E_PASSWORD
const shots = process.env.E2E_SCREENSHOTS_DIR

test.skip(!email || !password, 'Defina E2E_EMAIL e E2E_PASSWORD')

test.beforeEach(async ({ page }) => {
  await page.goto('/login')
  await page.getByLabel('E-mail').fill(email!)
  await page.getByLabel('Senha').fill(password!)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL('/')
})

test('utilização mostra dados reais e declara o que é indisponível', async ({ page }) => {
  await page.goto('/utilizacao')
  await expect(page.getByText('Chamadas MCP').first()).toBeVisible()
  await expect(page.getByText('Cota restante do plano Max').first()).toBeVisible()
  await expect(page.getByText(/não expõe por meio oficial/)).toBeVisible()
  await page.getByRole('button', { name: 'Tabela' }).click()
  await expect(page.getByRole('columnheader', { name: 'Dia', exact: true })).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/60-utilizacao.png`, fullPage: true })

  // Saúde inclui agendador e backup.
  await page.goto('/')
  await expect(page.getByText('Agendador')).toBeVisible()
  await expect(page.getByText('Backup do banco')).toBeVisible()
})

test('chat: editar a própria mensagem, buscar e exportar', async ({ page }) => {
  await page.goto('/agentes')
  await page.locator('article').filter({ has: page.getByRole('heading', { name: 'Front', exact: true }) }).getByRole('button', { name: 'Conversar' }).click()
  const text = `Ajustar o espaçamento ${Date.now()}`
  const input = page.getByLabel('Mensagem', { exact: true })
  await input.fill(text)
  await page.keyboard.press('Enter')
  const log = page.getByRole('log')
  const bubble = log.locator('.group').filter({ hasText: text }).last()
  await bubble.hover()
  await bubble.getByRole('button', { name: 'Editar mensagem' }).click()
  await expect(page.getByText('Editando mensagem')).toBeVisible()
  await input.fill(`${text} do card`)
  await page.keyboard.press('Enter')
  await expect(log.getByText(`${text} do card`)).toBeVisible()
  await expect(log.locator('.group').filter({ hasText: `${text} do card` }).last().getByText('editada')).toBeVisible()

  await page.getByRole('button', { name: 'Buscar na conversa' }).click()
  await page.getByPlaceholder('Digite ao menos 2 caracteres').fill('espaçamento')
  await expect(page.getByRole('dialog').locator('mark').first()).toBeVisible()
  await page.keyboard.press('Escape')

  const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Exportar conversa' }).click()])
  expect(download.suggestedFilename()).toMatch(/^front-.*\.md$/)
})
