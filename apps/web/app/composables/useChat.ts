import type { ApiItem, ChatMessage, Conversation } from '@sissa/contracts'
import { REALTIME_EVENTS } from '@sissa/contracts'

interface MessagePage { data: ChatMessage[], meta: { has_more: boolean } }

/** Mensagens de uma conversa: histórico paginado para trás + novas em tempo real. */
export function useChat(conversationId: Ref<string>) {
  const { $api } = useNuxtApp()
  const realtime = useRealtime()

  const conversation = ref<Conversation | null>(null)
  const messages = ref<ChatMessage[]>([])
  const hasMore = ref(false)
  const loading = ref(true)
  const loadingOlder = ref(false)
  const error = ref<string | null>(null)
  const sending = ref(false)

  async function load() {
    loading.value = true
    error.value = null
    try {
      const [conv, page] = await Promise.all([
        $api<ApiItem<Conversation>>(`/api/conversations/${conversationId.value}`),
        $api<MessagePage>(`/api/conversations/${conversationId.value}/messages`),
      ])
      conversation.value = conv.data
      messages.value = page.data
      hasMore.value = page.meta.has_more
      markRead()
    }
    catch (e: unknown) {
      const status = (e as { status?: number }).status
      error.value = status === 404 || status === 403 ? 'Conversa não encontrada.' : 'Não foi possível carregar a conversa.'
    }
    finally {
      loading.value = false
    }
  }

  async function loadOlder() {
    if (!hasMore.value || loadingOlder.value || !messages.value.length) return
    loadingOlder.value = true
    try {
      const page = await $api<MessagePage>(`/api/conversations/${conversationId.value}/messages`, { query: { before: messages.value[0]!.id } })
      messages.value = [...page.data, ...messages.value]
      hasMore.value = page.meta.has_more
    }
    finally {
      loadingOlder.value = false
    }
  }

  function append(message: ChatMessage) {
    if (message.conversation_id !== conversationId.value) return
    if (messages.value.some(m => m.id === message.id)) return
    messages.value = [...messages.value, message]
  }

  async function send(body: string, replyToId?: string | null) {
    sending.value = true
    try {
      const res = await $api<ApiItem<ChatMessage>>(`/api/conversations/${conversationId.value}/messages`, {
        method: 'POST',
        body: { body, reply_to_id: replyToId ?? null },
      })
      append(res.data)
    }
    finally {
      sending.value = false
    }
  }

  function markRead() {
    $api(`/api/conversations/${conversationId.value}/read`, { method: 'POST' }).catch(() => {})
  }

  async function refreshConversation() {
    const conv = await $api<ApiItem<Conversation>>(`/api/conversations/${conversationId.value}`)
    conversation.value = conv.data
  }

  useUserChannel<{ message: ChatMessage }>(REALTIME_EVENTS.messageCreated, ({ message }) => {
    if (message.conversation_id !== conversationId.value) return
    append(message)
    markRead()
  })
  useUserChannel<{ message: ChatMessage }>(REALTIME_EVENTS.messageUpdated, ({ message }) => {
    if (message.conversation_id !== conversationId.value) return
    messages.value = messages.value.map(m => (m.id === message.id ? message : m))
  })
  useUserChannel<{ conversation_id: string }>(REALTIME_EVENTS.conversationUpdated, ({ conversation_id }) => {
    if (conversation_id === conversationId.value) refreshConversation()
  })
  realtime.onReconnect(() => load())

  watch(conversationId, () => load(), { immediate: true })

  /** Agentes que assumiram mensagens desta conversa (Claude Code está redigindo). */
  const typing = computed(() => messages.value
    .flatMap(m => m.deliveries ?? [])
    .filter(d => d.status === 'claimed')
    .map(d => d.agent_name)
    .filter((n): n is string => !!n))

  return { typing, conversation, messages, hasMore, loading, loadingOlder, error, sending, loadOlder, send, refreshConversation }
}
