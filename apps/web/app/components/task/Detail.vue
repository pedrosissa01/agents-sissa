<script setup lang="ts">
import type { ApiCollection, ApiItem, Artifact, Task } from '@sissa/contracts'

const props = defineProps<{ identifier: string | null }>()
const emit = defineEmits<{ close: [] }>()

const { $api } = useNuxtApp()
const toast = useToast()
const canManage = useCanManage()
const { data: projects } = useProjects()

const task = ref<Task | null>(null)
const artifacts = ref<Artifact[]>([])
const loading = ref(false)
const notFound = ref(false)
const open = computed({ get: () => !!props.identifier, set: v => !v && emit('close') })
const tab = ref('atividade')

async function load() {
  if (!props.identifier) return
  loading.value = true
  notFound.value = false
  try {
    task.value = (await $api<ApiItem<Task>>(`/api/tasks/${props.identifier}`)).data
    artifacts.value = (await $api<ApiCollection<Artifact>>('/api/artifacts', { query: { task: task.value.id } })).data
  }
  catch {
    notFound.value = true
    task.value = null
  }
  finally {
    loading.value = false
  }
}
watch(() => props.identifier, load, { immediate: true })

// Tempo real: recarrega se esta tarefa mudar.
const { user } = useAuth()
const realtime = useRealtime()
const onTask = (e: { task_id: string }) => {
  if (task.value && e.task_id === task.value.id) load()
}
onMounted(() => {
  const echo = realtime.connect()
  if (echo && user.value?.current_organization) echo.private(`organization.${user.value.current_organization.id}`).listen('.task.updated', onTask)
})
onBeforeUnmount(() => {
  if (user.value?.current_organization) realtime.echo?.private(`organization.${user.value.current_organization.id}`).stopListening('.task.updated', onTask)
})

const projectAgents = computed(() => projects.value.find(p => p.id === task.value?.project.id)?.agents ?? [])

async function patch(body: Record<string, unknown>) {
  if (!task.value) return
  try {
    task.value = (await $api<ApiItem<Task>>(`/api/tasks/${task.value.id}`, { method: 'PATCH', body })).data
    refreshNuxtData('tasks')
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
    await load()
  }
}

// ---- Edição inline ----
const editing = ref<'title' | 'description' | null>(null)
const draft = ref('')
function edit(field: 'title' | 'description') {
  editing.value = field
  draft.value = (task.value?.[field] ?? '') as string
}
async function commitEdit() {
  const field = editing.value
  editing.value = null
  if (!field || !task.value || draft.value === (task.value[field] ?? '')) return
  await patch({ [field]: draft.value || (field === 'description' ? null : task.value.title) })
}

function toggleCriterion(i: number) {
  if (!task.value) return
  const criteria = task.value.acceptance_criteria.map((c, idx) => idx === i ? { ...c, done: !c.done } : c)
  patch({ acceptance_criteria: criteria })
}
const newCriterion = ref('')
function addCriterion() {
  if (!task.value || !newCriterion.value.trim()) return
  patch({ acceptance_criteria: [...task.value.acceptance_criteria, { text: newCriterion.value.trim(), done: false }] })
  newCriterion.value = ''
}

// ---- Comentários ----
const comment = ref('')
const sending = ref(false)
async function sendComment() {
  if (!task.value || !comment.value.trim()) return
  sending.value = true
  try {
    task.value = (await $api<ApiItem<Task>>(`/api/tasks/${task.value.id}/comments`, { method: 'POST', body: { body: comment.value } })).data
    comment.value = ''
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    sending.value = false
  }
}

// ---- Dependências ----
const depInput = ref('')
async function addDependency() {
  if (!task.value || !depInput.value.trim()) return
  try {
    task.value = (await $api<ApiItem<Task>>(`/api/tasks/${task.value.id}/dependencies`, { method: 'POST', body: { depends_on: depInput.value.trim().toUpperCase() } })).data
    depInput.value = ''
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e, 'Tarefa não encontrada.'), color: 'error' })
  }
}
async function removeDependency(id: string) {
  if (!task.value) return
  task.value = (await $api<ApiItem<Task>>(`/api/tasks/${task.value.id}/dependencies/${id}`, { method: 'DELETE' })).data
}

