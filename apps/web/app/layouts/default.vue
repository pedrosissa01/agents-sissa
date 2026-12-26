<script setup lang="ts">
const route = useRoute()
const { user } = useAuth()
const realtime = useRealtime()
const navItems = navigationItems()
const sidebarOpen = ref(false)

const searchGroups = computed(() => [
  {
    id: 'navegacao',
    label: 'Ir para',
    items: APP_SECTIONS.map(s => ({
      label: s.label,
      suffix: s.description,
      icon: s.icon,
      // Navegação explícita: garante funcionamento com Enter (teclado) e clique.
      onSelect: () => {
        sidebarOpen.value = false
        return navigateTo(s.to)
      },
    })),
  },
  {
    id: 'acoes',
    label: 'Ações',
    items: [
      { label: 'Nova tarefa', icon: 'i-lucide-list-plus', suffix: 'Criar tarefa em um projeto', onSelect: () => navigateTo('/tarefas?nova=1') },
      { label: 'Nova conversa', icon: 'i-lucide-message-square-plus', suffix: 'Conversar com um agente', onSelect: () => navigateTo('/conversas?novo=conversa') },
      { label: 'Novo grupo', icon: 'i-lucide-users-round', suffix: 'Grupo com vários agentes', onSelect: () => navigateTo('/conversas?novo=grupo') },
      { label: 'Kill switch', icon: 'i-lucide-octagon-x', suffix: 'Configurações › Segurança', onSelect: () => navigateTo('/configuracoes#kill-switch') },
    ],
  },
])

onMounted(() => {
  if (user.value) realtime.connect()
})
</script>

<template>
  <UDashboardGroup
    unit="rem"
    storage="local"
  >
    <UDashboardSidebar
      id="main-sidebar"
      v-model:open="sidebarOpen"
      collapsible
      resizable
      :default-size="16"
      :min-size="13"
      :max-size="22"
      class="bg-elevated/40"
      :ui="{ footer: 'flex-col items-stretch gap-1 border-t border-default py-3' }"
    >
      <template #header="{ collapsed }">
        <NuxtLink
          to="/"
          class="flex items-center gap-2.5 min-w-0"
          aria-label="Sissa Agents — Visão geral"
        >
          <img
            src="/brand/sissa-studio-logo.png"
            alt="Sissa Studio"
            class="size-8 rounded-md shrink-0"
          >
          <div
            v-if="!collapsed"
            class="min-w-0 leading-tight"
          >
            <p class="text-sm font-semibold text-highlighted truncate">Sissa Agents</p>
            <p class="text-xs text-muted truncate">{{ user?.current_organization?.name ?? 'Sissa Studio' }}</p>
          </div>
        </NuxtLink>
      </template>

      <template #default="{ collapsed }">
        <UDashboardSearchButton
          :collapsed="collapsed"
          label="Buscar…"
          class="bg-transparent ring-default"
        />
        <UNavigationMenu
          :collapsed="collapsed"
          :items="navItems[0]"
          orientation="vertical"
          tooltip
          popover
        />
        <UNavigationMenu
          :collapsed="collapsed"
          :items="navItems[1]"
          orientation="vertical"
          tooltip
          class="mt-auto"
        />
      </template>

      <template #footer="{ collapsed }">
        <AppSidebarStatus :collapsed="collapsed" />
        <AppUserMenu :collapsed="collapsed" />
      </template>
    </UDashboardSidebar>

    <UDashboardSearch
      :groups="searchGroups"
      placeholder="Buscar páginas e ações…"
      shortcut="meta_k"
      :color-mode="true"
    />

    <UDashboardPanel
      id="main-panel"
      :ui="route.meta.fullBleed ? { body: 'p-0 sm:p-0 overflow-hidden' } : undefined"
    >
      <template #header>
        <AppHeader />
      </template>
      <template #body>
        <slot />
      </template>
    </UDashboardPanel>
  </UDashboardGroup>
</template>
