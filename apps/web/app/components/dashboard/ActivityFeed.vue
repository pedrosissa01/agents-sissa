<script setup lang="ts">
import type { ActivityLog } from '@sissa/contracts'

withDefaults(defineProps<{ activities: ActivityLog[], loading: boolean, error?: unknown, compact?: boolean }>(), { compact: false })

const ICON: Record<string, string> = {
  'auth.login': 'i-lucide-log-in',
  'auth.logout': 'i-lucide-log-out',
  'auth.login_failed': 'i-lucide-shield-alert',
  'kill_switch.activated': 'i-lucide-octagon-x',
  'kill_switch.deactivated': 'i-lucide-circle-check',
  'organization.created': 'i-lucide-building-2',
}
</script>

<template>
  <div>
    <div
      v-if="loading && !activities.length"
      class="space-y-4 p-4"
    >
      <div
        v-for="i in 4"
        :key="i"
        class="flex gap-3"
      >
        <USkeleton class="size-7 rounded-full" />
        <div class="flex-1 space-y-2">
          <USkeleton class="h-3 w-2/3" />
          <USkeleton class="h-3 w-1/4" />
        </div>
      </div>
    </div>
    <UAlert
      v-else-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-triangle-alert"
      title="Não foi possível carregar as atividades"
      class="m-4"
    />
    <UEmpty
      v-else-if="!activities.length"
      icon="i-lucide-activity"
      title="Nenhuma atividade ainda"
      description="Ações de usuários, agentes e do sistema aparecerão aqui em tempo real."
      variant="naked"
      class="py-10"
    />
    <TransitionGroup
      v-else
      tag="ul"
      name="feed"
      class="divide-y divide-default"
    >
      <li
        v-for="a in activities"
        :key="a.id"
        class="flex items-start gap-3 px-4 py-3"
      >
        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-elevated ring ring-default">
          <UIcon
            :name="ICON[a.event] ?? 'i-lucide-dot'"
            class="size-3.5"
            :class="a.event === 'auth.login_failed' || a.event === 'kill_switch.activated' ? 'text-error' : 'text-muted'"
          />
        </span>
        <div class="min-w-0 flex-1">
          <p class="text-sm text-default">
            <span class="font-medium text-highlighted">{{ a.actor.name ?? 'Sistema' }}</span>
            {{ a.description }}
          </p>
          <p
            v-if="!compact && a.properties && (a.properties as Record<string, unknown>).reason"
            class="text-xs text-muted mt-0.5"
          >
            Motivo: {{ (a.properties as Record<string, unknown>).reason }}
          </p>
        </div>
        <time
          :datetime="a.created_at"
          :title="dateTime(a.created_at)"
          class="text-xs text-dimmed whitespace-nowrap"
        >{{ timeAgo(a.created_at) }}</time>
      </li>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.feed-enter-active { transition: all 0.25s ease-out; }
.feed-enter-from { opacity: 0; transform: translateY(-4px); }
</style>
