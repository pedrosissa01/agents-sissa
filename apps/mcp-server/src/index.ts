import { createHash } from 'node:crypto'
import { createServer, type IncomingMessage, type ServerResponse } from 'node:http'
import { StreamableHTTPServerTransport } from '@modelcontextprotocol/sdk/server/streamableHttp.js'
import { ApiError, HttpSissaApi } from './api.js'
import { buildServer } from './server.js'

/**
 * Servidor MCP da Sissa Agents — Streamable HTTP, sem estado (uma instância de
 * servidor/transporte por requisição). Autenticação: Bearer token emitido na
 * interface (Servidores MCP), validado pela API Laravel.
 */
const PORT = Number(process.env.PORT ?? 3100)
const API_BASE_URL = (process.env.SISSA_API_URL ?? 'http://nginx:8080').replace(/\/$/, '')
const ALLOWED_HOSTS = (process.env.MCP_ALLOWED_HOSTS ?? 'localhost:8090,127.0.0.1:8090').split(',').map(h => h.trim()).filter(Boolean)
const MAX_BODY = 1_000_000

// Cache curto de validação de token (evita uma chamada extra a cada requisição).
const validTokens = new Map<string, number>()
const TOKEN_CACHE_MS = 60_000

function log(level: 'info' | 'warn' | 'error', message: string, extra: Record<string, unknown> = {}) {
  process.stderr.write(`${JSON.stringify({ level, message, service: 'mcp-server', time: new Date().toISOString(), ...extra })}\n`)
}

function json(res: ServerResponse, status: number, body: unknown, headers: Record<string, string> = {}) {
  res.writeHead(status, { 'Content-Type': 'application/json', ...headers })
  res.end(JSON.stringify(body))
}

function rpcError(res: ServerResponse, status: number, message: string) {
  json(res, status, { jsonrpc: '2.0', error: { code: -32001, message }, id: null }, status === 401 ? { 'WWW-Authenticate': 'Bearer realm="sissa-agents"' } : {})
}

async function readBody(req: IncomingMessage): Promise<unknown> {
  const chunks: Buffer[] = []
  let size = 0
  for await (const chunk of req) {
    size += (chunk as Buffer).length
    if (size > MAX_BODY) throw new Error('payload_too_large')
    chunks.push(chunk as Buffer)
  }
  const raw = Buffer.concat(chunks).toString('utf8')
  return raw ? JSON.parse(raw) : undefined
}

async function authorize(token: string): Promise<boolean> {
  const key = createHash('sha256').update(token).digest('hex')
  const until = validTokens.get(key)
  if (until && until > Date.now()) return true
  try {
    await new HttpSissaApi(API_BASE_URL, token).get('/whoami')
    validTokens.set(key, Date.now() + TOKEN_CACHE_MS)
    return true
  }
  catch (e) {
    validTokens.delete(key)
    if (e instanceof ApiError && (e.status === 401 || e.status === 403)) return false
    throw e
  }
}

const http = createServer(async (req, res) => {
  const url = new URL(req.url ?? '/', 'http://internal')

  if (url.pathname === '/health') return json(res, 200, { status: 'ok' })
  if (url.pathname !== '/mcp') return json(res, 404, { error: 'not_found' })

  // Modo sem estado: sem sessões SSE de longa duração (GET) nem DELETE de sessão.
  if (req.method !== 'POST') return json(res, 405, { jsonrpc: '2.0', error: { code: -32000, message: 'Method not allowed.' }, id: null }, { Allow: 'POST' })

  const auth = req.headers.authorization ?? ''
  const token = auth.startsWith('Bearer ') ? auth.slice(7).trim() : ''
  if (!token) return rpcError(res, 401, 'Token ausente. Envie "Authorization: Bearer <token>" (crie em Servidores MCP).')

  try {
    if (!(await authorize(token))) return rpcError(res, 401, 'Token inválido, expirado ou revogado.')

    const body = await readBody(req)
    const server = buildServer(new HttpSissaApi(API_BASE_URL, token))
    const transport = new StreamableHTTPServerTransport({
      sessionIdGenerator: undefined,
      enableJsonResponse: true,
      enableDnsRebindingProtection: true,
      allowedHosts: ALLOWED_HOSTS,
    })
    res.on('close', () => {
      void transport.close()
      void server.close()
    })
    await server.connect(transport)
    await transport.handleRequest(req, res, body)
  }
  catch (e) {
    if (e instanceof Error && e.message === 'payload_too_large') return rpcError(res, 413, 'Requisição muito grande.')
    if (e instanceof SyntaxError) return rpcError(res, 400, 'JSON inválido.')
    log('error', 'mcp_request_failed', { error: e instanceof Error ? e.message : String(e) })
    if (!res.headersSent) rpcError(res, 502, 'Falha ao contatar a API da Sissa Agents.')
  }
})

http.listen(PORT, '0.0.0.0', () => log('info', 'listening', { port: PORT, api: API_BASE_URL, allowedHosts: ALLOWED_HOSTS }))

for (const signal of ['SIGINT', 'SIGTERM'] as const) {
  process.on(signal, () => http.close(() => process.exit(0)))
}
