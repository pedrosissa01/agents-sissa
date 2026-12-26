import type { ApiCollection, ChatMessage, Conversation } from '@sissa/contracts'
import { REALTIME_EVENTS } from '@sissa/contracts'

/**
 * Lista de conversas (estilo WhatsApp): ordenada pela última mensagem e
 * atualizada em tempo real pelo canal privado do usuário.
 */
export function useConversations() {
  const { $api } = useNuxtApp()
  const { user } = useAuth()
  const route = useRoute()
  const realtime = useRealtime()

  const result = useAsyncData('conversations', () =>
    $api<ApiCollection<Conversation>>('/api/conversations').then(r => r.data), { server: false, default: () => [] as Conversation[] })

  useUserChannel<{ message: ChatMessage }>(REALTIME_EVENTS.messageCreated, ({ message }) => {
    const list = result.data.value
    const index = list.findIndex(c => c.id === message.conversation_id)
    if (index === -1) {
      result.refresh()
      return
    }
    const conversation = { ...list[index]! }
    const mine = message.sender.type === 'user' && message.sender.id === user.value?.id
    const isOpen = route.params.id === conversation.id
    conversation.last_message = { id: message.id, excerpt: message.body.slice(0, 120), sender: message.sender, created_at: message.created_at }
    conversation.last_message_at = message.created_at
    if (!mine && !isOpen && message.sender.type !== 'system') conversation.unread_count++
    result.data.value = [conversation, ...list.filter((_, i) => i !== index)]
  })

  useUserChannel(REALTIME_EVENTS.conversationUpdated, () => result.refresh())
  realtime.onReconnect(() => result.refresh())

  function markLocallyRead(id: string) {
    result.data.value = result.data.value.map(c => (c.id === id ? { ...c, unread_count: 0 } : c))
  }

  return { ...result, markLocallyRead }
}
