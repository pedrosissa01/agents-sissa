<script setup lang="ts">
import type { Conversation } from '@sissa/contracts'

const props = defineProps<{ conversation: Conversation, typing?: string[] }>()
defineEmits<{ info: [], search: [] }>()

const agents = computed(() => props.conversation.participants.filter(p => p.type === 'agent'))
const subtitle = computed(() => {
  if (props.typing?.length) {
    return props.conversation.type === 'direct' ? 'digitando…' : `${props.typing.join(', ')} digitando…`
  }
  if (props.conversation.type === 'direct') {
    const a = agents.value[0]
    return a ? `${a.role_title} · ${AGENT_STATUS_LABEL[a.status ?? 'offline']}` : ''
  }
  const names = props.conversation.participants.map(p => (p.type === 'user' ? 'Você' : p.name)).filter(Boolean)
  return names.join(', ')
})
</script>

<template>
  <header class="flex items-center gap-3 border-b border-default bg-default px-3 py-2.5 sm:px-4">
    <UButton
      to="/conversas"
      icon="i-lucide-arrow-left"
      color="neutral"
      variant="ghost"
      square
      class="md:hidden"
      aria-label="Voltar para conversas"
    />
    <button
      type="button"
      class="flex min-w-0 flex-1 items-center gap-3 text-left"
      @click="$emit('info')"
    >
      <ChatAvatar
        :conversation="conversation"
        size="sm"
      />
      <span class="min-w-0">
        <span class="block truncate text-[15px] font-semibold text-highlighted">{{ conversation.title }}</span>
        <span
          class="block truncate text-xs"
          :class="typing?.length ? 'text-primary font-medium' : 'text-muted'"
        >{{ subtitle }}</span>
      </span>
    </button>
    <UTooltip text="Buscar na conversa">
      <UButton
        icon="i-lucide-search"
        color="neutral"
        variant="ghost"
        square
        aria-label="Buscar na conversa"
        @click="$emit('search')"
      />
    </UTooltip>
    <UTooltip text="Exportar conversa (Markdown)">
      <a
        :href="`/api/conversations/${conversation.id}/export`"
        download
        class="inline-flex size-8 items-center justify-center rounded-md text-default hover:bg-elevated focus-visible:outline-2 focus-visible:outline-primary"
        aria-label="Exportar conversa"
      ><UIcon
        name="i-lucide-download"
        class="size-5"
      /></a>
    </UTooltip>
    <UTooltip :text="conversation.type === 'group' ? 'Dados do grupo' : 'Perfil do agente'">
      <UButton
        icon="i-lucide-info"
        color="neutral"
        variant="ghost"
        square
        aria-label="Informações"
        @click="$emit('info')"
      />
    </UTooltip>
  </header>
</template>
