<script setup lang="ts">
import type { ApiCollection, ApiItem, Command } from '@sissa/contracts'
import { REALTIME_EVENTS } from '@sissa/contracts'

useHead({ title: 'Central de comando · Sissa Agents' })
const route = useRoute()
const router = useRouter()
const { $api } = useNuxtApp()
const toast = useToast()
const { data: projects } = useProjects()
const { data: status } = useSystemStatus()
const mcpConnected = computed(() => status.value?.integrations.find(i => i.key === 'claude_mcp')?.status === 'connected')

const { data: commands, refresh } = useAsyncData('commands', () =>
  $api<ApiCollection<Command>>('/api/commands').then(r => r.data), { server: false, default: () => [] as Command[] })

const selectedId = computed(() => typeof route.query.c === 'string' ? route.query.c : null)
const command = ref<Command | null>(null)
async function load() {
  if (!selectedId.value) {
    command.value = null
    return
  }
  try {
    command.value = (await $api<ApiItem<Command>>(`/api/commands/${selectedId.value}`)).data
  }
  catch {
    command.value = null
  }
}
watch(selectedId, load, { immediate: true })
function select(id: string) {
  router.replace({ query: { ...route.query, c: id } })
}

// Tempo real: progresso do comando e tarefas.
const { user } = useAuth()
const realtime = useRealtime()
const onChange = () => {
  refresh()
  load()
}
const events = [REALTIME_EVENTS.workflowProgressUpdated, REALTIME_EVENTS.taskUpdated]
onMounted(() => {
  const echo = realtime.connect()
  const org = user.value?.current_organization?.id
  if (echo && org) for (const e of events) echo.private(`organization.${org}`).listen(`.${e}`, onChange)
})
onBeforeUnmount(() => {
  const org = user.value?.current_organization?.id
  if (org) for (const e of events) realtime.echo?.private(`organization.${org}`).stopListening(`.${e}`, onChange)
})

// ---- Novo pedido ----
const form = reactive({ project_id: '', request: '' })
const sending = ref(false)
watch(projects, (p) => {
  if (!form.project_id && p.length) form.project_id = p[0]!.id
}, { immediate: true })
async function send() {
  if (!form.request.trim() || !form.project_id) return
  sending.value = true
  try {
    const res = await $api<ApiItem<Command>>('/api/commands', { method: 'POST', body: form })
    form.request = ''
    await refresh()
    select(res.data.id)
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    sending.value = false
  }
}

const view = ref<'timeline' | 'graph'>('timeline')
const nodes = computed(() => (command.value?.steps ?? []).map(s => ({
  key: s.key ?? s.id, title: s.title, status: s.status, agent: s.assignee, kind: s.kind, depends_on: s.depends_on,
})))

async function cancel() {
  if (!command.value || !confirm('Cancelar o comando? Etapas abertas serão canceladas.')) return
  command.value = (await $api<ApiItem<Command>>(`/api/commands/${command.value.id}/cancel`, { method: 'POST' })).data
  refresh()
}

const note = ref('')
async function addNote() {
  if (!command.value || !note.value.trim()) return
  command.value = (await $api<ApiItem<Command>>(`/api/commands/${command.value.id}/notes`, { method: 'POST', body: { body: note.value } })).data
  note.value = ''
}

function openStep(key: string) {
  const step = command.value?.steps?.find(s => (s.key ?? s.id) === key)
  if (step) navigateTo(`/tarefas?t=${step.identifier}`)
}
</script>

