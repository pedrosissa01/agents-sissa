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

test('Central de comando: pedido → plano do Atlas → execução → relatório', async ({ page, baseURL }) => {
  await login(page)
  await page.goto('/comando')
  const request = `Atlas, organize o lançamento do checkout ${Date.now()}`
  await page.getByPlaceholder(/Organize o lançamento/).fill(request)
  await page.getByRole('combobox').first().click()
  await page.getByRole('option', { name: 'E2E Verificação' }).click()
  await page.getByRole('button', { name: 'Enviar' }).click()
  await expect(page.getByText('Aguardando o Atlas planejar.')).toBeVisible()

  const pending = await mcp(baseURL!, 'list_pending_commands', {}) as { id: string, title: string, needs: string }[]
  const cmd = pending.find(c => request.startsWith(c.title.replace('…', '')))!
  expect(cmd.needs).toBe('create_plan')
  await mcp(baseURL!, 'create_plan', {
    command_id: cmd.id, agent: 'atlas', summary: 'Back e Front em paralelo após a especificação.',
    steps: [
      { key: 'spec', title: 'Especificar checkout', agent: 'back' },
      { key: 'api', title: 'Endpoints de pagamento', agent: 'back', depends_on: ['spec'] },
      { key: 'ui', title: 'Tela de checkout', agent: 'front', depends_on: ['spec'] },
      { key: 'go', title: 'Aprovar lançamento', requires_approval: true, depends_on: ['api', 'ui'] },
    ],
  })

  // Tempo real: o plano aparece sem recarregar.
  await expect(page.getByText('Endpoints de pagamento')).toBeVisible({ timeout: 10_000 })
  await page.getByRole('button', { name: 'Grafo' }).click()
  await expect(page.getByRole('button', { name: /Tela de checkout/ })).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/50-comando-grafo.png`, fullPage: true })

  const detail = await mcp(baseURL!, 'get_command', { command_id: cmd.id })
  const id = (key: string) => detail.steps.find((s: { key: string }) => s.key === key).identifier
  // Agente entrega → humano revisa ("done" é decisão humana) → etapas dependentes liberadas.
  const xsrf = async () => decodeURIComponent((await page.context().cookies()).find(c => c.name === 'XSRF-TOKEN')!.value)
  for (const [key, agent] of [['spec', 'back'], ['api', 'back'], ['ui', 'front']] as const) {
    await mcp(baseURL!, 'claim_task', { task: id(key), agent })
    await mcp(baseURL!, 'complete_task', { task: id(key), agent, result: `Entrega de ${key} concluída.` })
    const res = await page.request.patch(`/api/tasks/${id(key)}`, {
      data: { status: 'done' },
      headers: { 'X-XSRF-TOKEN': await xsrf(), 'Accept': 'application/json', 'Origin': baseURL!, 'Referer': `${baseURL}/tarefas` },
    })
    expect(res.ok(), `${res.status()} ${await res.text()}`).toBe(true)
  }

  // Checkpoint → aprovação humana pela interface.
  await page.goto('/aprovacoes')
  const card = page.locator('[data-approval-id]').filter({ hasText: 'Checkpoint: Aprovar lançamento' }).first()
  await expect(card).toBeVisible({ timeout: 10_000 })
  page.once('dialog', d => d.accept())
  await card.getByRole('button', { name: 'Aprovar' }).click()
  await expect(page.getByText('Aprovada').first()).toBeVisible()

  await mcp(baseURL!, 'complete_command', { command_id: cmd.id, agent: 'atlas', report: '# Relatório\n\nCheckout pronto para lançamento.' })
  await page.goto(`/comando?c=${cmd.id}`)
  await expect(page.getByRole('heading', { name: 'Relatório final' })).toBeVisible()
  await expect(page.getByText('Concluído').first()).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/51-comando-concluido.png`, fullPage: true })
})

test('Workflows: criar por formulário e executar em um projeto', async ({ page }) => {
  await login(page)
  await page.goto('/workflows')
  await page.getByRole('button', { name: 'Novo workflow' }).click()
  const name = `Correção rápida ${Date.now()}`
  await page.getByPlaceholder('Nome do workflow').fill(name)
  await page.getByLabel('Título da etapa').first().fill('Corrigir bug')
  await page.locator('select').first().selectOption('back')
  await page.getByRole('button', { name: 'Adicionar etapa' }).click()
  await page.getByLabel('Título da etapa').nth(1).fill('Revisar interface')
  await page.locator('select').nth(1).selectOption('front')
  await page.getByRole('button', { name: 'Criar' }).click()
  await expect(page.getByText('Workflow criado').first()).toBeVisible()
  await expect(page.getByRole('button', { name: /Revisar interface/ })).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/52-workflow-editor.png`, fullPage: true })

  await page.getByRole('button', { name: 'Executar' }).first().click()
  const dialog = page.getByRole('dialog')
  await dialog.getByRole('combobox').click()
  await page.getByRole('option', { name: 'E2E Verificação' }).click()
  await dialog.getByRole('button', { name: 'Executar' }).click()
  await expect(page).toHaveURL(/\/comando\?c=/)
  await expect(page.getByText('Em execução').first()).toBeVisible()
  await expect(page.getByText('Revisar interface')).toBeVisible()
})
