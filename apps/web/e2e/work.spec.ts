import { expect, test, type Page } from '@playwright/test'

const email = process.env.E2E_EMAIL
const password = process.env.E2E_PASSWORD
const mcpToken = process.env.E2E_MCP_TOKEN
const shots = process.env.E2E_SCREENSHOTS_DIR
const projectSlug = process.env.E2E_PROJECT_SLUG

test.skip(!email || !password || !mcpToken || !projectSlug, 'Defina E2E_EMAIL, E2E_PASSWORD, E2E_MCP_TOKEN e E2E_PROJECT_SLUG')

async function mcp(baseURL: string, name: string, args: Record<string, unknown>) {
  const res = await fetch(`${baseURL}/mcp`, {
    method: 'POST',
    headers: { 'Authorization': `Bearer ${mcpToken}`, 'Content-Type': 'application/json', 'Accept': 'application/json, text/event-stream' },
    body: JSON.stringify({ jsonrpc: '2.0', id: Date.now(), method: 'tools/call', params: { name, arguments: args } }),
  })
  const json = await res.json() as { result: { content: { text: string }[], isError?: boolean } }
  if (json.result.isError) throw new Error(json.result.content[0]!.text)
  return JSON.parse(json.result.content[0]!.text)
}

async function login(page: Page) {
  await page.goto('/login')
  await page.getByLabel('E-mail').fill(email!)
  await page.getByLabel('Senha').fill(password!)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL('/')
}

test('tarefas: criar, kanban, detalhe, critérios e agente via MCP em tempo real', async ({ page, baseURL }) => {
  await login(page)
  await page.goto('/tarefas?nova=1')
  const dialog = page.getByRole('dialog')
  await dialog.getByRole('combobox').first().click()
  await page.getByRole('option', { name: /E2E/ }).click()
  const title = `Revisar checkout ${Date.now()}`
  await dialog.getByLabel('Título').fill(title)
  await dialog.getByRole('button', { name: 'Criar tarefa' }).click()

  // Abre o detalhe automaticamente.
  await expect(page.getByRole('heading', { name: title })).toBeVisible()
  await page.getByPlaceholder('Novo critério').fill('Botão acessível por teclado')
  await page.keyboard.press('Enter')
  await expect(page.getByLabel('Botão acessível por teclado')).toBeVisible()
  await page.getByPlaceholder(/Comentar/).fill('Priorizar mobile')
  await page.keyboard.press('Enter')
  await expect(page.getByText('Priorizar mobile')).toBeVisible()
  await page.keyboard.press('Escape')

  // Agente cria tarefa via MCP → aparece no kanban sem recarregar.
  const agentTask = await mcp(baseURL!, 'create_task', { agent: 'back', project: projectSlug, title: `Endpoint de pagamento ${Date.now()}`, assignee: 'back' })
  await expect(page.getByText(agentTask.title)).toBeVisible({ timeout: 10_000 })
  await mcp(baseURL!, 'claim_task', { task: agentTask.identifier, agent: 'back' })
  const running = page.locator('section[aria-label="Em execução"]')
  await expect(running.getByText(agentTask.title)).toBeVisible({ timeout: 10_000 })
  if (shots) await page.screenshot({ path: `${shots}/30-kanban.png` })

  await running.getByText(agentTask.title).click()
  await expect(page.getByText('Back', { exact: true }).first()).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/31-detalhe-tarefa.png` })
})

test('aprovações: agente solicita, humano aprova, agente confirma o payload exato', async ({ page, baseURL }) => {
  await login(page)
  const task = await mcp(baseURL!, 'create_task', { agent: 'back', project: projectSlug, title: `Deploy ${Date.now()}`, assignee: 'back' })
  const approval = await mcp(baseURL!, 'request_approval', {
    agent: 'back', action: 'deploy', title: `Deploy ${task.identifier} em produção`, justification: 'Release com **correções** de checkout.',
    task: task.identifier, affected_resources: ['api.acme.app'], risks: ['Indisponibilidade de 30s'], payload: { env: 'production', version: '2.4.0' },
  })

  await page.goto('/aprovacoes')
  const card = page.locator(`[data-approval-id="${approval.id}"]`)
  await expect(page.getByRole('heading', { name: approval.title })).toBeVisible()
  await expect(page.getByText('Indisponibilidade de 30s')).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/32-aprovacao.png`, fullPage: true })
  page.once('dialog', d => d.accept())
  await card.getByRole('button', { name: 'Aprovar' }).click()
  await expect(page.getByText('Aprovada').first()).toBeVisible()

  await expect(mcp(baseURL!, 'confirm_approved_action', { approval_id: approval.id, agent: 'back', payload: { env: 'production', version: '9.9.9' } })).rejects.toThrow(/difere/)
  const ok = await mcp(baseURL!, 'confirm_approved_action', { approval_id: approval.id, agent: 'back', payload: { version: '2.4.0', env: 'production' } })
  expect(ok.authorized).toBe(true)
})

test('chat: anexar arquivo e criar tarefa a partir da mensagem', async ({ page }) => {
  await login(page)
  await page.goto('/agentes')
  await page.locator('article').filter({ has: page.getByRole('heading', { name: 'Back', exact: true }) }).getByRole('button', { name: 'Conversar' }).click()
  await expect(page).toHaveURL(/\/conversas\//)

  await page.locator('input[type=file]').setInputFiles({ name: 'requisitos.md', mimeType: 'text/markdown', buffer: Buffer.from('# Requisitos\n- PIX') })
  const log = page.getByRole('log')
  await expect(log.getByText('requisitos.md').last()).toBeVisible({ timeout: 10_000 })

  const text = `Implementar webhook do PIX ${Date.now()}`
  await page.getByLabel('Mensagem', { exact: true }).fill(text)
  await page.keyboard.press('Enter')
  const bubble = log.locator('.group').filter({ hasText: text }).last()
  await bubble.hover()
  await bubble.getByRole('button', { name: 'Criar tarefa a partir da mensagem' }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByLabel('Título')).toHaveValue(text)
  await dialog.getByRole('combobox').first().click()
  await page.getByRole('option', { name: /E2E/ }).click()
  await dialog.getByRole('button', { name: 'Criar tarefa' }).click()
  await expect(page).toHaveURL(/\/tarefas\?t=/)
  await expect(page.getByRole('heading', { name: text })).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/33-tarefa-da-mensagem.png` })
})
