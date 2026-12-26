<script setup lang="ts">
import type { Agent, AgentVersion, ApiItem } from '@sissa/contracts'

const route = useRoute()
const { $api } = useNuxtApp()
const toast = useToast()
const canManage = useCanManage()
const slug = computed(() => String(route.params.slug))

const { data: agent, status, error, refresh } = useAsyncData(`agent:${slug.value}`, () =>
  $api<ApiItem<Agent>>(`/api/agents/${slug.value}`).then(r => r.data), { server: false, watch: [slug] })
const { data: versions, refresh: refreshVersions } = useAsyncData(`agent-versions:${slug.value}`, () =>
  $api<{ data: AgentVersion[] }>(`/api/agents/${slug.value}/versions`).then(r => r.data), { server: false, default: () => [] as AgentVersion[], watch: [slug] })

definePageMeta({ breadcrumb: 'Perfil' })
useHead(() => ({ title: `${agent.value?.name ?? 'Agente'} · Sissa Agents` }))

const tab = ref('perfil')
const tabs = [
  { label: 'Perfil', value: 'perfil', icon: 'i-lucide-user-round' },
  { label: 'Prompt', value: 'prompt', icon: 'i-lucide-scroll-text' },
  { label: 'Versões', value: 'versoes', icon: 'i-lucide-history' },
  { label: 'Memória', value: 'memoria', icon: 'i-lucide-brain' },
]

// ---- Perfil ----
const profile = reactive({ name: '', role_title: '', description: '', personality: '', specialties: [] as string[], autonomy_level: 1, preferred_model: '' })
const savingProfile = ref(false)

// ---- Prompt ----
const prompt = reactive({ system_prompt: '', instructions: '' })
const publishing = ref(false)
const promptDirty = computed(() => !!agent.value?.current_version
  && (prompt.system_prompt !== agent.value.current_version.system_prompt || (prompt.instructions || null) !== (agent.value.current_version.instructions || null)))

watch(agent, (a) => {
  if (!a) return
  Object.assign(profile, {
    name: a.name,
    role_title: a.role_title,
    description: a.description,
    personality: a.personality ?? '',
    specialties: [...a.specialties],
    autonomy_level: a.autonomy_level,
    preferred_model: a.preferred_model ?? '',
  })
  prompt.system_prompt = a.current_version?.system_prompt ?? ''
  prompt.instructions = a.current_version?.instructions ?? ''
}, { immediate: true })

async function saveProfile() {
  savingProfile.value = true
  try {
    await $api(`/api/agents/${agent.value!.id}`, {
      method: 'PATCH',
      body: { ...profile, personality: profile.personality || null, preferred_model: profile.preferred_model || null },
    })
    toast.add({ title: 'Perfil salvo', color: 'success' })
    await Promise.all([refresh(), refreshNuxtData('agents')])
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    savingProfile.value = false
  }
}

async function publish() {
  publishing.value = true
  try {
    await $api(`/api/agents/${agent.value!.id}/versions`, { method: 'POST', body: { system_prompt: prompt.system_prompt, instructions: prompt.instructions || null } })
    toast.add({ title: 'Nova versão publicada', color: 'success' })
    await Promise.all([refresh(), refreshVersions()])
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    publishing.value = false
  }
}

