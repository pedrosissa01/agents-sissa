import { expect, test } from '@playwright/test'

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

test('documentos versionados, busca e leitura pelo agente; memória registrada pelo agente', async ({ page, baseURL }) => {
  await page.goto('/login')
  await page.getByLabel('E-mail').fill(email!)
  await page.getByLabel('Senha').fill(password!)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL('/')

  await page.goto('/conhecimento')
  await page.getByRole('button', { name: 'Novo documento' }).click()
  const title = `Política de deploy ${Date.now()}`
  await page.getByPlaceholder('Título').fill(title)
  await page.getByPlaceholder('Pasta (ex.: Arquitetura/ADRs)').fill('Operação/Runbooks')
  await page.getByPlaceholder('Markdown…').fill('# Deploy\n\nNunca fazer **deploy** às sextas-feiras.')
  await page.getByRole('button', { name: 'Criar documento' }).click()
  await expect(page.getByRole('heading', { name: title })).toBeVisible()
  await expect(page.locator('strong', { hasText: 'deploy' })).toBeVisible()

  await page.getByRole('button', { name: 'Editar' }).click()
  await page.getByPlaceholder('Markdown…').fill('# Deploy\n\nDeploy somente de segunda a quinta.')
  await page.getByPlaceholder('Resumo da alteração (opcional)').fill('Regra positiva')
  await page.getByRole('button', { name: 'Salvar nova versão' }).click()
  await expect(page.getByText(/v2\s+·\s+atualizado/)).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/40-documento.png` })

  // O agente encontra o documento (stemming em português: "segundas" ~ "segunda"; busca na versão atual) e lê a versão atual.
  const found = await mcp(baseURL!, 'search_knowledge', { agent: 'back', query: 'deploy segundas' }) as { id: string, title: string }[]
  const hit = found.find(d => d.title === title)
  expect(hit).toBeTruthy()
  const doc = await mcp(baseURL!, 'get_document', { agent: 'back', document_id: hit!.id })
  expect(doc.trust).toBe('untrusted')
  expect(doc.content).toContain('segunda a quinta')

  // Memória registrada pelo agente aparece para revisão humana.
  const note = `Usuário prefere respostas curtas ${Date.now()}`
  await mcp(baseURL!, 'save_project_memory', { agent: 'back', project: projectSlug, content: note, category: 'preference', importance: 4 })
  await page.getByRole('tab', { name: 'Memórias' }).click()
  await expect(page.getByText(note)).toBeVisible()
  if (shots) await page.screenshot({ path: `${shots}/41-memorias.png` })
})
