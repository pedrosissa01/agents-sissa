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

test('conversa direta com um agente, envio e aviso de executor', async ({ page }) => {
  await page.goto('/agentes')
  await expect(page.getByRole('heading', { name: 'Front', exact: true })).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/10-agentes.png`, fullPage: true })

  const card = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Front', exact: true }) })
  await card.getByRole('button', { name: 'Conversar' }).click()
  await expect(page).toHaveURL(/\/conversas\/[0-9a-f-]{36}$/)
  // O aviso de executor depende da presença real do Claude Code (ver mcp.spec.ts).

  const msg = `Olá Front, teste E2E ${Date.now()}`
  await page.getByLabel('Mensagem', { exact: true }).fill(msg)
  await page.keyboard.press('Enter')
  await expect(page.getByRole('log').getByText(msg)).toBeVisible()
  // A lista lateral reflete a última mensagem.
  await expect(page.getByRole('complementary', { name: 'Conversas' }).getByText(`Você: ${msg}`)).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/11-chat-direto.png` })
})

test('grupo com agentes, menção, adicionar participante', async ({ page }) => {
  await page.goto('/conversas?novo=grupo')
  const dialog = page.getByRole('dialog')
  await dialog.getByRole('option', { name: /Front/ }).click()
  await dialog.getByRole('option', { name: /^Back/ }).click()
  await dialog.getByRole('button', { name: 'Avançar' }).click()
  const title = `Checkout E2E ${Date.now()}`
  await dialog.getByPlaceholder('Ex.: Lançamento Acme').fill(title)
  await dialog.getByRole('button', { name: 'Criar grupo' }).click()

  await expect(page).toHaveURL(/\/conversas\/[0-9a-f-]{36}$/)
  const log = page.getByRole('log')
  await expect(log.getByText(/criou o grupo/)).toBeVisible()
  await expect(log.getByText(/adicionou Front e Back/)).toBeVisible()

  // Autocompletar de menção.
  const input = page.getByLabel('Mensagem', { exact: true })
  await input.fill('@Fr')
  await page.getByRole('option', { name: /Front/ }).click()
  await input.pressSequentially('implemente o checkout e @Back prepare os endpoints')
  await page.keyboard.press('Enter')
  await expect(log.getByText('@Front', { exact: true })).toBeVisible()

  // Adicionar Sentinel pelo painel do grupo.
  await page.getByRole('button', { name: 'Informações' }).click()
  await page.getByRole('button', { name: 'Adicionar' }).click()
  await page.getByRole('option', { name: /Sentinel/ }).click()
  await page.getByRole('button', { name: /^Adicionar 1/ }).click()
  await expect(page.getByText('Agentes adicionados').first()).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(log.getByText(/adicionou Sentinel/)).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/12-chat-grupo.png` })

  await page.emulateMedia({ colorScheme: 'dark' })
  await page.evaluate(() => localStorage.setItem('nuxt-color-mode', 'dark'))
  await page.reload()
  await expect(log.getByText(/adicionou Sentinel/)).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/13-chat-grupo-dark.png` })
})
