<script setup lang="ts">
import type { ApiItem, Conversation } from '@sissa/contracts'

const props = defineProps<{ conversation: Conversation }>()
const emit = defineEmits<{ updated: [conversation: Conversation] }>()
const open = defineModel<boolean>('open', { default: false })

const { $api } = useNuxtApp()
const toast = useToast()
const { data: agents, status: agentsStatus } = useAgents()

const isGroup = computed(() => props.conversation.type === 'group')
const agentParticipants = computed(() => props.conversation.participants.filter(p => p.type === 'agent'))
const directAgent = computed(() => isGroup.value ? null : agents.value.find(a => a.id === agentParticipants.value[0]?.id) ?? null)

const editingTitle = ref(false)
const title = ref('')
const adding = ref(false)
const toAdd = ref<string[]>([])
const busy = ref(false)

watch(open, (v) => {
  if (v) {
    editingTitle.value = false
    adding.value = false
    toAdd.value = []
  }
})

async function call(fn: () => Promise<ApiItem<Conversation>>, success: string) {
  busy.value = true
  try {
    const res = await fn()
    emit('updated', res.data)
    toast.add({ title: success, color: 'success' })
    return true
  }
  catch {
    toast.add({ title: 'Não foi possível concluir a ação', color: 'error' })
    return false
  }
  finally {
    busy.value = false
  }
}

async function saveTitle() {
  if (!title.value.trim()) return
  const ok = await call(() => $api(`/api/conversations/${props.conversation.id}`, { method: 'PATCH', body: { title: title.value.trim() } }), 'Grupo renomeado')
  if (ok) editingTitle.value = false
}

async function addAgents() {
  if (!toAdd.value.length) return
  const ok = await call(() => $api(`/api/conversations/${props.conversation.id}/agents`, { method: 'POST', body: { agent_ids: toAdd.value } }), 'Agentes adicionados')
  if (ok) {
    adding.value = false
    toAdd.value = []
  }
}

function removeAgent(id: string) {
  return call(() => $api(`/api/conversations/${props.conversation.id}/agents/${id}`, { method: 'DELETE' }), 'Agente removido')
}
</script>

<template>
  <USlideover
    v-model:open="open"
    :title="isGroup ? 'Dados do grupo' : 'Perfil do agente'"
    :ui="{ body: 'p-0 sm:p-0' }"
  >
    <template #body>
      <div class="flex flex-col items-center gap-3 px-6 pt-8 pb-6 border-b border-default">
        <ChatAvatar
          :conversation="conversation"
          size="lg"
        />
        <div
          v-if="isGroup && editingTitle"
          class="flex w-full gap-2"
        >
          <UInput
            v-model="title"
            :maxlength="120"
            class="flex-1"
            autofocus
            aria-label="Nome do grupo"
            @keydown.enter.prevent="saveTitle"
          />
          <UButton
            icon="i-lucide-check"
            :loading="busy"
            aria-label="Salvar nome"
            @click="saveTitle"
          />
        </div>
        <div
          v-else
          class="text-center"
        >
          <p class="text-lg font-semibold text-highlighted">
            {{ conversation.title }}
            <UButton
              v-if="isGroup"
              icon="i-lucide-pencil"
              color="neutral"
              variant="ghost"
              size="xs"
              square
              aria-label="Renomear grupo"
              @click="title = conversation.title ?? ''; editingTitle = true"
            />
          </p>
          <p class="text-sm text-muted">
            <template v-if="isGroup">
              Grupo · {{ conversation.participants.length }} participantes
            </template>
            <template v-else>
              {{ agentParticipants[0]?.role_title }}
            </template>
          </p>
        </div>
      </div>

      <!-- Perfil do agente (conversa direta) -->
      <div
        v-if="!isGroup"
        class="space-y-5 px-6 py-5"
      >
        <div
          v-if="agentsStatus === 'pending' && !directAgent"
          class="space-y-2"
        >
          <USkeleton class="h-4 w-full" />
          <USkeleton class="h-4 w-2/3" />
        </div>
        <template v-else-if="directAgent">
          <div class="flex items-center gap-2 text-sm">
            <AppStatusDot :tone="agentStatusTone(directAgent.status)" />
            <span class="text-default">{{ AGENT_STATUS_LABEL[directAgent.status] }}</span>
            <span
              v-if="directAgent.status === 'offline'"
              class="text-muted"
            >— nenhum executor conectado</span>
          </div>
          <section>
            <h3 class="text-xs font-medium uppercase tracking-wide text-muted mb-1">
              Sobre
            </h3>
            <p class="text-sm text-default">
              {{ directAgent.description }}
            </p>
          </section>
          <section v-if="directAgent.personality">
            <h3 class="text-xs font-medium uppercase tracking-wide text-muted mb-1">
              Personalidade
            </h3>
            <p class="text-sm text-default">
              {{ directAgent.personality }}
            </p>
          </section>
          <section>
            <h3 class="text-xs font-medium uppercase tracking-wide text-muted mb-2">
              Especialidades
            </h3>
            <div class="flex flex-wrap gap-1.5">
              <UBadge
                v-for="s in directAgent.specialties"
                :key="s"
                color="neutral"
                variant="subtle"
                :label="s"
              />
            </div>
          </section>
        </template>
      </div>

      <!-- Participantes (grupo) -->
      <div
        v-else
        class="py-3"
      >
        <div class="flex items-center justify-between px-6 pb-2">
          <h3 class="text-xs font-medium uppercase tracking-wide text-muted">
            Participantes
          </h3>
          <UButton
            v-if="!adding"
            icon="i-lucide-user-plus"
            label="Adicionar"
            size="xs"
            variant="soft"
            @click="adding = true"
          />
        </div>

        <div
          v-if="adding"
          class="mx-4 mb-3 rounded-lg p-3 ring-1 ring-default space-y-3"
        >
          <ChatAgentPicker
            v-model="toAdd"
            :agents="agents"
            :loading="agentsStatus === 'pending'"
            :exclude="agentParticipants.map(p => p.id)"
            multiple
          />
          <div class="flex justify-end gap-2">
            <UButton
              color="neutral"
              variant="ghost"
              size="sm"
              label="Cancelar"
              @click="adding = false; toAdd = []"
            />
            <UButton
              size="sm"
              :label="`Adicionar ${toAdd.length || ''}`"
              :disabled="!toAdd.length"
              :loading="busy"
              @click="addAgents"
            />
          </div>
        </div>

        <ul>
          <li
            v-for="p in conversation.participants"
            :key="`${p.type}-${p.id}`"
            class="group flex items-center gap-3 px-6 py-2"
          >
            <AgentAvatar
              v-if="p.type === 'agent'"
              :src="p.avatar_url"
              :name="p.name"
              class="size-10 text-sm"
            />
            <UAvatar
              v-else
              :alt="p.name ?? ''"
              size="lg"
            />
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-medium text-highlighted">
                {{ p.type === 'user' ? `${p.name} (você)` : p.name }}
              </p>
              <p class="truncate text-xs text-muted">
                {{ p.type === 'user' ? 'Administrador do grupo' : p.role_title }}
              </p>
            </div>
            <UButton
              v-if="p.type === 'agent'"
              icon="i-lucide-user-minus"
              color="error"
              variant="ghost"
              size="xs"
              square
              class="opacity-60 group-hover:opacity-100"
              :aria-label="`Remover ${p.name}`"
              :disabled="busy"
              @click="removeAgent(p.id)"
            />
          </li>
        </ul>
      </div>
    </template>
  </USlideover>
</template>
