<script setup lang="ts">
import type { ApiItem, Conversation } from '@sissa/contracts'

const open = defineModel<boolean>('open', { default: false })
const { $api } = useNuxtApp()
const { data: agents, status } = useAgents()
const toast = useToast()

const step = ref<1 | 2>(1)
const selected = ref<string[]>([])
const title = ref('')
const saving = ref(false)
const errorMessage = ref<string | null>(null)

const selectedAgents = computed(() => selected.value.map(id => agents.value.find(a => a.id === id)).filter(a => !!a))

watch(open, (v) => {
  if (v) {
    step.value = 1
    selected.value = []
    title.value = ''
    errorMessage.value = null
  }
})

async function create() {
  if (!title.value.trim() || !selected.value.length) return
  saving.value = true
  errorMessage.value = null
  try {
    const res = await $api<ApiItem<Conversation>>('/api/conversations/groups', {
      method: 'POST',
      body: { title: title.value.trim(), agent_ids: selected.value },
    })
    await refreshNuxtData('conversations')
    open.value = false
    await navigateTo(`/conversas/${res.data.id}`)
  }
  catch (e: unknown) {
    const data = (e as { data?: { message?: string } }).data
    errorMessage.value = data?.message ?? 'Não foi possível criar o grupo.'
    toast.add({ title: 'Não foi possível criar o grupo', color: 'error' })
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <UModal
    v-model:open="open"
    :title="step === 1 ? 'Adicionar agentes ao grupo' : 'Novo grupo'"
    :description="step === 1 ? 'Selecione os agentes que participarão.' : 'Dê um nome ao grupo.'"
  >
    <template #body>
      <div
        v-if="step === 1"
        class="space-y-3"
      >
        <div
          v-if="selectedAgents.length"
          class="flex flex-wrap gap-1.5"
        >
          <UBadge
            v-for="a in selectedAgents"
            :key="a.id"
            color="neutral"
            variant="subtle"
            :avatar="{ src: a.avatar_url ?? undefined, alt: a.name }"
            :label="a.name"
            class="cursor-pointer"
            @click="selected = selected.filter(id => id !== a.id)"
          />
        </div>
        <ChatAgentPicker
          v-model="selected"
          :agents="agents"
          :loading="status === 'pending'"
          multiple
        />
      </div>
      <div
        v-else
        class="space-y-4"
      >
        <div class="flex justify-center -space-x-3">
          <AgentAvatar
            v-for="a in selectedAgents.slice(0, 6)"
            :key="a.id"
            :src="a.avatar_url"
            :name="a.name"
            class="size-12 ring-2 ring-(--ui-bg)"
          />
        </div>
        <UFormField
          label="Nome do grupo"
          :error="errorMessage ?? undefined"
        >
          <UInput
            v-model="title"
            placeholder="Ex.: Lançamento Acme"
            :maxlength="120"
            class="w-full"
            autofocus
            @keydown.enter.prevent="create"
          />
        </UFormField>
        <p class="text-xs text-muted">
          {{ selectedAgents.length }} agente(s): {{ selectedAgents.map(a => a.name).join(', ') }}
        </p>
      </div>
    </template>
    <template #footer>
      <div class="flex w-full justify-between gap-2">
        <UButton
          v-if="step === 2"
          color="neutral"
          variant="ghost"
          icon="i-lucide-arrow-left"
          label="Voltar"
          @click="step = 1"
        />
        <span v-else />
        <UButton
          v-if="step === 1"
          label="Avançar"
          trailing-icon="i-lucide-arrow-right"
          :disabled="!selected.length"
          @click="step = 2"
        />
        <UButton
          v-else
          label="Criar grupo"
          icon="i-lucide-check"
          :loading="saving"
          :disabled="!title.trim()"
          @click="create"
        />
      </div>
    </template>
  </UModal>
</template>
