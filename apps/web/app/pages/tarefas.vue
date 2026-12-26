<script setup lang="ts">
import type { Task, TaskStatus } from '@sissa/contracts'
import { refDebounced, useLocalStorage } from '@vueuse/core'

useHead({ title: 'Tarefas · Sissa Agents' })
const route = useRoute()
const router = useRouter()
const { $api } = useNuxtApp()
const toast = useToast()
const { data: projects } = useProjects()
const { data: agents } = useAgents()

const view = useLocalStorage<'kanban' | 'list'>('tasks:view', 'kanban')
// "__all": o Select (Reka) não aceita itens com valor vazio.
const ALL = '__all'
const filters = ref({ project: ALL, assignee: ALL, q: '' })
const search = refDebounced(computed(() => filters.value.q), 300)
const query = computed(() => ({
  project: filters.value.project === ALL ? '' : filters.value.project,
  assignee: filters.value.assignee === ALL ? '' : filters.value.assignee,
  q: search.value,
}))
const { data: tasks, status, error } = useTasks(query)

const createOpen = ref(route.query.nova === '1')
watch(() => route.query.nova, (v) => {
  if (v === '1') {
    createOpen.value = true
    router.replace({ query: { ...route.query, nova: undefined } })
  }
})
const openTask = computed(() => typeof route.query.t === 'string' ? route.query.t : null)
function show(t: Task) {
  router.push({ query: { ...route.query, t: t.identifier } })
}

const showClosed = ref(false)
const columns = computed(() => KANBAN_COLUMNS.filter(s => showClosed.value || !['failed', 'cancelled'].includes(s)))
const byStatus = computed(() => {
  const map = Object.fromEntries(KANBAN_COLUMNS.map(s => [s, [] as Task[]])) as Record<TaskStatus, Task[]>
  for (const t of tasks.value) map[t.status].push(t)
  return map
})