// ---- Arquivos ----
const fileInput = ref<HTMLInputElement | null>(null)
const uploading = ref(false)
async function upload(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (!file || !task.value) return
  uploading.value = true
  const form = new FormData()
  form.append('file', file)
  try {
    await $api(`/api/tasks/${task.value.id}/artifacts`, { method: 'POST', body: form })
    await load()
  }
  catch (err) {
    toast.add({ title: apiErrorMessage(err), color: 'error' })
  }
  finally {
    uploading.value = false
    if (fileInput.value) fileInput.value.value = ''
  }
}

const subtaskOpen = ref(false)

async function remove() {
  if (!task.value || !confirm(`Excluir ${task.value.identifier}? Esta ação não pode ser desfeita.`)) return
  await $api(`/api/tasks/${task.value.id}`, { method: 'DELETE' })
  refreshNuxtData('tasks')
  emit('close')
}

const FIELD_LABEL: Record<string, string> = {
  created: 'criou a tarefa', status: 'alterou o status', priority: 'alterou a prioridade', assignee_agent_id: 'alterou o responsável',
  title: 'renomeou', description: 'editou a descrição', due_at: 'alterou o prazo', progress: 'atualizou o progresso',
  acceptance_criteria: 'atualizou os critérios', parent_id: 'alterou a tarefa-mãe', result: 'registrou o resultado',
  dependency_added: 'adicionou dependência', dependency_removed: 'removeu dependência',
}
function describeEvent(field: string, to: unknown): string {
  const base = FIELD_LABEL[field] ?? field
  if (field === 'status' && typeof to === 'string') return `${base} para ${TASK_STATUS[to as keyof typeof TASK_STATUS]?.label ?? to}`
  if (field === 'progress') return `${base} para ${to}%`
  if ((field === 'dependency_added') && to && typeof to === 'object') return `${base} ${(to as { task: string }).task}`
  return base
}
</script>

