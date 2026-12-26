<script setup lang="ts">
import type { Agent } from '@sissa/contracts'

/**
 * Lista de agentes com busca. Modo `multiple`: seleção com checkbox (v-model de IDs).
 * Modo simples: emite `select` ao clicar.
 */
const props = withDefaults(defineProps<{ agents: Agent[], multiple?: boolean, exclude?: string[], loading?: boolean }>(), {
  multiple: false,
  exclude: () => [],
  loading: false,
})
const selected = defineModel<string[]>({ default: () => [] })
const emit = defineEmits<{ select: [agent: Agent] }>()

const q = ref('')
const visible = computed(() => {
  const term = q.value.trim().toLowerCase()
  return props.agents
    .filter(a => !props.exclude.includes(a.id))
    .filter(a => !term || a.name.toLowerCase().includes(term) || a.role_title.toLowerCase().includes(term))
})

function toggle(agent: Agent) {
  if (!props.multiple) {
    emit('select', agent)
    return
  }
  selected.value = selected.value.includes(agent.id)
    ? selected.value.filter(id => id !== agent.id)
    : [...selected.value, agent.id]
}
</script>

<template>
  <div class="space-y-2">
    <UInput
      v-model="q"
      icon="i-lucide-search"
      placeholder="Buscar agente"
      variant="soft"
      class="w-full"
      aria-label="Buscar agente"
    />
    <div
      v-if="loading"
      class="space-y-2 py-2"
    >
      <USkeleton
        v-for="i in 4"
        :key="i"
        class="h-12 w-full"
      />
    </div>
    <p
      v-else-if="!visible.length"
      class="py-6 text-center text-sm text-muted"
    >
      Nenhum agente disponível.
    </p>
    <ul
      v-else
      class="max-h-80 overflow-y-auto -mx-1"
      role="listbox"
      :aria-multiselectable="multiple"
    >
      <li
        v-for="a in visible"
        :key="a.id"
      >
        <button
          type="button"
          role="option"
          :aria-selected="selected.includes(a.id)"
          class="flex w-full items-center gap-3 rounded-lg px-2 py-2 text-left transition-colors hover:bg-elevated focus-visible:outline-2 focus-visible:outline-primary"
          @click="toggle(a)"
        >
          <AgentAvatar
            :src="a.avatar_url"
            :name="a.name"
            class="size-10 text-sm"
          />
          <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-medium text-highlighted">{{ a.name }}</span>
            <span class="block truncate text-xs text-muted">{{ a.role_title }}</span>
          </span>
          <UIcon
            v-if="multiple"
            :name="selected.includes(a.id) ? 'i-lucide-circle-check' : 'i-lucide-circle'"
            class="size-5 shrink-0"
            :class="selected.includes(a.id) ? 'text-primary' : 'text-dimmed'"
          />
        </button>
      </li>
    </ul>
  </div>
</template>
