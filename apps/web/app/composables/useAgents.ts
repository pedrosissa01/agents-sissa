import type { Agent, ApiCollection } from '@sissa/contracts'

export function useAgents() {
  const { $api } = useNuxtApp()
  return useAsyncData('agents', () => $api<ApiCollection<Agent>>('/api/agents').then(r => r.data), {
    server: false,
    default: () => [] as Agent[],
  })
}

/** Abre (ou cria) a conversa direta com o agente e navega até ela. */
export async function openDirectConversation(agentId: string) {
  const { $api } = useNuxtApp()
  const res = await $api<{ data: { id: string } }>(`/api/conversations/direct/${agentId}`, { method: 'POST' })
  await refreshNuxtData('conversations')
  return navigateTo(`/conversas/${res.data.id}`)
}