async function restore(v: AgentVersion) {
  try {
    await $api(`/api/agents/${agent.value!.id}/versions/${v.id}/restore`, { method: 'POST' })
    toast.add({ title: `Versão ${v.version} restaurada como nova versão`, color: 'success' })
    await Promise.all([refresh(), refreshVersions()])
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
}

const removing = ref(false)
async function remove() {
  if (!agent.value || !confirm(`Excluir o agente ${agent.value.name}?`)) return
  removing.value = true
  try {
    await $api(`/api/agents/${agent.value.id}`, { method: 'DELETE' })
    await refreshNuxtData('agents')
    await navigateTo('/agentes')
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    removing.value = false
  }
}

const opening = ref(false)
async function chat() {
  opening.value = true
  try {
    await openDirectConversation(agent.value!.id)
  }
  finally {
    opening.value = false
  }
}
</script>

<template>
  <div class="mx-auto w-full max-w-4xl space-y-6">
    <div
      v-if="status === 'pending' && !agent"
      class="flex items-center gap-4"
    >
      <USkeleton class="size-24 rounded-2xl" />
      <div class="space-y-2">
        <USkeleton class="h-6 w-40" />
        <USkeleton class="h-4 w-56" />
      </div>
    </div>
    <UEmpty
      v-else-if="error"
      icon="i-lucide-bot"
      title="Agente não encontrado"
      variant="naked"
      :actions="[{ label: 'Voltar', to: '/agentes', color: 'neutral', variant: 'outline' }]"
    />

    <template v-else-if="agent">
      <header class="flex flex-wrap items-center gap-5">
        <AgentAvatar
          :src="agent.avatar_url"
          :name="agent.name"
          rounded="rounded-2xl"
          class="size-24 text-3xl"
        />
        <div class="min-w-0 flex-1 space-y-1">
          <h1 class="text-2xl font-semibold tracking-tight text-highlighted">
            {{ agent.name }}
          </h1>
          <p class="text-sm text-muted">
            {{ agent.role_title }}
          </p>
          <p class="flex items-center gap-2 text-xs text-muted">
            <AppStatusDot :tone="agentStatusTone(agent.status)" />
            {{ AGENT_STATUS_LABEL[agent.status] }}
            <span v-if="agent.current_version">· prompt v{{ agent.current_version.version }}</span>
            <UBadge
              v-if="agent.is_system"
              label="Oficial"
              size="sm"
              color="neutral"
              variant="outline"
            />
          </p>
        </div>
        <div class="flex gap-2">
          <UButton
            icon="i-lucide-message-circle"
            label="Conversar"
            :loading="opening"
            @click="chat"
          />
          <UButton
            v-if="canManage && !agent.is_system"
            icon="i-lucide-trash-2"
            color="error"
            variant="ghost"
            square
            aria-label="Excluir agente"
            :loading="removing"
            @click="remove"
          />
        </div>
      </header>

      <UTabs
        v-model="tab"
        :items="tabs"
        variant="link"
        :content="false"
        class="w-full"
      />

      <UCard v-if="tab === 'perfil'">
        <form
          class="grid gap-4 sm:grid-cols-2"
          @submit.prevent="saveProfile"
        >
          <UFormField label="Nome">
            <UInput
              v-model="profile.name"
              class="w-full"
              :disabled="!canManage"
              :maxlength="80"
            />
          </UFormField>
          <UFormField label="Cargo">
            <UInput
              v-model="profile.role_title"
              class="w-full"
              :disabled="!canManage"
              :maxlength="120"
            />
          </UFormField>
          <UFormField
            label="Descrição"
            class="sm:col-span-2"
          >
            <UTextarea
              v-model="profile.description"
              class="w-full"
              :rows="3"
              :disabled="!canManage"
              :maxlength="2000"
            />
          </UFormField>
          <UFormField
            label="Personalidade"
            class="sm:col-span-2"
          >
            <UTextarea
              v-model="profile.personality"
              class="w-full"
              :rows="2"
              :disabled="!canManage"
              :maxlength="2000"
            />
          </UFormField>
          <UFormField
            label="Especialidades"
            class="sm:col-span-2"
          >
            <UInputTags
              v-model="profile.specialties"
              class="w-full"
              :disabled="!canManage"
            />
          </UFormField>
          <UFormField label="Nível de autonomia">
            <USelect
              v-model="profile.autonomy_level"
              class="w-full"
              :disabled="!canManage"
              :items="[
                { label: '0 · Somente sugere', value: 0 },
                { label: '1 · Escrita com aprovação', value: 1 },
                { label: '2 · Escrita no projeto', value: 2 },
                { label: '3 · Pode delegar', value: 3 },
              ]"
            />
          </UFormField>
          <UFormField
            label="Modelo preferencial"
            help="Opcional. Ex.: opus, sonnet"
          >
            <UInput
              v-model="profile.preferred_model"
              class="w-full"
              :disabled="!canManage"
              :maxlength="80"
            />
          </UFormField>
          <div
            v-if="agent.projects?.length"
            class="sm:col-span-2"
          >
            <p class="text-sm font-medium mb-2">
              Projetos vinculados
            </p>
            <div class="flex flex-wrap gap-1.5">
              <UBadge
                v-for="p in agent.projects"
                :key="p.id"
                :label="p.name"
                color="neutral"
                variant="subtle"
                class="cursor-pointer"
                @click="navigateTo(`/projetos/${p.slug}`)"
              />
            </div>
          </div>
          <div
            v-if="canManage"
            class="sm:col-span-2 flex justify-end"
          >
            <UButton
              type="submit"
              label="Salvar perfil"
              :loading="savingProfile"
            />
          </div>
        </form>
      </UCard>

      <UCard v-else-if="tab === 'prompt'">
        <div class="space-y-4">
          <UFormField
            label="System prompt"
            :help="`Versão atual: v${agent.current_version?.version ?? '—'}. Publicar cria uma nova versão; o histórico é imutável.`"
          >
            <UTextarea
              v-model="prompt.system_prompt"
              class="w-full font-mono text-xs"
              :rows="14"
              :disabled="!canManage"
              :maxlength="50000"
              autoresize
            />
          </UFormField>
          <UFormField label="Instruções complementares">
            <UTextarea
              v-model="prompt.instructions"
              class="w-full font-mono text-xs"
              :rows="4"
              :disabled="!canManage"
              :maxlength="50000"
              autoresize
            />
          </UFormField>
          <div
            v-if="canManage"
            class="flex justify-end"
          >
            <UButton
              icon="i-lucide-upload"
              label="Publicar nova versão"
              :disabled="!promptDirty || !prompt.system_prompt.trim()"
              :loading="publishing"
              @click="publish"
            />
          </div>
        </div>
      </UCard>

      <KnowledgeMemories
        v-else-if="tab === 'memoria'"
        :agent-id="agent.id"
      />

      <UCard
        v-else
        :ui="{ body: 'p-0 sm:p-0' }"
      >
        <ul class="divide-y divide-default">
          <li
            v-for="v in versions"
            :key="v.id"
            class="px-4 py-3"
          >
            <details>
              <summary class="flex cursor-pointer list-none items-center gap-3">
                <UBadge
                  :label="`v${v.version}`"
                  :color="v.current ? 'primary' : 'neutral'"
                  :variant="v.current ? 'solid' : 'subtle'"
                />
                <span class="text-sm text-default">{{ v.created_by ?? 'Sistema (seed)' }}</span>
                <span class="text-xs text-muted">{{ dateTime(v.created_at) }}</span>
                <UBadge
                  v-if="v.current"
                  label="Atual"
                  size="sm"
                  variant="subtle"
                />
                <UButton
                  v-if="canManage && !v.current"
                  class="ml-auto"
                  size="xs"
                  color="neutral"
                  variant="outline"
                  icon="i-lucide-rotate-ccw"
                  label="Restaurar"
                  @click.prevent="restore(v)"
                />
              </summary>
              <pre class="mt-3 max-h-72 overflow-auto whitespace-pre-wrap rounded-lg bg-elevated p-3 font-mono text-xs ring-1 ring-default">{{ v.system_prompt }}</pre>
            </details>
          </li>
        </ul>
      </UCard>
    </template>
  </div>
</template>
