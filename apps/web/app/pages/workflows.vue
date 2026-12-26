<script setup lang="ts">
import type { ApiItem, Command, Workflow, WorkflowStep } from '@sissa/contracts'

useHead({ title: 'Workflows · Sissa Agents' })
const { $api } = useNuxtApp()
const toast = useToast()
const canManage = useCanManage()
const { data: agents } = useAgents()
const { data: projects } = useProjects()

const { data: workflows, refresh } = useAsyncData('workflows', () =>
  $api<{ data: Workflow[] }>('/api/workflows').then(r => r.data), { server: false, default: () => [] as Workflow[] })

const selected = ref<Workflow | null>(null)
const draft = reactive({ name: '', description: '', max_parallel: 2, steps: [] as WorkflowStep[] })
const isNew = ref(false)

function edit(w: Workflow | null) {
  isNew.value = !w
  selected.value = w
  Object.assign(draft, w
    ? { name: w.name, description: w.description ?? '', max_parallel: w.max_parallel, steps: structuredClone(toRaw(w.steps)) }
    : { name: '', description: '', max_parallel: 2, steps: [{ key: 'etapa-1', title: '', depends_on: [] }] })
}

function addStep() {
  const n = draft.steps.length + 1
  draft.steps.push({ key: `etapa-${n}`, title: '', depends_on: n > 1 ? [draft.steps[n - 2]!.key] : [] })
}
function removeStep(i: number) {
  const key = draft.steps[i]!.key
  draft.steps.splice(i, 1)
  draft.steps.forEach((s) => {
    s.depends_on = (s.depends_on ?? []).filter(d => d !== key)
  })
}
function move(i: number, delta: number) {
  const j = i + delta
  if (j < 0 || j >= draft.steps.length) return
  const [s] = draft.steps.splice(i, 1)
  draft.steps.splice(j, 0, s!)
}

const graphNodes = computed(() => draft.steps.map(s => ({
  key: s.key, title: s.title || s.key, kind: s.requires_approval ? 'checkpoint' as const : 'work' as const,
  agent: agents.value.find(a => a.slug === s.agent) ?? null, depends_on: s.depends_on ?? [],
})))

const saving = ref(false)
async function save() {
  saving.value = true
  try {
    const body = { ...draft, steps: draft.steps.map(s => ({ ...s, agent: s.requires_approval ? null : (s.agent || null) })) }
    const res = isNew.value
      ? await $api<ApiItem<Workflow>>('/api/workflows', { method: 'POST', body })
      : await $api<ApiItem<Workflow>>(`/api/workflows/${selected.value!.id}`, { method: 'PUT', body })
    toast.add({ title: isNew.value ? 'Workflow criado' : `Salvo (v${res.data.version})`, color: 'success' })
    await refresh()
    edit(res.data)
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    saving.value = false
  }
}

async function remove() {
  if (!selected.value || !confirm(`Excluir o workflow "${selected.value.name}"?`)) return
  await $api(`/api/workflows/${selected.value.id}`, { method: 'DELETE' })
  selected.value = null
  await refresh()
}

// ---- Executar ----
const runOpen = ref(false)
const run = reactive({ project_id: '', note: '' })
const running = ref(false)
async function execute() {
  if (!selected.value) return
  running.value = true
  try {
    const res = await $api<ApiItem<Command>>(`/api/workflows/${selected.value.id}/run`, { method: 'POST', body: run })
    runOpen.value = false
    await navigateTo(`/comando?c=${res.data.id}`)
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    running.value = false
  }
}
</script>

