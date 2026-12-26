<script setup lang="ts">
import type { ChatMessage, Conversation } from '@sissa/contracts'

const route = useRoute()
const id = computed(() => String(route.params.id))
const toast = useToast()

const { typing, conversation, messages, hasMore, loading, loadingOlder, error, sending, loadOlder, send } = useChat(id)
const replyTo = ref<ChatMessage | null>(null)
const editing = ref<ChatMessage | null>(null)
const searchOpen = ref(false)
const { $api } = useNuxtApp()

// ---- Anexos ----
const uploading = ref(false)
async function onAttach(file: File) {
  uploading.value = true
  const form = new FormData()
  form.append('file', file)
  try {
    await $api(`/api/conversations/${id.value}/attachments`, { method: 'POST', body: form })
  }
  catch (e) {
    toast.add({ title: 'Não foi possível anexar', description: apiErrorMessage(e), color: 'error' })
  }
  finally {
    uploading.value = false
  }
}

// ---- Criar tarefa a partir de mensagem ----
const taskOpen = ref(false)
const taskDefaults = ref<{ title?: string, description?: string, source_message_id?: string, project_id?: string }>({})
function createTaskFrom(m: ChatMessage) {
  const plain = stripMarkdown(m.body)
  taskDefaults.value = {
    title: plain.length > 90 ? `${plain.slice(0, 87)}…` : plain,
    description: `> ${m.sender.name ?? 'Mensagem'} em ${dateTime(m.created_at)}:\n\n${m.body}`,
    source_message_id: m.id,
  }
  taskOpen.value = true
}
const infoOpen = ref(false)

watch(id, () => {
  replyTo.value = null
  infoOpen.value = false
})

useHead(() => ({ title: `${conversation.value?.title ?? 'Conversa'} · Sissa Agents` }))

async function onSend(body: string) {
  if (editing.value) {
    const target = editing.value
    editing.value = null
    try {
      const res = await $api<{ data: ChatMessage }>(`/api/conversations/${id.value}/messages/${target.id}`, { method: 'PATCH', body: { body } })
      messages.value = messages.value.map(m => (m.id === target.id ? res.data : m))
    }
    catch (e) {
      toast.add({ title: 'Não foi possível editar', description: apiErrorMessage(e), color: 'error' })
    }
    return
  }
  const reply = replyTo.value?.id
  replyTo.value = null
  try {
    await send(body, reply)
  }
  catch {
    toast.add({ title: 'Mensagem não enviada', description: 'Verifique a conexão e tente novamente.', color: 'error' })
  }
}

function onUpdated(updated: Conversation) {
  conversation.value = updated
  refreshNuxtData('conversations')
}
</script>

<template>
  <section
    class="flex flex-1 min-h-0 flex-col"
    aria-label="Chat"
  >
    <div
      v-if="loading && !conversation"
      class="flex flex-1 flex-col"
    >
      <div class="flex items-center gap-3 border-b border-default px-4 py-3">
        <USkeleton class="size-9 rounded-full" />
        <USkeleton class="h-4 w-40" />
      </div>
      <div class="flex-1 bg-muted" />
    </div>

    <div
      v-else-if="error"
      class="flex flex-1 items-center justify-center bg-muted"
    >
      <UEmpty
        icon="i-lucide-message-square-x"
        :title="error"
        variant="naked"
        :actions="[{ label: 'Voltar', to: '/conversas', color: 'neutral', variant: 'outline' }]"
      />
    </div>

    <template v-else-if="conversation">
      <ChatHeader
        :conversation="conversation"
        :typing="typing"
        @search="searchOpen = true"
        @info="infoOpen = true"
      />
      <ChatMessages
        :conversation="conversation"
        :typing="typing"
        :messages="messages"
        :has-more="hasMore"
        :loading-older="loadingOlder"
        @load-older="loadOlder"
        @reply="replyTo = $event"
        @create-task="createTaskFrom"
        @edit="editing = $event; replyTo = null"
      />
      <ChatExecutorNotice />
      <ChatComposer
        :participants="conversation.participants"
        :sending="sending"
        :reply-to="replyTo"
        :editing="editing"
        @send="onSend"
        @cancel-reply="replyTo = null"
        @attach="onAttach"
        @cancel-edit="editing = null"
      />
      <div
        v-if="uploading"
        class="flex items-center gap-2 border-t border-default px-4 py-1.5 text-xs text-muted"
      >
        <UIcon
          name="i-lucide-loader-circle"
          class="size-3.5 animate-spin"
        /> Enviando anexo…
      </div>
      <TaskCreateModal
        v-model:open="taskOpen"
        :defaults="taskDefaults"
        @created="(t) => navigateTo(`/tarefas?t=${t.identifier}`)"
      />
      <ChatSearchPanel
        v-model:open="searchOpen"
        :conversation-id="conversation.id"
      />
      <ChatInfoPanel
        v-model:open="infoOpen"
        :conversation="conversation"
        @updated="onUpdated"
      />
    </template>
  </section>
</template>
