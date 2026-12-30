import { describe, expect, it, vi } from 'vitest'
import { HttpError, type Model, type Sissa } from '../src/clients.js'
import { isLocalUrl, loadConfig } from '../src/config.js'
import { buildPrompt, cleanReply, type Delivery, runRound } from '../src/worker.js'

const delivery: Delivery = {
  delivery_id: 'd1',
  agent: { slug: 'back', name: 'Back' },
  message: { from: 'Ana', sender_type: 'user', body: 'Tudo certo?' },
  recent_history: [
    { from: 'Ana', sender_type: 'user', body: 'Oi' },
    { from: 'Back', sender_type: 'agent', body: 'Olá' },
    { from: 'Front', sender_type: 'agent', body: 'Também estou aqui' },
  ],
}
const context = { system_prompt: 'Você é Back.', instructions: null, personality: null }

function fakeSissa() {
  const posts: [string, unknown][] = []
  const sissa: Sissa = {
    get: async <T>(path: string) => (path.startsWith('/inbox') ? [delivery] : context) as T,
    post: async <T>(path: string, body?: unknown) => {
      posts.push([path, body])
      return delivery as T
    },
  }
  return { sissa, posts }
}

const model = (reply: () => Promise<string>, available = true): Model => ({ isAvailable: async () => available, complete: reply })

describe('configuração', () => {
  it('aceita somente endereços locais por padrão', () => {
    expect(isLocalUrl('http://localhost:11434/v1')).toBe(true)
    expect(isLocalUrl('http://192.168.0.10:1234/v1')).toBe(true)
    expect(isLocalUrl('https://api.openai.com/v1')).toBe(false)
    expect(isLocalUrl('https://10.example.com/v1')).toBe(false)
    const env = { SISSA_TOKEN: 't', LOCAL_AI_MODEL: 'm', LOCAL_AI_URL: 'https://api.openai.com/v1' }
    expect(() => loadConfig(env)).toThrow('não é um endereço local')
    expect(loadConfig({ ...env, LOCAL_AI_ALLOW_REMOTE: 'true' }).aiUrl).toBe(env.LOCAL_AI_URL)
  })
})

describe('prompt', () => {
  it('separa as falas do próprio agente e alterna os papéis', () => {
    const messages = buildPrompt(delivery, context)
    expect(messages.map(m => m.role)).toEqual(['system', 'user', 'assistant', 'user'])
    expect(messages[3]!.content).toBe('Front: Também estou aqui\n\nAna: Tudo certo?')
  })

  it('remove o raciocínio da resposta', () => {
    expect(cleanReply('<think>hmm</think>\nPronto')).toBe('Pronto')
  })
})

describe('rodada', () => {
  it('assume e responde', async () => {
    const { sissa, posts } = fakeSissa()
    await runRound(sissa, model(async () => 'Tudo certo.'), () => {})
    expect(posts).toEqual([['/deliveries/d1/claim', undefined], ['/deliveries/d1/reply', { body: 'Tudo certo.' }]])
  })

  it('não publica nada quando o modelo falha ou devolve vazio', async () => {
    for (const reply of [async () => '', async () => { throw new Error('caiu') }]) {
      const { sissa, posts } = fakeSissa()
      const log = vi.fn()
      await runRound(sissa, model(reply), log)
      expect(posts.map(p => p[0])).toEqual(['/deliveries/d1/claim'])
      expect(log).toHaveBeenCalledWith(expect.stringContaining('Falha'))
    }
  })

  it('não consulta a fila sem o modelo', async () => {
    const get = vi.fn()
    expect(await runRound({ get, post: vi.fn() }, model(async () => 'x', false), () => {})).toBe('model_unavailable')
    expect(get).not.toHaveBeenCalled()
  })

  it('propaga token recusado', async () => {
    const { sissa } = fakeSissa()
    sissa.post = async () => { throw new HttpError(401, 'não') }
    await expect(runRound(sissa, model(async () => 'x'), () => {})).rejects.toThrow(HttpError)
  })
})