// ---- Drag & drop (HTML5) ----
const dragging = ref<Task | null>(null)
const over = ref<TaskStatus | null>(null)
async function drop(status: TaskStatus) {
  const task = dragging.value
  dragging.value = null
  over.value = null
  if (!task || task.status === status) return
  const previous = task.status
  task.status = status // otimista
  try {
    await $api(`/api/tasks/${task.id}`, { method: 'PATCH', body: { status } })
  }
  catch (e) {
    task.status = previous
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
}
</script>

<template>
  <div class="flex h-full min-h-0 flex-col gap-4">
    <header class="flex flex-wrap items-center gap-2">
      <h1 class="mr-2 text-xl font-semibold tracking-tight text-highlighted">
        Tarefas
      </h1>
      <USelect
        v-model="filters.project"
        :items="[{ label: 'Todos os projetos', value: ALL }, ...projects.map(p => ({ label: p.name, value: p.slug }))]"
        class="w-44"
        size="sm"
      />
      <USelect
        v-model="filters.assignee"
        :items="[{ label: 'Todos os agentes', value: ALL }, ...agents.map(a => ({ label: a.name, value: a.slug }))]"
        class="w-40"
        size="sm"
      />
      <UInput
        v-model="filters.q"
        icon="i-lucide-search"
        placeholder="Buscar"
        size="sm"
        class="w-44"
      />
      <div class="ml-auto flex items-center gap-2">
        <UCheckbox
          v-if="view === 'kanban'"
          v-model="showClosed"
          label="Falhas/canceladas"
          size="sm"
        />
        <UFieldGroup size="sm">
          <UButton
            :variant="view === 'kanban' ? 'soft' : 'ghost'"
            color="neutral"
            icon="i-lucide-columns-3"
            aria-label="Kanban"
            @click="view = 'kanban'"
          />
          <UButton
            :variant="view === 'list' ? 'soft' : 'ghost'"
            color="neutral"
            icon="i-lucide-list"
            aria-label="Lista"
            @click="view = 'list'"
          />
        </UFieldGroup>
        <UButton
          icon="i-lucide-plus"
          label="Nova tarefa"
          size="sm"
          @click="createOpen = true"
        />
      </div>
    </header>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      title="Não foi possível carregar as tarefas"
    />

    <div
      v-else-if="status === 'pending' && !tasks.length"
      class="flex gap-3"
    >
      <USkeleton
        v-for="i in 4"
        :key="i"
        class="h-64 w-64 rounded-xl"
      />
    </div>

    <UEmpty
      v-else-if="!tasks.length && !query.project && !query.assignee && !query.q"
      icon="i-lucide-list-checks"
      title="Nenhuma tarefa ainda"
      description="Crie tarefas aqui, a partir de mensagens do chat, ou deixe os agentes criarem via Claude Code."
      variant="naked"
      :actions="[{ label: 'Nova tarefa', icon: 'i-lucide-plus', onClick: () => { createOpen = true } }]"
      class="py-16"
    />

    <!-- Kanban -->
    <div
      v-else-if="view === 'kanban'"
      class="-mx-1 flex min-h-0 flex-1 gap-3 overflow-x-auto px-1 pb-2"
    >
      <section
        v-for="col in columns"
        :key="col"
        class="flex w-72 shrink-0 flex-col rounded-xl bg-elevated/50 ring-1 ring-default transition-colors"
        :class="over === col ? 'ring-primary bg-primary/5' : ''"
        :aria-label="TASK_STATUS[col].label"
        @dragover.prevent="over = col"
        @dragleave="over = over === col ? null : over"
        @drop.prevent="drop(col)"
      >
        <header class="flex items-center gap-2 px-3 py-2.5">
          <UIcon
            :name="TASK_STATUS[col].icon"
            class="size-4 text-muted"
          />
          <h2 class="text-sm font-medium text-highlighted">
            {{ TASK_STATUS[col].label }}
          </h2>
          <span class="text-xs text-dimmed">{{ byStatus[col].length }}</span>
        </header>
        <div class="flex min-h-16 flex-1 flex-col gap-2 overflow-y-auto px-2 pb-2">
          <button
            v-for="t in byStatus[col]"
            :key="t.id"
            type="button"
            draggable="true"
            class="cursor-grab active:cursor-grabbing focus-visible:outline-2 focus-visible:outline-primary rounded-lg"
            :class="dragging?.id === t.id ? 'opacity-50' : ''"
            @dragstart="dragging = t"
            @dragend="dragging = null; over = null"
            @click="show(t)"
          >
            <TaskCard :task="t" />
          </button>
        </div>
      </section>
    </div>

    <!-- Lista -->
    <UCard
      v-else
      :ui="{ body: 'p-0 sm:p-0' }"
      class="min-h-0 overflow-y-auto"
    >
      <p
        v-if="!tasks.length"
        class="p-6 text-center text-sm text-muted"
      >
        Nenhuma tarefa com esses filtros.
      </p>
      <ul
        v-else
        class="divide-y divide-default"
      >
        <li
          v-for="t in tasks"
          :key="t.id"
        >
          <button
            type="button"
            class="flex w-full items-center gap-3 px-4 py-2.5 text-left hover:bg-elevated/60"
            @click="show(t)"
          >
            <UIcon
              :name="TASK_PRIORITY[t.priority].icon"
              class="size-4 shrink-0"
              :class="TASK_PRIORITY[t.priority].class"
            />
            <span class="w-16 shrink-0 font-mono text-xs text-muted">{{ t.identifier }}</span>
            <UIcon
              :name="TASK_STATUS[t.status].icon"
              class="size-4 shrink-0 text-muted"
            />
            <span class="min-w-0 flex-1 truncate text-sm text-highlighted">{{ t.title }}</span>
            <span class="hidden text-xs text-muted sm:inline">{{ t.project.name }}</span>
            <AgentAvatar
              v-if="t.assignee"
              :src="t.assignee.avatar_url"
              :name="t.assignee.name"
              class="size-6 text-[9px]"
            />
            <span class="hidden w-20 text-right text-xs text-dimmed md:inline">{{ timeAgo(t.updated_at) }}</span>
          </button>
        </li>
      </ul>
    </UCard>

    <TaskCreateModal
      v-model:open="createOpen"
      @created="show"
    />
    <TaskDetail
      :identifier="openTask"
      @close="router.push({ query: { ...route.query, t: undefined } })"
    />
  </div>
</template>
