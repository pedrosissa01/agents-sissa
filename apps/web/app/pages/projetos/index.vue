<script setup lang="ts">
import type { ApiItem, Project } from '@sissa/contracts'

useHead({ title: 'Projetos · Sissa Agents' })
const { $api } = useNuxtApp()
const toast = useToast()
const canManage = useCanManage()
const { data: projects, status, error, refresh } = useProjects()

const STATUS = { active: { label: 'Ativo', color: 'success' }, paused: { label: 'Pausado', color: 'warning' }, archived: { label: 'Arquivado', color: 'neutral' } } as const

const createOpen = ref(false)
const newName = ref('')
const creating = ref(false)

async function create() {
  if (!newName.value.trim()) return
  creating.value = true
  try {
    const res = await $api<ApiItem<Project>>('/api/projects', { method: 'POST', body: { name: newName.value.trim() } })
    createOpen.value = false
    newName.value = ''
    await refresh()
    await navigateTo(`/projetos/${res.data.slug}`)
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    creating.value = false
  }
}
</script>

<template>
  <div class="mx-auto w-full max-w-6xl space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold tracking-tight text-highlighted">
          Projetos
        </h1>
        <p class="text-sm text-muted mt-1">
          Cada projeto tem instruções próprias, agentes vinculados e contexto isolado.
        </p>
      </div>
      <UButton
        v-if="canManage"
        icon="i-lucide-plus"
        label="Novo projeto"
        @click="createOpen = true"
      />
    </header>

    <div
      v-if="status === 'pending' && !projects.length"
      class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
    >
      <USkeleton
        v-for="i in 5"
        :key="i"
        class="h-40 rounded-xl"
      />
    </div>
    <UAlert
      v-else-if="error"
      color="error"
      variant="subtle"
      title="Não foi possível carregar os projetos"
    />
    <UEmpty
      v-else-if="!projects.length"
      icon="i-lucide-folder-kanban"
      title="Nenhum projeto"
      variant="naked"
    />
    <div
      v-else
      class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
    >
      <NuxtLink
        v-for="p in projects"
        :key="p.id"
        :to="`/projetos/${p.slug}`"
        class="group flex flex-col gap-3 rounded-xl bg-default p-4 ring-1 ring-default transition-shadow hover:shadow-sm"
      >
        <div class="flex items-center gap-3">
          <span
            class="flex size-10 items-center justify-center rounded-lg text-sm font-semibold text-white"
            :style="{ background: p.color ?? 'var(--color-brand-terracota)' }"
          >
            {{ p.name.slice(0, 2).toUpperCase() }}
          </span>
          <div class="min-w-0 flex-1">
            <h2 class="truncate font-semibold text-highlighted">{{ p.name }}</h2>
            <UBadge
              :label="STATUS[p.status].label"
              :color="STATUS[p.status].color"
              variant="subtle"
              size="sm"
            />
          </div>
        </div>
        <p
          class="line-clamp-2 text-sm"
          :class="p.description ? 'text-muted' : 'text-dimmed italic'"
        >
          {{ p.description ?? 'Sem descrição — adicione detalhes, stack e instruções.' }}
        </p>
        <div class="mt-auto flex items-center justify-between gap-2">
          <div class="flex -space-x-2">
            <AgentAvatar
              v-for="a in (p.agents ?? []).slice(0, 5)"
              :key="a.id"
              :src="a.avatar_url"
              :name="a.name"
              class="size-7 text-[10px] ring-2 ring-(--ui-bg)"
            />
            <span
              v-if="!p.agents?.length"
              class="text-xs text-dimmed"
            >Nenhum agente vinculado</span>
          </div>
          <span
            v-if="p.stack.length"
            class="truncate text-xs text-muted"
          >{{ p.stack.slice(0, 3).join(' · ') }}</span>
        </div>
      </NuxtLink>
    </div>

    <UModal
      v-model:open="createOpen"
      title="Novo projeto"
    >
      <template #body>
        <UFormField label="Nome do projeto">
          <UInput
            v-model="newName"
            class="w-full"
            autofocus
            :maxlength="120"
            @keydown.enter.prevent="create"
          />
        </UFormField>
      </template>
      <template #footer>
        <div class="flex w-full justify-end gap-2">
          <UButton
            color="neutral"
            variant="ghost"
            label="Cancelar"
            @click="createOpen = false"
          />
          <UButton
            label="Criar"
            :loading="creating"
            :disabled="!newName.trim()"
            @click="create"
          />
        </div>
      </template>
    </UModal>
  </div>
</template>
