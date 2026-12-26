<script setup lang="ts">
import type { ApiCollection, AppNotification } from '@sissa/contracts'

const { $api } = useNuxtApp()
const open = ref(false)

const { data, status, refresh } = useAsyncData('notifications', () =>
  $api<ApiCollection<AppNotification> & { meta: { unread: number } }>('/api/notifications'), { server: false })

const unread = computed(() => data.value?.meta.unread ?? 0)

// Notificações em tempo real (Laravel broadcast notifications no canal do usuário).
const toast = useToast()
const { user } = useAuth()
const realtime = useRealtime()
const onNotification = (n: { title?: string, body?: string, url?: string }) => {
  refresh()
  if (n.title) {
    toast.add({
      title: n.title,
      description: n.body,
      icon: 'i-lucide-bell',
      actions: n.url ? [{ label: 'Abrir', onClick: () => { navigateTo(n.url!) } }] : undefined,
    })
  }
}
onMounted(() => {
  const echo = realtime.connect()
  if (echo && user.value) echo.private(`App.Models.User.${user.value.id}`).notification(onNotification)
})
onBeforeUnmount(() => {
  if (user.value) realtime.echo?.private(`App.Models.User.${user.value.id}`).stopListening('.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated', onNotification)
})

function openNotification(url?: string) {
  if (!url) return
  open.value = false
  navigateTo(url)
}

async function markAll() {
  await $api('/api/notifications/read-all', { method: 'POST' })
  await refresh()
}
</script>

<template>
  <USlideover
    v-model:open="open"
    title="Notificações"
    :ui="{ body: 'p-0 sm:p-0' }"
  >
    <UTooltip text="Notificações">
      <UButton
        color="neutral"
        variant="ghost"
        square
        aria-label="Notificações"
        @click="open = true"
      >
        <UChip
          :show="unread > 0"
          color="primary"
          inset
        >
          <UIcon
            name="i-lucide-bell"
            class="size-5"
          />
        </UChip>
      </UButton>
    </UTooltip>

    <template #actions>
      <UButton
        v-if="unread > 0"
        size="xs"
        variant="ghost"
        color="neutral"
        label="Marcar todas como lidas"
        @click="markAll"
      />
    </template>

    <template #body>
      <div
        v-if="status === 'pending'"
        class="p-4 space-y-3"
      >
        <USkeleton
          v-for="i in 3"
          :key="i"
          class="h-12 w-full"
        />
      </div>
      <UEmpty
        v-else-if="!data?.data.length"
        icon="i-lucide-bell-off"
        title="Nenhuma notificação"
        description="Aprovações pendentes, falhas e conclusões de tarefas aparecerão aqui."
        variant="naked"
        class="py-16"
      />
      <ul
        v-else
        class="divide-y divide-default"
      >
        <li
          v-for="n in data.data"
          :key="n.id"
          class="px-4 py-3 cursor-pointer hover:bg-elevated/60"
          :class="n.read_at ? 'opacity-60' : ''"
          @click="openNotification(n.data.url)"
        >
          <p class="text-sm font-medium text-highlighted">
            {{ n.data.title }}
          </p>
          <p
            v-if="n.data.body"
            class="text-sm text-muted"
          >
            {{ n.data.body }}
          </p>
          <p class="text-xs text-dimmed mt-1">
            {{ timeAgo(n.created_at) }}
          </p>
        </li>
      </ul>
    </template>
  </USlideover>
</template>
