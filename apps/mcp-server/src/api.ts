/**
 * Cliente da API Laravel (/api/mcp). O token do usuário (Bearer) é repassado
 * sem modificação: autenticação, escopo e auditoria acontecem no backend.
 */
export class ApiError extends Error {
  constructor(public readonly status: number, message: string) {
    super(message)
  }
}

export interface SissaApi {
  get<T = unknown>(path: string, query?: Record<string, string | number | undefined>, timeoutMs?: number): Promise<T>
  post<T = unknown>(path: string, body?: unknown): Promise<T>
  put<T = unknown>(path: string, body?: unknown): Promise<T>
}

export class HttpSissaApi implements SissaApi {
  constructor(private readonly baseUrl: string, private readonly token: string, private readonly fetchImpl: typeof fetch = fetch) {}

  get<T>(path: string, query?: Record<string, string | number | undefined>, timeoutMs?: number): Promise<T> {
    const params = new URLSearchParams()
    for (const [k, v] of Object.entries(query ?? {})) if (v !== undefined && v !== '') params.set(k, String(v))
    const qs = params.toString()
    return this.request<T>('GET', qs ? `${path}?${qs}` : path, undefined, timeoutMs)
  }

  post<T>(path: string, body?: unknown): Promise<T> {
    return this.request<T>('POST', path, body)
  }

  put<T>(path: string, body?: unknown): Promise<T> {
    return this.request<T>('PUT', path, body)
  }

  private async request<T>(method: string, path: string, body?: unknown, timeoutMs = 20_000): Promise<T> {
    const res = await this.fetchImpl(`${this.baseUrl}/api/mcp${path}`, {
      method,
      headers: {
        'Accept': 'application/json',
        'Authorization': `Bearer ${this.token}`,
        ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      },
      body: body !== undefined ? JSON.stringify(body) : undefined,
      signal: AbortSignal.timeout(timeoutMs),
    })

    const text = await res.text()
    let json: unknown = null
    try {
      json = text ? JSON.parse(text) : null
    }
    catch {
      // corpo não-JSON
    }

    if (!res.ok) {
      const data = json as { message?: string, errors?: Record<string, string[]> } | null
      const detail = data?.errors ? Object.values(data.errors).flat()[0] : undefined
      throw new ApiError(res.status, detail ?? data?.message ?? `Erro HTTP ${res.status}`)
    }

    return ((json as { data?: T } | null)?.data ?? json) as T
  }
}
