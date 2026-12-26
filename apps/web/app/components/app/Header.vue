<script setup lang="ts">
import type { BreadcrumbItem, DropdownMenuItem } from '@nuxt/ui'

const route = useRoute()
const { data: status } = useSystemStatus()

const breadcrumbs = computed<BreadcrumbItem[]>(() => {
  const section = sectionFor(route.path)
  const items: BreadcrumbItem[] = [{ label: 'Sissa Agents', to: '/' }]
  if (section && section.to !== '/') items.push({ label: section.label, to: section.to })
  else if (section) items.push({ label: section.label })
  const extra = route.meta.breadcrumb as string | undefined
  if (extra) items.push({ label: extra })
  return items
})

const newItems: DropdownMenuItem[] = [
  { label: 'Nova conversa', icon: 'i-lucide-message-square-plus', to: '/conversas?novo=conversa' },
  { label: 'Novo grupo', icon: 'i-lucide-users-round', to: '/conversas?novo=grupo' },
  { label: 'Nova tarefa', icon: 'i-lucide-list-plus', to: '/tarefas?nova=1' },
]
</script>

<template>
  <UDashboardNavbar :ui="{ right: 'gap-1.5' }">
    <template #leading>
      <UDashboardSidebarCollapse />
    </template>
    <template #title>
      <UBreadcrumb
        :items="breadcrumbs"
        :ui="{ link: 'text-sm' }"
      />
    </template>

    <template #right>
      <UBadge
        v-if="status?.kill_switch.active"
        color="error"
        variant="subtle"
        icon="i-lucide-octagon-x"
        label="Kill switch ativo"
        class="hidden sm:inline-flex"
      />
      <AppRealtimeIndicator />
      <UDashboardSearchButton
        label="Buscar"
        class="hidden md:inline-flex"
        :kbds="['meta', 'k']"
      />
      <UDropdownMenu
        :items="newItems"
        :content="{ align: 'end' }"
      >
        <UButton
          icon="i-lucide-plus"
          label="Novo"
          color="primary"
          variant="soft"
          size="sm"
          class="hidden sm:inline-flex"
        />
      </UDropdownMenu>
      <AppNotifications />
    </template>
  </UDashboardNavbar>
</template>
