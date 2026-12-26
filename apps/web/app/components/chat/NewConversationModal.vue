<script setup lang="ts">
import type { Agent } from '@sissa/contracts'

const open = defineModel<boolean>('open', { default: false })
const { data: agents, status } = useAgents()
const toast = useToast()
const busy = ref(false)

async function start(agent: Agent) {
  if (busy.value) return
  busy.value = true
  try {
    await openDirectConversation(agent.id)
    open.value = false
  }
  catch {
    toast.add({ title: 'Não foi possível abrir a conversa', color: 'error' })
  }
  finally {
    busy.value = false
  }
}
</script>

<template>
  <UModal
    v-model:open="open"
    title="Nova conversa"
    description="Escolha um agente para conversar individualmente."
  >
    <template #body>
      <ChatAgentPicker
        :agents="agents"
        :loading="status === 'pending'"
        @select="start"
      />
    </template>
  </UModal>
</template>
