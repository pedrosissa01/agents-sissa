<script setup lang="ts">
import type { IntegrationState, SystemStatus } from '@sissa/contracts'

defineProps<{ status: SystemStatus | null | undefined }>()

const LABEL: Record<IntegrationState, string> = {
  connected: 'Conectado',
  disconnected: 'Desconectado',
  not_configured: 'Não configurado',
  unavailable: 'Indisponível',
}
const COLOR: Record<IntegrationState, 'success' | 'error' | 'neutral'> = {
  connected: 'success',
  disconnected: 'error',
  not_configured: 'neutral',
  unavailable: 'neutral',
}
const ICON: Record<string, string> = {
  claude_mcp: 'i-lucide-plug',
  agent_runner: 'i-lucide-cpu',
  anthropic_api: 'i-lucide-key-round',
}
</script>

<template>
  <UCard :ui="{ body: 'p-0 sm:p-0' }">
    <template #header>
      <h2 class="text-sm font-semibold text-highlighted">
        Integrações de IA
      </h2>
      <p class="text-xs text-muted">
        Modos de execução — ver docs/CLAUDE-INTEGRATION.md
      </p>
    </template>
    <ul
      v-if="status"
      class="divide-y divide-default"
    >
      <li
        v-for="i in status.integrations"
        :key="i.key"
        class="flex items-start gap-3 px-4 py-3"
      >
        <UIcon
          :name="ICON[i.key] ?? 'i-lucide-circle'"
          class="size-4 text-muted mt-0.5 shrink-0"
        />
        <div class="min-w-0 flex-1">
          <p class="text-sm text-default">
            {{ i.label }}
          </p>
          <p class="text-xs text-muted">
            {{ i.detail }}
          </p>
        </div>
        <div class="flex flex-col items-end gap-1">
          <UBadge
            :color="COLOR[i.status]"
            variant="subtle"
            size="sm"
            :label="LABEL[i.status]"
          />
          <span
            v-if="i.available_from_phase"
            class="text-[11px] text-dimmed"
          >Fase {{ i.available_from_phase }}</span>
        </div>
      </li>
    </ul>
    <div
      v-else
      class="p-4 space-y-3"
    >
      <USkeleton
        v-for="i in 3"
        :key="i"
        class="h-8 w-full"
      />
    </div>
  </UCard>
</template>
