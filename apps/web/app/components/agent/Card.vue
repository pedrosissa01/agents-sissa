<script setup lang="ts">
import type { Agent } from '@sissa/contracts'

const props = withDefaults(defineProps<{ agent: Agent, compact?: boolean }>(), { compact: false })
defineEmits<{ profile: [agent: Agent] }>()

const toast = useToast()
const opening = ref(false)

async function chat() {
  opening.value = true
  try {
    await openDirectConversation(props.agent.id)
  }
  catch {
    toast.add({ title: 'Não foi possível abrir a conversa', color: 'error' })
  }
  finally {
    opening.value = false
  }
}
</script>

<template>
  <article class="group flex flex-col rounded-xl bg-default ring-1 ring-default overflow-hidden transition-shadow hover:shadow-sm">
    <button
      type="button"
      class="relative aspect-square w-full overflow-hidden bg-elevated"
      :aria-label="`Ver perfil de ${agent.name}`"
      @click="$emit('profile', agent)"
    >
      <img
        :src="agent.avatar_url ?? ''"
        :alt="agent.name"
        class="size-full object-cover transition-transform duration-300 group-hover:scale-[1.03]"
        loading="lazy"
      >
      <span class="absolute left-2 top-2 inline-flex items-center gap-1.5 rounded-full bg-default/85 px-2 py-0.5 text-[11px] font-medium text-default backdrop-blur ring-1 ring-default">
        <AppStatusDot :tone="agentStatusTone(agent.status)" />
        {{ AGENT_STATUS_LABEL[agent.status] }}
      </span>
    </button>
    <div class="flex flex-1 flex-col gap-2 p-3">
      <div class="min-w-0">
        <h3 class="truncate font-semibold text-highlighted">
          {{ agent.name }}
        </h3>
        <p class="truncate text-xs text-muted">
          {{ agent.role_title }}
        </p>
      </div>
      <p
        v-if="!compact"
        class="line-clamp-2 text-sm text-muted"
      >
        {{ agent.description }}
      </p>
      <UButton
        class="mt-auto"
        block
        size="sm"
        variant="soft"
        icon="i-lucide-message-circle"
        label="Conversar"
        :loading="opening"
        @click="chat"
      />
    </div>
  </article>
</template>
