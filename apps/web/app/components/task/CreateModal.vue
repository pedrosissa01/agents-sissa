<script setup lang="ts">
import type { ApiItem, Task, TaskPriority } from '@sissa/contracts'

const props = defineProps<{ defaults?: { project_id?: string, title?: string, description?: string, source_message_id?: string, parent_id?: string } }>()
const open = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ created: [task: Task] }>()

const { $api } = useNuxtApp()
const toast = useToast()
const { data: projects } = useProjects()

const blank = () => ({
  project_id: props.defaults?.project_id ?? '',
  title: props.defaults?.title ?? '',
  description: props.defaults?.description ?? '',
  priority: 'medium' as TaskPriority,
  assignee_agent_id: undefined as string | undefined,
  due_at: '',
  criteria: [] as string[],
})
const form = reactive(blank())
const saving = ref(false)
const error = ref<string | null>(null)

watch(open, (v) => {
  if (v) {
    Object.assign(form, blank())
    error.value = null
    if (!form.project_id && projects.value.length === 1) form.project_id = projects.value[0]!.id
  }
})

const projectAgents = computed(() => projects.value.find(p => p.id === form.project_id)?.agents ?? [])
watch(() => form.project_id, () => {
  if (form.assignee_agent_id && !projectAgents.value.some(a => a.id === form.assignee_agent_id)) form.assignee_agent_id = undefined
})

async function save() {
  saving.value = true
  error.value = null
  try {
    const res = await $api<ApiItem<Task>>('/api/tasks', {
      method: 'POST',
      body: {
        project_id: form.project_id,
        title: form.title,
        description: form.description || null,
        priority: form.priority,
        status: 'pending',
        assignee_agent_id: form.assignee_agent_id ?? null,
        due_at: form.due_at || null,
        acceptance_criteria: form.criteria.map(text => ({ text, done: false })),
        source_message_id: props.defaults?.source_message_id ?? null,
        parent_id: props.defaults?.parent_id ?? null,
      },
    })
    toast.add({ title: `${res.data.identifier} criada`, color: 'success' })
    emit('created', res.data)
    open.value = false
  }
  catch (e) {
    error.value = apiErrorMessage(e)
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <UModal
    v-model:open="open"
    :title="defaults?.parent_id ? 'Nova subtarefa' : 'Nova tarefa'"
    :ui="{ content: 'sm:max-w-2xl' }"
  >
    <template #body>
      <form
        id="task-create"
        class="grid gap-4 sm:grid-cols-2"
        @submit.prevent="save"
      >
        <UAlert
          v-if="error"
          color="error"
          variant="subtle"
          :title="error"
          class="sm:col-span-2"
        />
        <UFormField
          label="Projeto"
          required
        >
          <USelect
            v-model="form.project_id"
            class="w-full"
            :items="projects.map(p => ({ label: `${p.key} · ${p.name}`, value: p.id }))"
            placeholder="Selecione"
            :disabled="!!defaults?.parent_id"
          />
        </UFormField>
        <UFormField label="Prioridade">
          <USelect
            v-model="form.priority"
            class="w-full"
            :items="Object.entries(TASK_PRIORITY).map(([value, p]) => ({ label: p.label, value, icon: p.icon }))"
          />
        </UFormField>
        <UFormField
          label="Título"
          required
          class="sm:col-span-2"
        >
          <UInput
            v-model="form.title"
            class="w-full"
            :maxlength="200"
            autofocus
          />
        </UFormField>
        <UFormField
          label="Descrição"
          class="sm:col-span-2"
          help="Markdown"
        >
          <UTextarea
            v-model="form.description"
            class="w-full"
            :rows="4"
            autoresize
            :maxlength="50000"
          />
        </UFormField>
        <UFormField
          label="Responsável"
          :help="form.project_id && !projectAgents.length ? 'Nenhum agente vinculado ao projeto' : undefined"
        >
          <USelect
            v-model="form.assignee_agent_id"
            class="w-full"
            :items="projectAgents.map(a => ({ label: a.name, value: a.id, avatar: a.avatar_url ? { src: a.avatar_url } : undefined }))"
            placeholder="Sem responsável"
            :disabled="!projectAgents.length"
          />
        </UFormField>
        <UFormField label="Prazo">
          <UInput
            v-model="form.due_at"
            type="date"
            class="w-full"
          />
        </UFormField>
        <UFormField
          label="Critérios de aceite"
          class="sm:col-span-2"
          help="Enter para adicionar"
        >
          <UInputTags
            v-model="form.criteria"
            class="w-full"
            placeholder="Ex.: Retorna 201 ao criar"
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
          @click="open = false"
        />
        <UButton
          type="submit"
          form="task-create"
          label="Criar tarefa"
          :loading="saving"
          :disabled="!form.project_id || !form.title.trim()"
        />
      </div>
    </template>
  </UModal>
</template>
