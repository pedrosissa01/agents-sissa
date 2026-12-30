export interface Config {
  sissaUrl: string
  token: string
  aiUrl: string
  model: string
  timeoutMs: number
}

/** Loopback, redes privadas e o host do Docker. */
export function isLocalUrl(url: string): boolean {
  const host = new URL(url).hostname.replace(/^\[|\]$/g, '')
  if (['localhost', '::1', 'host.docker.internal'].includes(host)) return true
  // Somente IPs literais: nomes como "10.exemplo.com" não contam.
  if (!/^\d{1,3}(\.\d{1,3}){3}$/.test(host)) return false
  return /^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/.test(host)
}

export function loadConfig(env: Record<string, string | undefined>): Config {
  const required = (name: string) => {
    const value = env[name]?.trim()
    if (!value) throw new Error(`Defina ${name} (veja apps/agent-runner/.env.example).`)
    return value
  }
  const clean = (url: string) => url.replace(/\/+$/, '')

  const aiUrl = clean(env.LOCAL_AI_URL?.trim() || 'http://localhost:11434/v1')
  if (env.LOCAL_AI_ALLOW_REMOTE !== 'true' && !isLocalUrl(aiUrl)) {
    throw new Error(`LOCAL_AI_URL (${aiUrl}) não é um endereço local. Para permitir, defina LOCAL_AI_ALLOW_REMOTE=true: as conversas serão enviadas para esse servidor.`)
  }

  const seconds = Number(env.LOCAL_AI_TIMEOUT_S || 300)
  if (!Number.isFinite(seconds) || seconds <= 0) throw new Error('LOCAL_AI_TIMEOUT_S deve ser um número positivo.')

  return {
    sissaUrl: clean(env.SISSA_URL?.trim() || 'http://localhost:8090'),
    token: required('SISSA_TOKEN'),
    aiUrl,
    model: required('LOCAL_AI_MODEL'),
    timeoutMs: seconds * 1000,
  }
}