<template>
  <div class="grid h-full min-h-0 gap-4 lg:grid-cols-[22rem_1fr]">
    <!-- Coluna esquerda: novo pedido + lista -->
    <aside
      class="flex min-h-0 flex-col gap-3"
      :class="selectedId ? 'hidden lg:flex' : 'flex'"
    >
      <UCard :ui="{ body: 'space-y-2' }">
        <div class="flex items-center gap-2">
          <AgentAvatar
            src="/brand/avatars/atlas.webp"
            name="Atlas"
            class="size-8"
          />
          <div>
            <p class="text-sm font-semibold text-highlighted">
              Peça ao Atlas
            </p>
            <p class="text-xs text-muted">
              Ele planeja, delega e consolida.
            </p>
          </div>
        </div>
        <UTextarea
          v-model="form.request"
          :rows="3"
          autoresize
          placeholder="Ex.: Organize o lançamento da Acme e delegue as atividades necessárias."
          class="w-full"
          @keydown.meta.enter="send"
          @keydown.ctrl.enter="send"
        />
        <div class="flex gap-2">
          <USelect
            v-model="form.project_id"
            :items="projects.map(p => ({ label: p.name, value: p.id }))"
            size="sm"
            class="flex-1"
            placeholder="Projeto"
          />
          <UButton
            icon="i-lucide-send-horizontal"
            label="Enviar"
            size="sm"
            :loading="sending"
            :disabled="!form.request.trim() || !form.project_id"
            @click="send"
          />
        </div>
        <p
          v-if="!mcpConnected"
          class="text-xs text-warning"
        >
          Nenhuma sessão do Claude Code ativa: o Atlas planeja quando você executar <code class="font-mono">/mcp__sissa-agents__orquestrar</code>.
        </p>
      </UCard>

      <div class="min-h-0 flex-1 space-y-2 overflow-y-auto pr-1">
        <UEmpty
          v-if="!commands.length"
          icon="i-lucide-terminal-square"
          title="Nenhum comando"
          description="Envie um pedido ao Atlas ou execute um workflow."
          variant="naked"
          class="py-10"
        />
        <button
          v-for="c in commands"
          :key="c.id"
          type="button"
          class="w-full rounded-lg bg-default p-3 text-left ring-1 ring-default transition-colors hover:bg-elevated/60"
          :class="selectedId === c.id ? 'ring-primary' : ''"
          @click="select(c.id)"
        >
          <div class="flex items-center gap-2 text-xs text-muted">
            <span
              class="size-2 rounded-full"
              :style="{ background: c.project.color ?? 'var(--color-brand-terracota)' }"
            />
            {{ c.project.name }}
            <UIcon
              v-if="c.workflow"
              name="i-lucide-workflow"
              class="size-3.5"
            />
            <span class="ml-auto">{{ timeAgo(c.created_at) }}</span>
          </div>
          <p class="mt-1 line-clamp-2 text-sm font-medium text-highlighted">
            {{ c.title }}
          </p>
          <div class="mt-2 flex items-center gap-2">
            <UBadge
              :label="COMMAND_STATUS[c.status].label"
              :color="COMMAND_STATUS[c.status].color"
              variant="subtle"
              size="sm"
            />
            <span
              v-if="c.progress.total"
              class="text-xs text-muted"
            >{{ c.progress.done }}/{{ c.progress.total }}</span>
            <div class="ml-auto flex -space-x-1.5">
              <AgentAvatar
                v-for="a in c.agents.slice(0, 5)"
                :key="a.id"
                :src="a.avatar_url"
                :name="a.name"
                class="size-5 text-[8px] ring-2 ring-(--ui-bg)"
              />
            </div>
          </div>
        </button>
      </div>
    </aside>

    <!-- Detalhe -->
    <section
      class="min-h-0 overflow-y-auto"
      :class="selectedId ? 'block' : 'hidden lg:block'"
    >
      <UEmpty
        v-if="!command"
        icon="i-lucide-route"
        title="Selecione um comando"
        description="Acompanhe o plano, as etapas em tempo real e o relatório final."
        variant="naked"
        class="py-24"
      />
      <div
        v-else
        class="space-y-5"
      >
        <header class="flex flex-wrap items-start gap-3">
          <UButton
            icon="i-lucide-arrow-left"
            color="neutral"
            variant="ghost"
            square
            class="lg:hidden"
            aria-label="Voltar"
            @click="router.replace({ query: {} })"
          />
          <div class="min-w-0 flex-1">
            <p class="text-xs text-muted">
              {{ command.project.name }}<template v-if="command.workflow">
                · workflow {{ command.workflow.name }} v{{ command.workflow.version }}
              </template> · por {{ command.requested_by }} {{ timeAgo(command.created_at) }}
            </p>
            <h1 class="text-xl font-semibold tracking-tight text-highlighted">
              {{ command.title }}
            </h1>
          </div>
          <UBadge
            :icon="COMMAND_STATUS[command.status].icon"
            :label="COMMAND_STATUS[command.status].label"
            :color="COMMAND_STATUS[command.status].color"
            variant="subtle"
          />
          <UButton
            v-if="!['completed', 'cancelled'].includes(command.status)"
            color="error"
            variant="ghost"
            size="sm"
            icon="i-lucide-ban"
            label="Cancelar"
            @click="cancel"
          />
        </header>

        <UCard>
          <p class="text-xs font-medium uppercase tracking-wide text-muted mb-1">
            Solicitação original
          </p>
          <ChatMarkdown :source="command.request" />
          <template v-if="command.plan_summary">
            <p class="mt-4 text-xs font-medium uppercase tracking-wide text-muted mb-1">
              Plano
            </p>
            <ChatMarkdown :source="command.plan_summary" />
          </template>
        </UCard>

        <UCard
          v-if="command.status === 'awaiting_plan'"
          variant="subtle"
        >
          <div class="flex items-start gap-3">
            <UIcon
              name="i-lucide-hourglass"
              class="size-5 text-warning mt-0.5"
            />
            <div class="text-sm">
              <p class="font-medium text-highlighted">
                Aguardando o Atlas planejar.
              </p>
              <p class="text-muted">
                No Claude Code conectado, execute <code class="font-mono text-primary">/mcp__sissa-agents__orquestrar</code>. Nada é planejado automaticamente sem uma sessão sua.
              </p>
            </div>
          </div>
        </UCard>

        <UCard v-if="command.steps?.length">
          <template #header>
            <div class="flex items-center gap-3">
              <h2 class="text-sm font-semibold text-highlighted">
                Execução
              </h2>
              <UProgress
                :model-value="command.progress.total ? (command.progress.done / command.progress.total) * 100 : 0"
                size="sm"
                class="max-w-48"
              />
              <span class="text-xs text-muted">{{ command.progress.done }}/{{ command.progress.total }} etapas · até {{ command.max_parallel }} em paralelo</span>
              <UFieldGroup
                size="xs"
                class="ml-auto"
              >
                <UButton
                  :variant="view === 'timeline' ? 'soft' : 'ghost'"
                  color="neutral"
                  icon="i-lucide-list-ordered"
                  label="Timeline"
                  @click="view = 'timeline'"
                />
                <UButton
                  :variant="view === 'graph' ? 'soft' : 'ghost'"
                  color="neutral"
                  icon="i-lucide-git-fork"
                  label="Grafo"
                  @click="view = 'graph'"
                />
              </UFieldGroup>
            </div>
          </template>

          <OrchestrationGraph
            v-if="view === 'graph'"
            :nodes="nodes"
            @select="openStep"
          />
          <ol
            v-else
            class="relative space-y-3 border-l border-default pl-5"
          >
            <li
              v-for="s in command.steps"
              :key="s.id"
              class="relative"
            >
              <span
                class="absolute -left-[27px] top-1 flex size-3.5 items-center justify-center rounded-full ring-4 ring-(--ui-bg)"
                :class="s.status === 'done' ? 'bg-success' : s.status === 'running' ? 'bg-primary' : ['failed', 'blocked'].includes(s.status) ? 'bg-error' : s.status === 'awaiting_approval' ? 'bg-warning' : 'bg-(--ui-border-accented)'"
              />
              <button
                type="button"
                class="w-full rounded-lg p-2 text-left hover:bg-elevated/50"
                @click="navigateTo(`/tarefas?t=${s.identifier}`)"
              >
                <div class="flex flex-wrap items-center gap-2 text-xs text-muted">
                  <span class="font-mono">{{ s.identifier }}</span>
                  <UBadge
                    :label="TASK_STATUS[s.status].label"
                    :color="TASK_STATUS[s.status].color"
                    variant="subtle"
                    size="sm"
                  />
                  <span
                    v-if="s.kind === 'checkpoint'"
                    class="inline-flex items-center gap-1 text-warning"
                  ><UIcon
                    name="i-lucide-shield-check"
                    class="size-3.5"
                  />aprovação humana</span>
                  <span
                    v-else-if="s.assignee"
                    class="inline-flex items-center gap-1"
                  ><AgentAvatar
                    :src="s.assignee.avatar_url"
                    :name="s.assignee.name"
                    class="size-4 text-[7px]"
                  />{{ s.assignee.name }}</span>
                  <span v-if="s.depends_on.length">· depende de {{ s.depends_on.join(', ') }}</span>
                  <span v-if="s.max_attempts > 1">· tentativas {{ s.attempts }}/{{ s.max_attempts }}</span>
                </div>
                <p class="mt-0.5 text-sm font-medium text-highlighted">
                  {{ s.title }}
                </p>
                <div
                  v-if="s.result"
                  class="mt-1.5 rounded-md bg-success/6 p-2 ring-1 ring-success/20 text-sm"
                >
                  <ChatMarkdown :source="s.result" />
                </div>
              </button>
            </li>
          </ol>
        </UCard>

        <div class="grid gap-4 md:grid-cols-2">
          <UCard v-if="command.approvals?.length">
            <template #header>
              <h2 class="text-sm font-semibold text-highlighted">
                Aprovações
              </h2>
            </template>
            <ul class="space-y-1.5 text-sm">
              <li
                v-for="a in command.approvals"
                :key="a.id"
              >
                <NuxtLink
                  :to="`/aprovacoes?id=${a.id}`"
                  class="flex items-center gap-2 hover:text-primary"
                >
                  <UIcon
                    name="i-lucide-shield-check"
                    class="size-4 text-muted"
                  /><span class="flex-1 truncate">{{ a.title }}</span>
                  <UBadge
                    :label="a.status"
                    size="sm"
                    variant="subtle"
                    :color="a.status === 'pending' ? 'warning' : a.status === 'approved' || a.status === 'consumed' ? 'success' : 'neutral'"
                  />
                </NuxtLink>
              </li>
            </ul>
          </UCard>
          <UCard v-if="command.artifacts?.length">
            <template #header>
              <h2 class="text-sm font-semibold text-highlighted">
                Artefatos
              </h2>
            </template>
            <ul class="space-y-1.5 text-sm">
              <li
                v-for="a in command.artifacts"
                :key="a.id"
              >
                <a
                  :href="a.download_url"
                  class="flex items-center gap-2 hover:text-primary"
                ><UIcon
                  name="i-lucide-file-text"
                  class="size-4 text-muted"
                />{{ a.name }}<span class="ml-auto text-xs text-dimmed">{{ fileSize(a.size) }}</span></a>
              </li>
            </ul>
          </UCard>
        </div>

        <UCard
          v-if="command.report"
          class="ring-success/40"
        >
          <template #header>
            <h2 class="text-sm font-semibold text-highlighted">
              Relatório final
            </h2>
          </template>
          <ChatMarkdown :source="command.report" />
        </UCard>

        <UCard>
          <template #header>
            <h2 class="text-sm font-semibold text-highlighted">
              Atualizações
            </h2>
          </template>
          <ol class="space-y-3">
            <li
              v-for="u in command.updates"
              :key="u.id"
              class="text-sm"
            >
              <p class="text-xs text-muted">
                <span class="font-medium text-default">{{ u.author ?? 'Sistema' }}</span> · {{ timeAgo(u.created_at) }}
              </p>
              <ChatMarkdown :source="u.body" />
            </li>
            <li
              v-if="!command.updates?.length"
              class="text-sm text-dimmed"
            >
              Nenhuma atualização ainda.
            </li>
          </ol>
          <form
            class="mt-3 flex gap-2"
            @submit.prevent="addNote"
          >
            <UInput
              v-model="note"
              placeholder="Adicionar nota ao comando"
              class="flex-1"
            />
            <UButton
              type="submit"
              icon="i-lucide-send-horizontal"
              :disabled="!note.trim()"
              aria-label="Enviar nota"
            />
          </form>
        </UCard>
      </div>
    </section>
  </div>
</template>
