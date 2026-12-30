import type { Config } from './config.js'

export class HttpError extends Error {
  constructor(public readonly status: number, message: string) {
    super(message)
  }
}

export interface ChatMessage {
  role: 'system' | 'user' | 'assistant'
  content: string
}

export interface Sissa {
  get<T>(path: string, timeoutMs?: number): Promise<T>
  post<T>(path: string, body?: unknown): Promise<T>
}

export interface Model {
  isAvailable(): Promise<boolean>
  complete(messages: ChatMessage[]): Promise<string>
}

async function request<T>(url: string, init: RequestInit, timeoutMs: number): Promise<T> {
  // Sem redirecionamentos: impede que o token ou as conversas saiam para outro endereço.
  const res = await fetch(url, { ...init, redirect: 'error', signal: AbortSignal.timeout(timeoutMs) })
  if (!res.ok) throw new HttpError(res.status, `HTTP ${res.status} em ${new URL(url).pathname}`)
  return await res.json() as T
}

export function sissaClient(config: Config): Sissa {
  const headers = {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
    'Authorization': `Bearer ${config.token}`,
    // Identifica este executor para a interface não atribuí-lo ao Claude Code.
    'X-Sissa-Client': `local-ai:${config.model}`,
  }
  const call = async <T>(method: string, path: string, body?: unknown, timeoutMs = 20_000) =>
    (await request<{ data: T }>(`${config.sissaUrl}/api/mcp${path}`, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) }, timeoutMs)).data

  return {
    get: (path, timeoutMs) => call('GET', path, undefined, timeoutMs),
    post: (path, body) => call('POST', path, body ?? {}),
  }
}

export function localModel(config: Config): Model {
  return {
    async isAvailable() {
      try {
        const res = await request<{ data?: { id: string }[] }>(`${config.aiUrl}/models`, {}, 5_000)
        return (res.data ?? []).some(m => m.id === config.model || m.id === `${config.model}:latest`)
      }
      catch {
        return false
      }
    },
    async complete(messages) {
      const res = await request<{ choices?: { message?: { content?: string } }[] }>(`${config.aiUrl}/chat/completions`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ model: config.model, messages, stream: false }),
      }, config.timeoutMs)
      return res.choices?.[0]?.message?.content ?? ''
    },
  }
}
