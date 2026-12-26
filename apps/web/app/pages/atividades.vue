<script setup lang="ts">
useHead({ title: 'Atividades · Sissa Agents' })
const canManage = useCanManage()
const ALL = '__all'
const event = ref(ALL)
const actor = ref(ALL)
const filters = computed(() => ({ event: event.value === ALL ? undefined : event.value, actor_type: actor.value === ALL ? undefined : actor.value }))
const { activities, status, error, refresh } = useActivityFeed(100, filters)

const EVENT_GROUPS = [
  { label: 'Todos os eventos', value: ALL },
  { label: 'Autenticação', value: 'auth.' },
  { label: 'Agentes', value: 'agent.' },
  { label: 'Tarefas', value: 'task.' },
  { label: 'Aprovações', value: 'approval.' },
  { label: 'Comandos', value: 'command.' },
  { label: 'Conhecimento', value: 'knowledge.' },
  { label: 'Memória', value: 'memory.' },
  { label: 'Tokens MCP', value: 'mcp_token.' },
  { label: 'Kill switch', value: 'kill_switch.' },
]
</script>

<template>
  <div class="mx-auto w-full max-w-4xl space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold tracking-tight text-highlighted">
          Atividades
        </h1>
        <p class="text-sm text-muted mt-1">
          Trilha de auditoria da organização, atualizada em tempo real. Registros são imutáveis.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <USelect
          v-model="event"
          :items="EVENT_GROUPS"
          size="sm"
          class="w-44"
        />
        <USelect
          v-model="actor"
          :items="[{ label: 'Todos os atores', value: ALL }, { label: 'Usuários', value: 'user' }, { label: 'Agentes', value: 'agent' }, { label: 'Sistema', value: 'system' }]"
          size="sm"
          class="w-36"
        />
        <UButton
          icon="i-lucide-refresh-cw"
          color="neutral"
          variant="outline"
          size="sm"
          square
          aria-label="Atualizar"
          :loading="status === 'pending'"
          @click="refresh()"
        />
        <a
          v-if="canManage"
          href="/api/activity/export?days=90"
          download
          class="inline-flex h-7 items-center gap-1.5 rounded-md px-2.5 text-xs font-medium text-default ring-1 ring-inset ring-accented hover:bg-elevated"
        ><UIcon
          name="i-lucide-download"
          class="size-4"
        />CSV (90 dias)</a>
      </div>
    </header>
    <UCard :ui="{ body: 'p-0 sm:p-0' }">
      <DashboardActivityFeed
        :activities="activities"
        :loading="status === 'pending'"
        :error="error"
      />
    </UCard>
  </div>
</template>