<template>
  <div class="grid h-full min-h-0 gap-4 lg:grid-cols-[20rem_1fr]">
    <aside class="flex min-h-0 flex-col gap-2">
      <div class="flex items-center justify-between">
        <h1 class="text-xl font-semibold tracking-tight text-highlighted">
          Workflows
        </h1>
        <UButton
          v-if="canManage"
          icon="i-lucide-plus"
          size="sm"
          label="Novo"
          aria-label="Novo workflow"
          @click="edit(null)"
        />
      </div>
      <div class="min-h-0 flex-1 space-y-2 overflow-y-auto pr-1">
        <button
          v-for="w in workflows"
          :key="w.id"
          type="button"
          class="w-full rounded-lg bg-default p-3 text-left ring-1 ring-default hover:bg-elevated/60"
          :class="selected?.id === w.id ? 'ring-primary' : ''"
          @click="edit(w)"
        >
          <p class="flex items-center gap-2 text-sm font-medium text-highlighted">
            <UIcon
              name="i-lucide-workflow"
              class="size-4 text-primary"
            />{{ w.name }}
            <UBadge
              v-if="w.is_system"
              label="Modelo"
              size="sm"
              variant="outline"
              color="neutral"
              class="ml-auto"
            />
          </p>
          <p class="mt-1 line-clamp-2 text-xs text-muted">
            {{ w.description }}
          </p>
          <p class="mt-1 text-xs text-dimmed">
            {{ w.steps.length }} etapas · v{{ w.version }}
          </p>
        </button>
      </div>
    </aside>

    <section class="min-h-0 overflow-y-auto">
      <UEmpty
        v-if="!selected && !isNew"
        icon="i-lucide-workflow"
        title="Selecione um workflow"
        description="Workflows criam um comando com plano pronto: etapas, agentes, dependências, paralelismo e aprovações humanas."
        variant="naked"
        class="py-24"
      />
      <form
        v-else
        class="space-y-4"
        @submit.prevent="save"
      >
        <div class="flex flex-wrap items-center gap-2">
          <UInput
            v-model="draft.name"
            placeholder="Nome do workflow"
            size="lg"
            class="min-w-64 flex-1"
            :disabled="!canManage"
          />
          <UButton
            v-if="selected"
            icon="i-lucide-play"
            label="Executar"
            color="primary"
            variant="soft"
            @click="run.project_id = projects[0]?.id ?? ''; runOpen = true"
          />
          <UButton
            v-if="canManage"
            type="submit"
            icon="i-lucide-check"
            :label="isNew ? 'Criar' : 'Salvar nova versão'"
            :loading="saving"
            :disabled="!draft.name.trim() || !draft.steps.length || draft.steps.some(s => !s.title.trim())"
          />
          <UButton
            v-if="canManage && selected"
            icon="i-lucide-trash-2"
            color="error"
            variant="ghost"
            square
            aria-label="Excluir workflow"
            @click="remove"
          />
        </div>
        <UTextarea
          v-model="draft.description"
          :rows="2"
          autoresize
          placeholder="Descrição"
          class="w-full"
          :disabled="!canManage"
        />
        <div class="flex items-center gap-2 text-sm">
          <span class="text-muted">Etapas em paralelo (máx.):</span>
          <USelect
            v-model="draft.max_parallel"
            :items="[1, 2, 3, 4, 5].map(n => ({ label: String(n), value: n }))"
            size="sm"
            class="w-20"
            :disabled="!canManage"
          />
        </div>

        <UCard v-if="graphNodes.length">
          <template #header>
            <h2 class="text-sm font-semibold text-highlighted">
              Grafo de dependências
            </h2>
          </template>
          <OrchestrationGraph :nodes="graphNodes" />
        </UCard>

        <div class="space-y-3">
          <WorkflowStepEditor
            v-for="(s, i) in draft.steps"
            :key="i"
            v-model="draft.steps[i]!"
            :index="i"
            :other-keys="draft.steps.filter((_, j) => j !== i).map(x => x.key)"
            :agents="agents"
            :disabled="!canManage"
            @remove="removeStep(i)"
            @up="move(i, -1)"
            @down="move(i, 1)"
          />
          <UButton
            v-if="canManage"
            icon="i-lucide-plus"
            label="Adicionar etapa"
            variant="soft"
            color="neutral"
            :disabled="draft.steps.length >= 20"
            @click="addStep"
          />
        </div>
      </form>
    </section>

    <UModal
      v-model:open="runOpen"
      :title="`Executar: ${selected?.name}`"
      description="Cria um comando com o plano do workflow. Os agentes precisam estar vinculados ao projeto escolhido."
    >
      <template #body>
        <div class="space-y-3">
          <UFormField label="Projeto">
            <USelect
              v-model="run.project_id"
              class="w-full"
              :items="projects.map(p => ({ label: p.name, value: p.id }))"
            />
          </UFormField>
          <UFormField label="Contexto adicional (opcional)">
            <UTextarea
              v-model="run.note"
              :rows="3"
              class="w-full"
              placeholder="Ex.: funcionalidade de checkout com PIX"
            />
          </UFormField>
        </div>
      </template>
      <template #footer>
        <div class="flex w-full justify-end gap-2">
          <UButton
            color="neutral"
            variant="ghost"
            label="Cancelar"
            @click="runOpen = false"
          />
          <UButton
            icon="i-lucide-play"
            label="Executar"
            :loading="running"
            :disabled="!run.project_id"
            @click="execute"
          />
        </div>
      </template>
    </UModal>
  </div>
</template>
