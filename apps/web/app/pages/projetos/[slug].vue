<script setup lang="ts">
import type { ApiItem, Project } from '@sissa/contracts'

definePageMeta({ breadcrumb: 'Detalhes' })
const route = useRoute()
const { $api } = useNuxtApp()
const toast = useToast()
const canManage = useCanManage()
const slug = computed(() => String(route.params.slug))
const { data: agents } = useAgents()

const { data: project, status, error, refresh } = useAsyncData(`project:${slug.value}`, () =>
  $api<ApiItem<Project>>(`/api/projects/${slug.value}`).then(r => r.data), { server: false, watch: [slug] })

useHead(() => ({ title: `${project.value?.name ?? 'Projeto'} · Sissa Agents` }))

const form = reactive({
  name: '',
  description: '',
  status: 'active' as Project['status'],
  color: '#C97D60',
  stack: [] as string[],
  repositories: [] as { url: string, branch: string }[],
  instructions: '',
  agent_ids: [] as string[],
})
const saving = ref(false)
const pickAgents = ref(false)

watch(project, (p) => {
  if (!p) return
  Object.assign(form, {
    name: p.name,
    description: p.description ?? '',
    status: p.status,
    color: p.color ?? '#C97D60',
    stack: [...p.stack],
    repositories: p.repositories.map(r => ({ url: r.url, branch: r.branch ?? '' })),
    instructions: p.instructions ?? '',
    agent_ids: (p.agents ?? []).map(a => a.id),
  })
}, { immediate: true })

const linkedAgents = computed(() => form.agent_ids.map(id => agents.value.find(a => a.id === id)).filter(a => !!a))

async function save() {
  saving.value = true
  try {
    await $api(`/api/projects/${project.value!.id}`, {
      method: 'PATCH',
      body: {
        ...form,
        description: form.description || null,
        instructions: form.instructions || null,
        repositories: form.repositories.filter(r => r.url.trim()).map(r => ({ url: r.url.trim(), branch: r.branch.trim() || null })),
      },
    })
    toast.add({ title: 'Projeto salvo', color: 'success' })
    await Promise.all([refresh(), refreshNuxtData('projects')])
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="mx-auto w-full max-w-4xl space-y-6">
    <USkeleton
      v-if="status === 'pending' && !project"
      class="h-64 w-full rounded-xl"
    />
    <UEmpty
      v-else-if="error"
      icon="i-lucide-folder-x"
      title="Projeto não encontrado"
      variant="naked"
      :actions="[{ label: 'Voltar', to: '/projetos', color: 'neutral', variant: 'outline' }]"
    />

    <form
      v-else-if="project"
      class="space-y-6"
      @submit.prevent="save"
    >
      <header class="flex flex-wrap items-center gap-4">
        <span
          class="flex size-14 items-center justify-center rounded-xl text-lg font-semibold text-white"
          :style="{ background: form.color }"
        >
          {{ form.name.slice(0, 2).toUpperCase() }}
        </span>
        <div class="min-w-0 flex-1">
          <h1 class="text-2xl font-semibold tracking-tight text-highlighted">
            {{ project.name }}
          </h1>
          <p class="text-xs text-muted">
            Atualizado {{ timeAgo(project.updated_at) }}
          </p>
        </div>
        <UButton
          v-if="canManage"
          type="submit"
          label="Salvar"
          icon="i-lucide-check"
          :loading="saving"
        />
      </header>

      <UCard>
        <template #header>
          <h2 class="text-sm font-semibold text-highlighted">
            Geral
          </h2>
        </template>
        <div class="grid gap-4 sm:grid-cols-[1fr_10rem_6rem]">
          <UFormField label="Nome">
            <UInput
              v-model="form.name"
              class="w-full"
              :disabled="!canManage"
              :maxlength="120"
            />
          </UFormField>
          <UFormField label="Status">
            <USelect
              v-model="form.status"
              class="w-full"
              :disabled="!canManage"
              :items="[{ label: 'Ativo', value: 'active' }, { label: 'Pausado', value: 'paused' }, { label: 'Arquivado', value: 'archived' }]"
            />
          </UFormField>
          <UFormField label="Cor">
            <input
              v-model="form.color"
              type="color"
              class="h-8 w-full cursor-pointer rounded-md bg-transparent"
              :disabled="!canManage"
              aria-label="Cor do projeto"
            >
          </UFormField>
          <UFormField
            label="Descrição"
            class="sm:col-span-3"
          >
            <UTextarea
              v-model="form.description"
              class="w-full"
              :rows="3"
              :disabled="!canManage"
              :maxlength="5000"
            />
          </UFormField>
          <UFormField
            label="Stack tecnológica"
            class="sm:col-span-3"
            help="Enter para adicionar"
          >
            <UInputTags
              v-model="form.stack"
              class="w-full"
              :disabled="!canManage"
            />
          </UFormField>
        </div>
      </UCard>

      <UCard>
        <template #header>
          <div class="flex items-center justify-between">
            <h2 class="text-sm font-semibold text-highlighted">
              Agentes vinculados
            </h2>
            <UButton
              v-if="canManage"
              size="xs"
              variant="soft"
              :icon="pickAgents ? 'i-lucide-check' : 'i-lucide-user-plus'"
              :label="pickAgents ? 'Concluir' : 'Editar'"
              @click="pickAgents = !pickAgents"
            />
          </div>
          <p class="text-xs text-muted mt-1">
            Somente agentes vinculados acessam o contexto deste projeto.
          </p>
        </template>
        <ChatAgentPicker
          v-if="pickAgents"
          v-model="form.agent_ids"
          :agents="agents"
          multiple
        />
        <div
          v-else-if="linkedAgents.length"
          class="flex flex-wrap gap-2"
        >
          <span
            v-for="a in linkedAgents"
            :key="a.id"
            class="inline-flex items-center gap-2 rounded-full bg-elevated py-1 pl-1 pr-3 text-sm ring-1 ring-default"
          >
            <AgentAvatar
              :src="a.avatar_url"
              :name="a.name"
              class="size-6 text-[9px]"
            />
            {{ a.name }}
          </span>
        </div>
        <p
          v-else
          class="text-sm text-dimmed"
        >
          Nenhum agente vinculado.
        </p>
      </UCard>

      <UCard>
        <template #header>
          <div class="flex items-center justify-between">
            <h2 class="text-sm font-semibold text-highlighted">
              Repositórios
            </h2>
            <UButton
              v-if="canManage"
              size="xs"
              variant="soft"
              icon="i-lucide-plus"
              label="Adicionar"
              @click="form.repositories.push({ url: '', branch: '' })"
            />
          </div>
        </template>
        <ProjectRepositoriesEditor
          v-model="form.repositories"
          :disabled="!canManage"
        />
      </UCard>

      <UCard>
        <template #header>
          <h2 class="text-sm font-semibold text-highlighted">
            Instruções do projeto
          </h2>
          <p class="text-xs text-muted mt-1">
            Equivalente ao CLAUDE.md: regras, convenções e contexto que os agentes recebem ao trabalhar neste projeto (Markdown).
          </p>
        </template>
        <UTextarea
          v-model="form.instructions"
          class="w-full font-mono text-xs"
          :rows="14"
          autoresize
          :disabled="!canManage"
          :maxlength="100000"
          placeholder="# Contexto&#10;&#10;# Convenções&#10;&#10;# Comandos"
        />
      </UCard>
    </form>
  </div>
</template>
