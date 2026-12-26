<script setup lang="ts">
import type { HealthState, SystemStatus } from '@sissa/contracts'

defineProps<{ status: SystemStatus | null | undefined, loading: boolean, error?: unknown }>()
defineEmits<{ refresh: [] }>()

const TONE: Record<HealthState, 'ok' | 'warning' | 'error'> = { ok: 'ok', degraded: 'warning', down: 'error' }
const LABEL: Record<HealthState, string> = { ok: 'Operacional', degraded: 'Degradado', down: 'Fora do ar' }
const ICON: Record<string, string> = {
  database: 'i-lucide-database',
  redis: 'i-lucide-layers',
  queue: 'i-lucide-list-ordered',
  realtime: 'i-lucide-radio',
  storage: 'i-lucide-hard-drive',
  scheduler: 'i-lucide-clock',
  backup: 'i-lucide-database-backup',
}
</script>

<template>
  <UCard :ui="{ body: 'p-0 sm:p-0', header: 'flex items-center justify-between' }">
    <template #header>
      <div>
        <h2 class="text-sm font-semibold text-highlighted">
          Saúde do sistema
        </h2>
        <p class="text-xs text-muted">
          <template v-if="status">
            Verificado {{ timeAgo(status.checked_at) }}
          </template>
          <template v-else>
            Verificando…
          </template>
        </p>
      </div>
      <div class="flex items-center gap-2">
        <UBadge
          v-if="status"
          :color="status.status === 'ok' ? 'success' : status.status === 'degraded' ? 'warning' : 'error'"
          variant="subtle"
          :label="LABEL[status.status]"
        />
        <UButton
          icon="i-lucide-refresh-cw"
          color="neutral"
          variant="ghost"
          size="xs"
          square
          :loading="loading"
          aria-label="Verificar novamente"
          @click="$emit('refresh')"
        />
      </div>
    </template>

    <ul
      v-if="status"
      class="divide-y divide-default"
    >
      <li
        v-for="s in status.services"
        :key="s.key"
        class="flex items-center gap-3 px-4 py-2.5"
      >
        <UIcon
          :name="ICON[s.key] ?? 'i-lucide-circle'"
          class="size-4 text-muted shrink-0"
        />
        <span class="text-sm text-default">{{ s.label }}</span>
        <span class="ml-auto flex items-center gap-2 text-xs text-muted min-w-0">
          <span
            v-if="s.detail"
            class="truncate max-w-48"
            :title="s.detail"
          >{{ s.detail }}</span>
          <span
            v-if="s.latency_ms !== null"
            class="font-mono tabular-nums"
          >{{ s.latency_ms }} ms</span>
          <AppStatusDot :tone="TONE[s.status]" />
          <span class="sr-only">{{ LABEL[s.status] }}</span>
        </span>
      </li>
    </ul>
    <UAlert
      v-else-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-triangle-alert"
      title="Não foi possível consultar o status"
      description="A API não respondeu. Tente novamente."
      class="m-4"
    />
    <div
      v-else
      class="p-4 space-y-3"
    >
      <USkeleton
        v-for="i in 5"
        :key="i"
        class="h-5 w-full"
      />
    </div>
  </UCard>
</template>
