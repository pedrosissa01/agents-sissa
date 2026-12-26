<script setup lang="ts">
import type { DropdownMenuItem } from '@nuxt/ui'

defineProps<{ collapsed?: boolean }>()

const { user, logout } = useAuth()
const colorMode = useColorMode()

const ROLE_LABEL = { owner: 'Proprietário', admin: 'Administrador', member: 'Membro' } as const

const items = computed<DropdownMenuItem[][]>(() => [
  [{
    type: 'label',
    label: user.value?.name,
    description: user.value?.email,
    avatar: { alt: user.value?.name },
  }],
  [
    {
      label: 'Tema',
      icon: colorMode.value === 'dark' ? 'i-lucide-moon' : 'i-lucide-sun',
      children: [
        { label: 'Claro', icon: 'i-lucide-sun', type: 'checkbox', checked: colorMode.preference === 'light', onSelect: (e: Event) => setTheme(e, 'light') },
        { label: 'Escuro', icon: 'i-lucide-moon', type: 'checkbox', checked: colorMode.preference === 'dark', onSelect: (e: Event) => setTheme(e, 'dark') },
        { label: 'Sistema', icon: 'i-lucide-monitor', type: 'checkbox', checked: colorMode.preference === 'system', onSelect: (e: Event) => setTheme(e, 'system') },
      ],
    },
    { label: 'Configurações', icon: 'i-lucide-settings', to: '/configuracoes' },
  ],
  [{ label: 'Sair', icon: 'i-lucide-log-out', color: 'error', onSelect: () => logout() }],
])

function setTheme(e: Event, mode: 'light' | 'dark' | 'system') {
  e.preventDefault()
  colorMode.preference = mode
}

function toggleTheme() {
  colorMode.preference = colorMode.value === 'dark' ? 'light' : 'dark'
}
</script>

<template>
  <div
    class="flex items-center gap-1"
    :class="collapsed ? 'flex-col' : ''"
  >
    <UDropdownMenu
      :items="items"
      :content="{ align: 'start', side: 'top', collisionPadding: 12 }"
      :ui="{ content: 'w-60' }"
    >
      <UButton
        color="neutral"
        variant="ghost"
        :square="collapsed"
        class="flex-1 min-w-0 data-[state=open]:bg-elevated"
        :avatar="{ alt: user?.name, size: '2xs' }"
        :label="collapsed ? undefined : user?.name"
        :trailing-icon="collapsed ? undefined : 'i-lucide-chevrons-up-down'"
        :ui="{ trailingIcon: 'text-dimmed ms-auto', label: 'truncate' }"
        :aria-label="`Menu do usuário ${user?.name ?? ''}`"
      >
        <template
          v-if="!collapsed"
          #default
        >
          <span class="flex flex-col items-start min-w-0 leading-tight">
            <span class="truncate text-sm font-medium">{{ user?.name }}</span>
            <span class="truncate text-xs text-muted">{{ user?.current_organization ? ROLE_LABEL[user.current_organization.role] : '' }}</span>
          </span>
        </template>
      </UButton>
    </UDropdownMenu>
    <UTooltip :text="colorMode.value === 'dark' ? 'Tema claro' : 'Tema escuro'">
      <UButton
        color="neutral"
        variant="ghost"
        square
        :icon="colorMode.value === 'dark' ? 'i-lucide-sun' : 'i-lucide-moon'"
        aria-label="Alternar tema"
        @click="toggleTheme"
      />
    </UTooltip>
  </div>
</template>
