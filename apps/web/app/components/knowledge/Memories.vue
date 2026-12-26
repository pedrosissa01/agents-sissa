<script setup lang="ts">
import type { ApiCollection, Memory, MemoryCategory } from '@sissa/contracts'
import { refDebounced } from '@vueuse/core'

const props = defineProps<{ agentId?: string, projectId?: string, compact?: boolean }>()

const { $api } = useNuxtApp()
const toast = useToast()
const canManage = useCanManage()
const { data: agents } = useAgents()
const { data: projects } = useProjects()

const ALL = '__all'
const scope = ref<string>(ALL)
const q = ref('')
const search = refDebounced(q, 300)

const { data: memories, status, refresh } = useAsyncData(`memories:${props.agentId ?? ''}:${props.projectId ?? ''}`, () =>
  $api<ApiCollection<Memory>>('/api/memories', {
    query: { scope: scope.value === ALL ? undefined : scope.value, q: search.value || undefined, agent: props.agentId, project: props.projectId },
  }).then(r => r.data), { server: false, default: () => [] as Memory[], watch: [scope, search] })

// ---- Nova memória / edição ----
const formOpen = ref(false)
const editing = ref<Memory | null>(null)
const form = reactive({ scope: 'organization' as 'organization' | 'project' | 'agent', agent_id: '', project_id: '', category: 'note' as MemoryCategory, content: '', importance: 3, tags: [] as string[] })

function openNew() {
  editing.value = null
  Object.assign(form, {
    scope: props.agentId ? 'agent' : props.projectId ? 'project' : 'organization',
    agent_id: props.agentId ?? '', project_id: props.projectId ?? '', category: 'note', content: '', importance: 3, tags: [],
  })
  formOpen.value = true
}
function openEdit(m: Memory) {
  editing.value = m
  Object.assign(form, { category: m.category, content: m.content, importance: m.importance, tags: [...m.tags] })
  formOpen.value = true
}

const saving = ref(false)
async function save() {
  saving.value = true
  try {
    if (editing.value) {
      await $api(`/api/memories/${editing.value.id}`, { method: 'PATCH', body: { category: form.category, content: form.content, importance: form.importance, tags: form.tags } })
    }
    else {
      await $api('/api/memories', { method: 'POST', body: { ...form, agent_id: form.agent_id || null, project_id: form.project_id || null } })
    }
    formOpen.value = false
    await refresh()
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    saving.value = false
  }
}