<template>
  <USlideover
    v-model:open="open"
    :ui="{ content: 'w-full sm:max-w-2xl', body: 'p-0 sm:p-0' }"
    :title="task?.identifier ?? 'Tarefa'"
  >
    <template #title>
      <span
        v-if="task"
        class="flex items-center gap-2 text-sm"
      >
        <span
          class="size-2.5 rounded-full"
          :style="{ background: task.project.color ?? 'var(--color-brand-terracota)' }"
        />
        <span class="font-mono text-muted">{{ task.identifier }}</span>
        <span class="text-muted">· {{ task.project.name }}</span>
      </span>
    </template>
    <template #actions>
      <UButton
        v-if="task && canManage"
        icon="i-lucide-trash-2"
        color="error"
        variant="ghost"
        size="sm"
        square
        aria-label="Excluir tarefa"
        @click="remove"
      />
    </template>

    <template #body>
      <div
        v-if="loading && !task"
        class="space-y-3 p-6"
      >
        <USkeleton class="h-7 w-2/3" />
        <USkeleton class="h-24 w-full" />
      </div>
      <UEmpty
        v-else-if="notFound"
        icon="i-lucide-search-x"
        title="Tarefa não encontrada"
        variant="naked"
        class="py-16"
      />

      <div
        v-else-if="task"
        class="space-y-6 p-6"
      >
        <!-- Título -->
        <UTextarea
          v-if="editing === 'title'"
          v-model="draft"
          autoresize
          :rows="1"
          class="w-full"
          :maxlength="200"
          autofocus
          @blur="commitEdit"
          @keydown.enter.prevent="commitEdit"
        />
        <h2
          v-else
          class="cursor-text text-xl font-semibold leading-snug text-highlighted"
          @click="edit('title')"
        >
          {{ task.title }}
        </h2>

        <!-- Propriedades -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
          <UFormField label="Status">
            <USelect
              :model-value="task.status"
              class="w-full"
              size="sm"
              :items="Object.entries(TASK_STATUS).map(([value, s]) => ({ label: s.label, value, icon: s.icon }))"
              @update:model-value="patch({ status: $event })"
            />
          </UFormField>
          <UFormField label="Prioridade">
            <USelect
              :model-value="task.priority"
              class="w-full"
              size="sm"
              :items="Object.entries(TASK_PRIORITY).map(([value, p]) => ({ label: p.label, value, icon: p.icon }))"
              @update:model-value="patch({ priority: $event })"
            />
          </UFormField>
          <UFormField label="Responsável">
            <USelect
              :model-value="task.assignee?.id ?? '__none'"
              class="w-full"
              size="sm"
              :items="[{ label: 'Ninguém', value: '__none' }, ...projectAgents.map(a => ({ label: a.name, value: a.id }))]"
              @update:model-value="patch({ assignee_agent_id: $event === '__none' ? null : $event })"
            />
          </UFormField>
          <UFormField label="Prazo">
            <UInput
              :model-value="task.due_at?.slice(0, 10) ?? ''"
              type="date"
              size="sm"
              class="w-full"
              @change="patch({ due_at: ($event.target as HTMLInputElement).value || null })"
            />
          </UFormField>
        </div>

        <div
          v-if="task.progress"
          class="space-y-1"
        >
          <div class="flex justify-between text-xs text-muted">
            <span>Progresso</span><span class="font-mono">{{ task.progress }}%</span>
          </div>
          <UProgress
            :model-value="task.progress"
            size="sm"
          />
        </div>

        <!-- Descrição -->
        <section>
          <h3 class="mb-1.5 text-xs font-medium uppercase tracking-wide text-muted">
            Descrição
          </h3>
          <UTextarea
            v-if="editing === 'description'"
            v-model="draft"
            autoresize
            :rows="5"
            class="w-full font-mono text-xs"
            autofocus
            @blur="commitEdit"
          />
          <button
            v-else
            type="button"
            class="block w-full rounded-md text-left hover:bg-elevated/50"
            @click="edit('description')"
          >
            <ChatMarkdown
              v-if="task.description"
              :source="task.description"
            />
            <span
              v-else
              class="text-sm italic text-dimmed"
            >Adicionar descrição…</span>
          </button>
        </section>

        <!-- Resultado -->
        <section
          v-if="task.result"
          class="rounded-lg bg-success/8 p-3 ring-1 ring-success/30"
        >
          <h3 class="mb-1.5 text-xs font-medium uppercase tracking-wide text-success">
            Resultado entregue
          </h3>
          <ChatMarkdown :source="task.result" />
        </section>

        <!-- Critérios -->
        <section>
          <h3 class="mb-1.5 text-xs font-medium uppercase tracking-wide text-muted">
            Critérios de aceite
            <span
              v-if="task.acceptance_criteria.length"
              class="normal-case tracking-normal"
            >· {{ task.acceptance_criteria.filter(c => c.done).length }}/{{ task.acceptance_criteria.length }}</span>
          </h3>
          <ul class="space-y-1">
            <li
              v-for="(c, i) in task.acceptance_criteria"
              :key="i"
            >
              <UCheckbox
                :model-value="c.done"
                :label="c.text"
                :ui="{ label: c.done ? 'line-through text-muted' : '' }"
                @update:model-value="toggleCriterion(i)"
              />
            </li>
          </ul>
          <form
            class="mt-2 flex gap-2"
            @submit.prevent="addCriterion"
          >
            <UInput
              v-model="newCriterion"
              placeholder="Novo critério"
              size="sm"
              class="flex-1"
            />
            <UButton
              type="submit"
              size="sm"
              variant="soft"
              icon="i-lucide-plus"
              :disabled="!newCriterion.trim()"
              aria-label="Adicionar critério"
            />
          </form>
        </section>

        <!-- Subtarefas -->
        <section>
          <div class="mb-1.5 flex items-center justify-between">
            <h3 class="text-xs font-medium uppercase tracking-wide text-muted">
              Subtarefas
            </h3>
            <UButton
              size="xs"
              variant="ghost"
              icon="i-lucide-plus"
              label="Subtarefa"
              @click="subtaskOpen = true"
            />
          </div>
          <p
            v-if="task.parent"
            class="mb-2 text-xs text-muted"
          >
            Subtarefa de <NuxtLink
              :to="{ query: { t: task.parent.identifier } }"
              class="font-mono text-primary"
            >{{ task.parent.identifier }}</NuxtLink> · {{ task.parent.title }}
          </p>
          <ul
            v-if="task.subtasks?.length"
            class="divide-y divide-default rounded-lg ring-1 ring-default"
          >
            <li
              v-for="s in task.subtasks"
              :key="s.id"
            >
              <NuxtLink
                :to="{ query: { t: s.identifier } }"
                class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-elevated/60"
              >
                <UIcon
                  :name="TASK_STATUS[s.status].icon"
                  class="size-4 text-muted"
                />
                <span class="font-mono text-xs text-muted">{{ s.identifier }}</span>
                <span class="flex-1 truncate">{{ s.title }}</span>
                <AgentAvatar
                  v-if="s.assignee"
                  :src="s.assignee.avatar_url"
                  :name="s.assignee.name"
                  class="size-5 text-[8px]"
                />
              </NuxtLink>
            </li>
          </ul>
        </section>

        <!-- Dependências -->
        <section>
          <h3 class="mb-1.5 text-xs font-medium uppercase tracking-wide text-muted">
            Depende de
          </h3>
          <div class="flex flex-wrap gap-1.5">
            <UBadge
              v-for="d in task.dependencies"
              :key="d.id"
              :color="d.status === 'done' ? 'success' : 'neutral'"
              variant="subtle"
              class="gap-1"
            >
              <NuxtLink
                :to="{ query: { t: d.identifier } }"
                class="font-mono"
              >{{ d.identifier }}</NuxtLink>
              <span class="max-w-40 truncate">{{ d.title }}</span>
              <button
                type="button"
                :aria-label="`Remover dependência ${d.identifier}`"
                @click="removeDependency(d.id)"
              >
                <UIcon
                  name="i-lucide-x"
                  class="size-3"
                />
              </button>
            </UBadge>
            <form
              class="flex gap-1"
              @submit.prevent="addDependency"
            >
              <UInput
                v-model="depInput"
                :placeholder="`${task.project.key}-1`"
                size="xs"
                class="w-24 font-mono"
                aria-label="Identificador da dependência"
              />
              <UButton
                type="submit"
                size="xs"
                variant="soft"
                icon="i-lucide-link"
                aria-label="Adicionar dependência"
                :disabled="!depInput.trim()"
              />
            </form>
          </div>
          <p
            v-if="task.dependents?.length"
            class="mt-2 text-xs text-muted"
          >
            Bloqueia: <NuxtLink
              v-for="d in task.dependents"
              :key="d.id"
              :to="{ query: { t: d.identifier } }"
              class="mr-1.5 font-mono text-primary"
            >{{ d.identifier }}</NuxtLink>
          </p>
        </section>

        <!-- Arquivos -->
        <section>
          <div class="mb-1.5 flex items-center justify-between">
            <h3 class="text-xs font-medium uppercase tracking-wide text-muted">
              Arquivos
            </h3>
            <UButton
              size="xs"
              variant="ghost"
              icon="i-lucide-paperclip"
              label="Anexar"
              :loading="uploading"
              @click="fileInput?.click()"
            />
            <input
              ref="fileInput"
              type="file"
              class="hidden"
              @change="upload"
            >
          </div>
          <ul
            v-if="artifacts.length"
            class="space-y-1"
          >
            <li
              v-for="a in artifacts"
              :key="a.id"
            >
              <a
                :href="a.download_url"
                class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-elevated"
              >
                <UIcon
                  name="i-lucide-file-text"
                  class="size-4 text-muted"
                />
                <span class="flex-1 truncate">{{ a.name }}</span>
                <span class="text-xs text-dimmed">{{ fileSize(a.size) }} · {{ a.created_by.name }}</span>
              </a>
            </li>
          </ul>
          <p
            v-else
            class="text-sm text-dimmed"
          >
            Nenhum arquivo.
          </p>
        </section>

        <!-- Atividade -->
        <section>
          <UTabs
            v-model="tab"
            :items="[{ label: 'Comentários', value: 'atividade' }, { label: 'Histórico', value: 'historico' }]"
            variant="link"
            size="sm"
            :content="false"
          />
          <div
            v-if="tab === 'atividade'"
            class="mt-3 space-y-3"
          >
            <div
              v-for="c in task.comments"
              :key="c.id"
              class="flex gap-2.5"
            >
              <AgentAvatar
                v-if="c.author.type === 'agent'"
                :src="c.author.avatar_url"
                :name="c.author.name"
                class="size-7 text-[10px]"
              />
              <UAvatar
                v-else
                :alt="c.author.name ?? 'Sistema'"
                size="sm"
              />
              <div
                class="min-w-0 flex-1 rounded-lg bg-elevated/60 px-3 py-2"
                :class="c.kind === 'result' ? 'ring-1 ring-success/30' : c.kind === 'system' ? 'opacity-80' : ''"
              >
                <p class="text-xs text-muted">
                  <span class="font-medium text-default">{{ c.author.name ?? 'Sistema' }}</span>
                  <UBadge
                    v-if="c.kind !== 'comment'"
                    :label="{ progress: 'progresso', result: 'resultado', system: 'sistema' }[c.kind]"
                    size="sm"
                    variant="subtle"
                    class="mx-1"
                  />
                  · {{ timeAgo(c.created_at) }}
                </p>
                <ChatMarkdown
                  :source="c.body"
                  class="mt-0.5 !text-sm"
                />
              </div>
            </div>
            <form
              class="flex gap-2"
              @submit.prevent="sendComment"
            >
              <UTextarea
                v-model="comment"
                :rows="1"
                autoresize
                placeholder="Comentar… (mencione o contexto para o agente)"
                class="flex-1"
                @keydown.enter.exact.prevent="sendComment"
              />
              <UButton
                type="submit"
                icon="i-lucide-send-horizontal"
                :loading="sending"
                :disabled="!comment.trim()"
                aria-label="Enviar comentário"
              />
            </form>
          </div>
          <ol
            v-else
            class="mt-3 space-y-2"
          >
            <li
              v-for="e in task.events"
              :key="e.id"
              class="flex items-baseline gap-2 text-xs"
            >
              <span class="size-1.5 shrink-0 translate-y-[-1px] rounded-full bg-(--ui-border-accented)" />
              <span><span class="font-medium text-default">{{ e.actor.name ?? 'Sistema' }}</span> <span class="text-muted">{{ describeEvent(e.field, e.to) }}</span></span>
              <time
                class="ml-auto shrink-0 text-dimmed"
                :title="dateTime(e.created_at)"
              >{{ timeAgo(e.created_at) }}</time>
            </li>
          </ol>
        </section>

        <p class="text-xs text-dimmed">
          Criada por {{ task.created_by.name ?? 'Sistema' }} {{ timeAgo(task.created_at) }}
          <template v-if="task.started_at">
            · iniciada {{ dateTime(task.started_at) }}
          </template>
          <template v-if="task.completed_at">
            · encerrada {{ dateTime(task.completed_at) }}
          </template>
        </p>
      </div>

      <TaskCreateModal
        v-if="task"
        v-model:open="subtaskOpen"
        :defaults="{ project_id: task.project.id, parent_id: task.id }"
        @created="load"
      />
    </template>
  </USlideover>
</template>
