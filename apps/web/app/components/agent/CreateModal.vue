<script setup lang="ts">
import type { Agent, ApiItem } from '@sissa/contracts'

const open = defineModel<boolean>('open', { default: false })
const { $api } = useNuxtApp()
const toast = useToast()

const blank = () => ({ name: '', role_title: '', description: '', personality: '', specialties: [] as string[], autonomy_level: 1, system_prompt: '' })
const form = reactive(blank())
const saving = ref(false)
const error = ref<string | null>(null)

watch(open, (v) => {
  if (v) {
    Object.assign(form, blank())
    error.value = null
  }
})

async function save() {
  saving.value = true
  error.value = null
  try {
    const res = await $api<ApiItem<Agent>>('/api/agents', { method: 'POST', body: { ...form, personality: form.personality || null } })
    await refreshNuxtData('agents')
    toast.add({ title: `${res.data.name} criado`, color: 'success' })
    open.value = false
    await navigateTo(`/agentes/${res.data.slug}`)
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
    title="Novo agente"
    description="Crie um agente personalizado. O prompt fica versionado."
    :ui="{ content: 'sm:max-w-2xl' }"
  >
    <template #body>
      <form
        id="agent-create"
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
          label="Nome"
          required
        >
          <UInput
            v-model="form.name"
            class="w-full"
            :maxlength="80"
            autofocus
          />
        </UFormField>
        <UFormField
          label="Cargo"
          required
        >
          <UInput
            v-model="form.role_title"
            class="w-full"
            :maxlength="120"
            placeholder="Ex.: Pesquisa de mercado"
          />
        </UFormField>
        <UFormField
          label="Descrição"
          required
          class="sm:col-span-2"
        >
          <UTextarea
            v-model="form.description"
            class="w-full"
            :rows="2"
            :maxlength="2000"
          />
        </UFormField>
        <UFormField
          label="Especialidades"
          class="sm:col-span-2"
          help="Enter para adicionar"
        >
          <UInputTags
            v-model="form.specialties"
            class="w-full"
          />
        </UFormField>
        <UFormField label="Nível de autonomia">
          <USelect
            v-model="form.autonomy_level"
            class="w-full"
            :items="[
              { label: '0 · Somente sugere', value: 0 },
              { label: '1 · Escrita com aprovação', value: 1 },
              { label: '2 · Escrita no projeto', value: 2 },
              { label: '3 · Pode delegar', value: 3 },
            ]"
          />
        </UFormField>
        <UFormField label="Personalidade">
          <UInput
            v-model="form.personality"
            class="w-full"
            :maxlength="2000"
          />
        </UFormField>
        <UFormField
          label="System prompt"
          required
          class="sm:col-span-2"
        >
          <UTextarea
            v-model="form.system_prompt"
            class="w-full font-mono text-xs"
            :rows="8"
            :maxlength="50000"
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
          form="agent-create"
          label="Criar agente"
          :loading="saving"
          :disabled="!form.name || !form.role_title || !form.description || !form.system_prompt"
        />
      </div>
    </template>
  </UModal>
</template>
