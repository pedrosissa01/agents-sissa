// Protege todas as rotas, exceto as marcadas com definePageMeta({ public: true }).
export default defineNuxtRouteMiddleware(async (to) => {
  const { user, resolved, fetchUser } = useAuth()
  if (!resolved.value) await fetchUser()

  if (to.meta.public) {
    if (user.value && to.path === '/login') return navigateTo('/')
    return
  }
  if (!user.value) {
    return navigateTo({ path: '/login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : undefined })
  }
})
