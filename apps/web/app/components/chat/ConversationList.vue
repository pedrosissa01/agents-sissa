<script setup lang="ts">
import type { Conversation } from '@sissa/contracts'

const route = useRoute()
const { user } = useAuth()
const { data: conversations, status, error, refresh, markLocallyRead } = useConversations()

const search = ref('')
const newChatOpen = ref(false)
const newGroupOpen = ref(false)

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (!q) return conversations.value
  return conversations.value.filter(c =>
    (c.title ?? '').toLowerCase().includes(q)
    || c.participants.some(p => (p.name ?? '').toLowerCase().includes(q)),
  )
})

// Atalhos externos (cabeçalho, command palette): /conversas?novo=conversa|grupo
watch(() => route.query.novo, (novo) => {
  if (novo === 'conversa') newChatOpen.value = true
  if (novo === 'grupo') newGroupOpen.value = true
  if (novo) navigateTo({ path: route.path, query: {} }, { replace: true })
}, { immediate: true })

watch(() => route.params.id, (id) => {
  if (typeof id === 'string') markLocallyRead(id)
}, { immediate: true })

function preview(c: Conversation): string {
  const m = c.last_message
  if (!m) return c.type === 'group' ? 'Grupo criado' : 'Toque para conversar'
  const text = stripMarkdown(m.excerpt)
  if (m.sender.type === 'system') return text
  if (m.sender.type === 'user' && m.sender.id === user.value?.id) return `Você: ${text}`
  return c.type === 'group' ? `${m.sender.name}: ${text}` : text
}

/** A conversa aberta nunca exibe não lidas (evita corrida com o recarregamento da lista). */
function unread(c: Conversation): number {
  return route.params.id === c.id ? 0 : c.unread_count
}
</script>

<template>
  <aside
    class="flex flex-col h-full min-h-0 border-r border-default bg-default"
    aria-label="Conversas"
  >
    <header class="flex items-center justify-between gap-2 px-4 pt-4 pb-3">
      <h1 class="text-lg font-semibold tracking-tight text-highlighted">
        Conversas
      </h1>
      <div class="flex items-center gap-1">
        <UTooltip text="Nova conversa">
          <UButton
            icon="i-lucide-message-square-plus"
            color="neutral"
            variant="ghost"
            square
            aria-label="Nova conversa"
            @click="newChatOpen = true"
          />
        </UTooltip>
        <UTooltip text="Novo grupo">
          <UButton
            icon="i-lucide-users-round"
            color="neutral"
            variant="ghost"
            square
            aria-label="Novo grupo"
            @click="newGroupOpen = true"
          />
        </UTooltip>
      </div>
    </header>

    <div class="px-3 pb-2">
      <UInput
        v-model="search"
        icon="i-lucide-search"
        placeholder="Pesquisar conversa"
        variant="soft"
        class="w-full"
        aria-label="Pesquisar conversa"
      />
    </div>

    <div class="flex-1 min-h-0 overflow-y-auto">
      <div
        v-if="status === 'pending' && !conversations.length"
        class="space-y-1 p-2"
      >
        <div
          v-for="i in 6"
          :key="i"
          class="flex items-center gap-3 p-2"
        >
          <USkeleton class="size-12 rounded-full" />
          <div class="flex-1 space-y-2">
            <USkeleton class="h-3.5 w-1/2" />
            <USkeleton class="h-3 w-3/4" />
          </div>
        </div>
      </div>

      <UAlert
        v-else-if="error"
        color="error"
        variant="subtle"
        title="Não foi possível carregar as conversas"
        :actions="[{ label: 'Tentar novamente', color: 'error', variant: 'outline', onClick: () => refresh() }]"
        class="m-3"
      />

      <UEmpty
        v-else-if="!conversations.length"
        icon="i-lucide-messages-square"
        title="Nenhuma conversa"
        description="Comece falando com um agente ou crie um grupo com vários deles."
        variant="naked"
        :actions="[
          { label: 'Nova conversa', icon: 'i-lucide-message-square-plus', onClick: () => { newChatOpen = true } },
          { label: 'Novo grupo', icon: 'i-lucide-users-round', color: 'neutral', variant: 'outline', onClick: () => { newGroupOpen = true } },
        ]"
        class="py-16 px-4"
      />

      <p
        v-else-if="!filtered.length"
        class="px-4 py-8 text-center text-sm text-muted"
      >
        Nenhuma conversa encontrada.
      </p>

      <ul
        v-else
        class="px-2 pb-2"
      >
        <li
          v-for="c in filtered"
          :key="c.id"
        >
          <NuxtLink
            :to="`/conversas/${c.id}`"
            class="flex items-center gap-3 rounded-lg px-2 py-2.5 transition-colors hover:bg-elevated/70"
            :class="route.params.id === c.id ? 'bg-elevated' : ''"
            :aria-current="route.params.id === c.id ? 'page' : undefined"
          >
            <ChatAvatar :conversation="c" />
            <div class="min-w-0 flex-1 border-b border-default/60 pb-2.5 -mb-2.5">
              <div class="flex items-baseline justify-between gap-2">
                <p class="truncate text-[15px] font-medium text-highlighted">{{ c.title }}</p>
                <time
                  class="shrink-0 text-xs"
                  :class="unread(c) ? 'text-primary font-medium' : 'text-dimmed'"
                  :datetime="c.last_message_at ?? c.created_at"
                >{{ listTime(c.last_message_at ?? c.created_at) }}</time>
              </div>
              <div class="flex items-center justify-between gap-2 mt-0.5">
                <p class="truncate text-sm text-muted">{{ preview(c) }}</p>
                <span
                  v-if="unread(c)"
                  class="flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-[11px] font-semibold text-inverted"
                  :aria-label="`${unread(c)} não lidas`"
                >{{ unread(c) > 99 ? '99+' : unread(c) }}</span>
              </div>
            </div>
          </NuxtLink>
        </li>
      </ul>
    </div>

    <ChatNewConversationModal v-model:open="newChatOpen" />
    <ChatNewGroupModal v-model:open="newGroupOpen" />
  </aside>
</template>
