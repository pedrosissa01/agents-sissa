/**
 * Cliente HTTP da API (mesma origem). Autenticação Sanctum SPA:
 * cookie de sessão + cabeçalho X-XSRF-TOKEN lido do cookie XSRF-TOKEN.
 */
function readXsrfToken(): string | null {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)
  return match?.[1] ? decodeURIComponent(match[1]) : null
}

export default defineNuxtPlugin(() => {
  const api = $fetch.create({
    credentials: 'include',
    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    onRequest({ options }) {
      const token = readXsrfToken()
      if (token) {
        const headers = new Headers(options.headers)
        headers.set('X-XSRF-TOKEN', token)
        options.headers = headers
      }
    },
    async onResponseError({ response, request }) {
      const url = typeof request === 'string' ? request : request.url
      if (response.status === 401 && !url.includes('/api/auth/')) {
        // Sessão expirada: encerra o WebSocket (assinaturas existentes não são reautorizadas).
        useState('auth:user').value = null
        useRealtime().disconnect()
        await navigateTo('/login')
      }
      else if (response.status === 419) {
        // Token CSRF expirado: renova o cookie para que a próxima tentativa funcione.
        await $fetch('/sanctum/csrf-cookie', { credentials: 'include' }).catch(() => {})
      }
    },
  })

  return { provide: { api } }
})
