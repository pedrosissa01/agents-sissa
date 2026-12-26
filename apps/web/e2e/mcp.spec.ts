import { expect, test } from '@playwright/test'

/**
 * Fluxo real: o usuário envia mensagem no chat; uma "sessão do Claude Code"
 * (chamadas MCP reais via HTTP com token) assume e responde; a interface
 * mostra "digitando…" e a resposta em tempo real.
 */
const email = process.env.E2E_EMAIL
const password = process.env.E2E_PASSWORD
const mcpToken = process.env.E2E_MCP_TOKEN
const shots = process.env.E2E_SCREENSHOTS_DIR

test.skip(!email || !password || !mcpToken, 'Defina E2E_EMAIL, E2E_PASSWORD e E2E_MCP_TOKEN')

async function mcpCall(baseURL: string, name: string, args: Record<string, unknown>) {
  const res = await fetch(`${baseURL}/mcp`, {
    method: 'POST',
    headers: { 'Authorization': `Bearer ${mcpToken}`, 'Content-Type': 'application/json', 'Accept': 'application/json, text/event-stream' },
    body: JSON.stringify({ jsonrpc: '2.0', id: Date.now(), method: 'tools/call', params: { name, arguments: args } }),
  })
  const json = await res.json() as { result: { content: { text: string }[], isError?: boolean } }
  if (json.result.isError) throw new Error(json.result.content[0]!.text)
  return JSON.parse(json.result.content[0]!.text)
}

test('mensagem → Claude Code assume (digitando…) → resposta do agente em tempo real', async ({ page, baseURL }) => {
  await page.goto('/login')
  await page.getByLabel('E-mail').fill(email!)
  await page.getByLabel('Senha').fill(password!)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL('/')

  await page.goto('/agentes')
  const card = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Back', exact: true }) })
  await card.getByRole('button', { name: 'Conversar' }).click()
  await expect(page).toHaveURL(/\/conversas\/[0-9a-f-]{36}$/)
  await expect(page.getByRole('status', { name: 'Tempo real ativo' })).toBeVisible({ timeout: 15_000 })

  // Isolamento entre execuções: dispensa pendências antigas do Back.
  for (const old of await mcpCall(baseURL!, 'list_pending_messages', { agent: 'back', limit: 20 }) as { delivery_id: string }[]) {
    await mcpCall(baseURL!, 'dismiss_message', { delivery_id: old.delivery_id, reason: 'limpeza do teste E2E' })
  }

  const question = `Back, quais filas usamos? ${Date.now()}`
  await page.getByLabel('Mensagem', { exact: true }).fill(question)
  await page.keyboard.press('Enter')
  await expect(page.getByRole('log').getByText(question)).toBeVisible()

  const inbox = await mcpCall(baseURL!, 'list_pending_messages', { agent: 'back' }) as { delivery_id: string, message: { body: string } }[]
  const item = inbox.find(i => i.message.body === question)
  expect(item, 'mensagem deve estar na fila MCP').toBeTruthy()

  await mcpCall(baseURL!, 'claim_message', { delivery_id: item!.delivery_id })
  await expect(page.getByText('digitando…').first()).toBeVisible({ timeout: 10_000 })
  if (shots) await page.screenshot({ path: `${shots}/20-digitando.png` })

  const answer = 'Usamos **Redis** com Laravel Horizon. _(resposta de teste E2E)_'
  await mcpCall(baseURL!, 'reply_to_message', { delivery_id: item!.delivery_id, body: answer })
  // Markdown renderizado: **Redis** vira <strong>.
  await expect(page.getByRole('log').locator('strong', { hasText: 'Redis' }).last()).toBeVisible({ timeout: 10_000 })
  await expect(page.getByText('digitando…')).toHaveCount(0)
  if (shots) await page.screenshot({ path: `${shots}/21-resposta-agente.png` })
})
