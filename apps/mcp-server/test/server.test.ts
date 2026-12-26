import { Client } from '@modelcontextprotocol/sdk/client/index.js'
import { InMemoryTransport } from '@modelcontextprotocol/sdk/inMemory.js'
import { describe, expect, it, vi } from 'vitest'
import { ApiError, HttpSissaApi, type SissaApi } from '../src/api.js'
import { buildServer } from '../src/server.js'

async function connect(api: SissaApi) {
  const server = buildServer(api)
  const [clientT, serverT] = InMemoryTransport.createLinkedPair()
  await server.connect(serverT)
  const client = new Client({ name: 'test', version: '1.0.0' })
  await client.connect(clientT)
  return client
}

function fakeApi(overrides: Partial<SissaApi> = {}): SissaApi {
  return {
    get: vi.fn(async () => ({ ok: true })),
    post: vi.fn(async () => ({ ok: true })),
    put: vi.fn(async () => ({ ok: true })),
    ...overrides,
  } as SissaApi
}

const text = (r: unknown) => ((r as { content: { text: string }[] }).content[0]!.text)

describe('servidor MCP', () => {
  it('expõe as ferramentas, prompts e instruções esperadas', async () => {
    const client = await connect(fakeApi())
    const tools = (await client.listTools()).tools.map(t => t.name).sort()
    expect(tools).toEqual([
      'add_task_comment', 'claim_message', 'claim_task', 'complete_command', 'complete_task', 'confirm_approved_action', 'create_document', 'create_plan', 'create_subtask', 'create_task',
      'dismiss_message', 'fail_task', 'get_agent_context', 'get_agent_memory', 'get_approval_status', 'get_artifact', 'get_command', 'get_conversation_history',
      'get_document', 'get_project_context', 'get_project_memory', 'get_task', 'get_workflow', 'list_agents', 'list_pending_commands', 'list_pending_messages', 'list_projects', 'list_tasks',
      'register_activity', 'reply_to_message', 'report_task_progress', 'report_workflow_progress', 'request_approval', 'save_agent_memory', 'save_project_memory',
      'search_knowledge', 'search_memory', 'send_agent_message', 'update_agent_status', 'update_document', 'update_task_status', 'upload_artifact', 'wait_for_messages', 'whoami',
    ])
    const prompts = (await client.listPrompts()).prompts.map(p => p.name).sort()
    expect(prompts).toEqual(['agir_como', 'atender_mensagens', 'orquestrar', 'plantao', 'trabalhar_tarefas'])
    expect(client.getInstructions()).toContain('Sissa Agents')
  })

  it('encaminha chamadas para os endpoints corretos', async () => {
    const api = fakeApi()
    const client = await connect(api)
    const id = '0195f3a2-1111-7000-8000-000000000001'

    await client.callTool({ name: 'list_pending_messages', arguments: { agent: 'front', limit: 5 } })
    expect(api.get).toHaveBeenCalledWith('/inbox', { agent: 'front', limit: 5 })

    await client.callTool({ name: 'reply_to_message', arguments: { delivery_id: id, body: 'Olá' } })
    expect(api.post).toHaveBeenCalledWith(`/deliveries/${id}/reply`, { body: 'Olá' })

    await client.callTool({ name: 'get_project_context', arguments: { project: 'acme', agent: 'back' } })
    expect(api.get).toHaveBeenCalledWith('/projects/acme/context', { agent: 'back' })

    await client.callTool({ name: 'list_tasks', arguments: { agent: 'back', status: ['pending', 'running'] } })
    expect(api.get).toHaveBeenCalledWith('/tasks', { project: undefined, agent: 'back', limit: undefined, 'status[0]': 'pending', 'status[1]': 'running' })

    await client.callTool({ name: 'wait_for_messages', arguments: { timeout_seconds: 5 } })
    expect(api.get).toHaveBeenCalledWith('/inbox/wait', { agent: undefined, timeout: 5 }, 15_000)

    await client.callTool({ name: 'complete_task', arguments: { task: 'ACM-3', agent: 'back', result: 'ok' } })
    expect(api.post).toHaveBeenCalledWith('/tasks/ACM-3/complete', { agent: 'back', result: 'ok' })
  })

  it('valida entradas antes de chamar a API', async () => {
    const api = fakeApi()
    const client = await connect(api)
    const result = await client.callTool({ name: 'claim_message', arguments: { delivery_id: 'nao-e-uuid' } })
    expect(result.isError).toBe(true)
    expect(api.post).not.toHaveBeenCalled()
  })

  it('converte erros da API em resultados isError legíveis', async () => {
    const client = await connect(fakeApi({ post: vi.fn(async () => { throw new ApiError(423, 'Kill switch ativo') }) }))
    const result = await client.callTool({ name: 'claim_message', arguments: { delivery_id: '0195f3a2-1111-7000-8000-000000000001' } })
    expect(result.isError).toBe(true)
    expect(text(result)).toBe('Bloqueado: Kill switch ativo')
  })

  it('prompt atender_mensagens descreve o fluxo completo', async () => {
    const client = await connect(fakeApi())
    const prompt = await client.getPrompt({ name: 'atender_mensagens', arguments: { agente: 'front' } })
    const body = (prompt.messages[0]!.content as { text: string }).text
    for (const step of ['claim_message', 'get_agent_context', 'reply_to_message', 'dismiss_message']) expect(body).toContain(step)
  })
})

describe('HttpSissaApi', () => {
  it('envia o Bearer token e desembrulha { data }', async () => {
    const fetchMock = vi.fn(async () => new Response(JSON.stringify({ data: { x: 1 } }), { status: 200 }))
    const api = new HttpSissaApi('http://api', 'tok', fetchMock as unknown as typeof fetch)
    expect(await api.get('/whoami', { a: 1, b: undefined })).toEqual({ x: 1 })
    const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit]
    expect(url).toBe('http://api/api/mcp/whoami?a=1')
    expect((init.headers as Record<string, string>).Authorization).toBe('Bearer tok')
  })

  it('propaga mensagens de validação do Laravel', async () => {
    const fetchMock = vi.fn(async () => new Response(JSON.stringify({ message: 'x', errors: { body: ['A resposta é obrigatória.'] } }), { status: 422 }))
    const api = new HttpSissaApi('http://api', 'tok', fetchMock as unknown as typeof fetch)
    await expect(api.post('/deliveries/1/reply', {})).rejects.toMatchObject({ status: 422, message: 'A resposta é obrigatória.' })
  })
})
