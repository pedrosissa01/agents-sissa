import type { ApiItem, User } from '@sissa/contracts'

export function useAuth() {
  const user = useState<User | null>('auth:user', () => null)
  const resolved = useState<boolean>('auth:resolved', () => false)
  const { $api } = useNuxtApp()

  async function fetchUser(): Promise<User | null> {
    try {
      const res = await $api<ApiItem<User>>('/api/auth/me')
      user.value = res.data
    }
    catch {
      user.value = null
    }
    resolved.value = true
    return user.value
  }

  async function login(email: string, password: string, remember = false): Promise<void> {
    await $api('/sanctum/csrf-cookie')
    await $api('/api/auth/login', {
      method: 'POST',
      body: { email, password, remember },
    })
    // /me passa pelo middleware de organização (resolve e valida a organização atual).
    await fetchUser()
  }

  async function logout(): Promise<void> {
    try {
      await $api('/api/auth/logout', { method: 'POST' })
    }
    finally {
      user.value = null
      useRealtime().disconnect()
      await navigateTo('/login')
    }
  }

  return { user, resolved, fetchUser, login, logout }
}