async function remove(m: Memory) {
  if (!confirm('Excluir esta memória? Os agentes deixarão de considerá-la.')) return
  try {
    await $api(`/api/memories/${m.id}`, { method: 'DELETE' })
    await refresh()
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
}

const scopeItems = computed(() => [{ label: 'Todos os escopos', value: ALL }, ...Object.entries(MEMORY_SCOPE).map(([value, s]) => ({ label: s.label, value, icon: s.icon }))])
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center gap-2">
      <USelect
        v-if="!agentId && !projectId"
        v-model="scope"
        :items="scopeItems"
        size="sm"
        class="w-44"
      />
      <UInput
        v-model="q"
        icon="i-lucide-search"
        placeholder="Buscar memórias"
        size="sm"
        class="w-56"
      />
      <UButton
        class="ml-auto"
        size="sm"
        icon="i-lucide-plus"
        label="Nova memória"
        @click="openNew"
      />
    </div>

    <div
      v-if="status === 'pending' && !memories.length"
      class="space-y-2"
    >
      <USkeleton
        v-for="i in 3"
        :key="i"
        class="h-16 w-full"
      />
    </div>
    <UEmpty
      v-else-if="!memories.length"
      icon="i-lucide-brain"
      title="Nenhuma memória"
      description="Agentes registram decisões e preferências via MCP; você também pode adicionar e revisar aqui."
      variant="naked"
      class="py-10"
    />
    <ul
      v-else
      class="space-y-2"
    >
      <li
        v-for="m in memories"
        :key="m.id"
        class="group rounded-lg bg-default p-3 ring-1 ring-default"
      >
        <div class="flex flex-wrap items-center gap-1.5 text-xs text-muted">
          <UBadge
            :icon="MEMORY_SCOPE[m.scope].icon"
            :label="MEMORY_SCOPE[m.scope].label"
            color="neutral"
            variant="subtle"
            size="sm"
          />
          <UBadge
            :label="MEMORY_CATEGORY[m.category]"
            color="primary"
            variant="subtle"
            size="sm"
          />
          <span v-if="m.agent">· {{ m.agent.name }}</span>
          <span v-if="m.project">· {{ m.project.name }}</span>
          <span
            class="ml-1 text-warning"
            :aria-label="`Importância ${m.importance} de 5`"
          >{{ '★'.repeat(m.importance) }}<span class="text-dimmed">{{ '★'.repeat(5 - m.importance) }}</span></span>
          <span class="ml-auto">{{ m.created_by.name }} · {{ timeAgo(m.updated_at) }}</span>
          <UButton
            icon="i-lucide-pencil"
            size="xs"
            variant="ghost"
            color="neutral"
            square
            class="opacity-0 group-hover:opacity-100 focus:opacity-100"
            aria-label="Editar memória"
            @click="openEdit(m)"
          />
          <UButton
            v-if="canManage"
            icon="i-lucide-trash-2"
            size="xs"
            variant="ghost"
            color="error"
            square
            class="opacity-0 group-hover:opacity-100 focus:opacity-100"
            aria-label="Excluir memória"
            @click="remove(m)"
          />
        </div>
        <p class="mt-1.5 whitespace-pre-wrap text-sm text-default">
          {{ m.content }}
        </p>
        <div
          v-if="m.tags.length"
          class="mt-1.5 flex flex-wrap gap-1"
        >
          <span
            v-for="t in m.tags"
            :key="t"
            class="text-xs text-primary"
          >#{{ t }}</span>
        </div>
      </li>
    </ul>

    <UModal
      v-model:open="formOpen"
      :title="editing ? 'Editar memória' : 'Nova memória'"
    >
      <template #body>
        <form
          id="memory-form"
          class="space-y-3"
          @submit.prevent="save"
        >
          <div
            v-if="!editing"
            class="grid gap-3 sm:grid-cols-2"
          >
            <UFormField label="Escopo">
              <USelect
                v-model="form.scope"
                class="w-full"
                :items="[{ label: 'Organização', value: 'organization' }, { label: 'Projeto', value: 'project' }, { label: 'Agente', value: 'agent' }]"
                :disabled="!!agentId || !!projectId"
              />
            </UFormField>
            <UFormField
              v-if="form.scope === 'agent'"
              label="Agente"
            >
              <USelect
                v-model="form.agent_id"
                class="w-full"
                :items="agents.map(a => ({ label: a.name, value: a.id }))"
                placeholder="Selecione"
                :disabled="!!agentId"
              />
            </UFormField>
            <UFormField
              v-if="form.scope === 'project'"
              label="Projeto"
            >
              <USelect
                v-model="form.project_id"
                class="w-full"
                :items="projects.map(p => ({ label: p.name, value: p.id }))"
                placeholder="Selecione"
                :disabled="!!projectId"
              />
            </UFormField>
          </div>
          <div class="grid gap-3 sm:grid-cols-2">
            <UFormField label="Categoria">
              <USelect
                v-model="form.category"
                class="w-full"
                :items="Object.entries(MEMORY_CATEGORY).map(([value, label]) => ({ label, value }))"
              />
            </UFormField>
            <UFormField label="Importância">
              <USelect
                v-model="form.importance"
                class="w-full"
                :items="[1, 2, 3, 4, 5].map(n => ({ label: `${'★'.repeat(n)} (${n})`, value: n }))"
              />
            </UFormField>
          </div>
          <UFormField label="Conteúdo">
            <UTextarea
              v-model="form.content"
              class="w-full"
              :rows="4"
              autoresize
              :maxlength="20000"
            />
          </UFormField>
          <UFormField label="Tags">
            <UInputTags
              v-model="form.tags"
              class="w-full"
            />
          </UFormField>
        </form>
      </template>
      <template #footer>
        <div class="flex w-full justify-end gap-2">
          <UButton
            color="neutral"
            variant="ghost"
            label="Cancelar"
            @click="formOpen = false"
          />
          <UButton
            type="submit"
            form="memory-form"
            label="Salvar"
            :loading="saving"
            :disabled="!form.content.trim() || (!editing && form.scope === 'agent' && !form.agent_id) || (!editing && form.scope === 'project' && !form.project_id)"
          />
        </div>
      </template>
    </UModal>
  </div>
</template>
