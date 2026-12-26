/** Proprietários e administradores gerenciam agentes, projetos e integrações (validado também no backend). */
export function useCanManage() {
  const { user } = useAuth()
  return computed(() => ['owner', 'admin'].includes(user.value?.current_organization?.role ?? ''))
}

/** Extrai a primeira mensagem de validação de um erro da API. */
export function apiErrorMessage(e: unknown, fallback = 'Não foi possível concluir a ação.'): string {
  const data = (e as { data?: { message?: string, errors?: Record<string, string[]> } }).data
  const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined
  return first ?? data?.message ?? fallback
}
