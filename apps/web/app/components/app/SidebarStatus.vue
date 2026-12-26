<script setup lang="ts">
import type { IntegrationState } from '@sissa/contracts'

defineProps<{ collapsed?: boolean }>()

const { data } = useSystemStatus()

const items = computed(() => {
  const integrations = data.value?.integrations ?? []
  return (['claude_mcp', 'agent_runner'] as const).map((key) => {
    const i = integrations.find(x => x.key === key)
    return {
      key,
      label: key === 'claude_mcp' ? 'Claude' : 'Runner',
      state: (i?.status ?? null) as IntegrationState | null,
      detail: i?.detail ?? 'Verificando…',
    }
  })
})

const STATE_LABEL: Record<IntegrationState, string> = {
  connected: 'Conectado',
  disconnected: 'Sem sessão',
  not_configured: 'Não configurado',
  unavailable: 'Indisponível',
}

function tone(state: IntegrationState | null) {
  if (state === 'connected') return 'ok' as const
  if (state === 'disconnected') return 'warning' as const
  return 'neutral' as const
}
</script>

<template>
  <div class="space-y-0.5 px-1">
    <UTooltip
      v-for="item in items"
      :key="item.key"
      :text="item.detail"
      :content="{ side: 'right' }"
    >
      <NuxtLink
        to="/mcp"
        class="flex items-center gap-2 rounded-md px-1.5 py-1 text-xs text-muted hover:bg-elevated hover:text-default transition-colors"
        :class="collapsed ? 'justify-center' : ''"
      >
        <AppStatusDot :tone="tone(item.state)" />
        <template v-if="!collapsed">
          <span class="font-medium text-default">{{ item.label }}</span>
          <span class="ml-auto truncate">{{ item.state ? STATE_LABEL[item.state] : '…' }}</span>
        </template>
        <span class="sr-only">{{ item.label }}: {{ item.state ? STATE_LABEL[item.state] : 'verificando' }}</span>
      </NuxtLink>
    </UTooltip>
  </div>
</template>
