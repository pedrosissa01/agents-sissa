<script setup lang="ts">
useHead({ title: 'Utilização · Sissa Agents' })
const { $api } = useNuxtApp()

interface Usage {
  period_days: number
  mcp: {
    status: { status: string, detail: string, last_used_at: string | null }
    total_calls: number
    errors: number
    avg_duration_ms: number
    series: { day: string, calls: number, errors: number }[]
    by_tool: { tool: string, calls: number, avg_ms: number, errors: number }[]
  }
  agents: {
    replies: { slug: string, name: string, avatar_path: string | null, replies: number }[]
    tasks: { name: string, done: number, active: number, failed: number, avg_minutes: number | null }[]
  }
  projects: { name: string, color: string | null, total: number, done: number, failed: number }[]
  approvals: Record<string, number>
  commands: Record<string, number>
  limits: Record<string, number | boolean>
  unavailable: { tokens: string, costs: string, max_quota: string }
  storage: { artifacts_bytes: number }
}

const days = ref(30)
const { data, status } = useAsyncData('usage', () => $api<{ data: Usage }>('/api/usage', { query: { days: days.value } }).then(r => r.data), { server: false, watch: [days] })

const series = computed(() => (data.value?.mcp.series ?? []).map(s => ({
  label: new Date(`${s.day}T12:00:00`).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }),
  value: s.calls,
  extra: s.errors ? `${s.errors} com erro` : undefined,
})))
const maxTool = computed(() => Math.max(1, ...(data.value?.mcp.by_tool ?? []).map(t => t.calls)))
const totalReplies = computed(() => (data.value?.agents.replies ?? []).reduce((a, r) => a + r.replies, 0))
const maxReplies = computed(() => Math.max(1, ...(data.value?.agents.replies ?? []).map(r => r.replies)))
</script>

<template>
  <div class="mx-auto w-full max-w-6xl space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold tracking-tight text-highlighted">
          Utilização
        </h1>
        <p class="text-sm text-muted mt-1">
          Somente dados registrados pela plataforma. O que não é informado oficialmente aparece como indisponível.
        </p>
      </div>
      <UTabs
        v-model="days"
        :items="[{ label: '7 dias', value: 7 }, { label: '30 dias', value: 30 }, { label: '90 dias', value: 90 }]"
        :content="false"
        size="sm"
      />
    </header>

    <div
      v-if="status === 'pending' && !data"
      class="grid gap-4 sm:grid-cols-4"
    >
      <USkeleton
        v-for="i in 4"
        :key="i"
        class="h-24 rounded-xl"
      />
    </div>

    <template v-else-if="data">
      <!-- Números de destaque -->
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <UCard>
          <p class="text-xs text-muted">
            Chamadas MCP
          </p>
          <p class="mt-1 text-3xl font-semibold tabular-nums text-highlighted">
            {{ data.mcp.total_calls.toLocaleString('pt-BR') }}
          </p>
          <p class="mt-1 text-xs text-muted">
            média {{ data.mcp.avg_duration_ms }} ms
          </p>
        </UCard>
        <UCard>
          <p class="text-xs text-muted">
            Respostas de agentes
          </p>
          <p class="mt-1 text-3xl font-semibold tabular-nums text-highlighted">
            {{ totalReplies.toLocaleString('pt-BR') }}
          </p>
          <p class="mt-1 text-xs text-muted">
            em conversas
          </p>
        </UCard>
        <UCard>
          <p class="text-xs text-muted">
            Erros MCP
          </p>
          <p class="mt-1 flex items-center gap-2 text-3xl font-semibold tabular-nums text-highlighted">
            {{ data.mcp.errors }}
            <UIcon
              v-if="data.mcp.errors"
              name="i-lucide-triangle-alert"
              class="size-5 text-warning"
              aria-label="Há erros"
            />
          </p>
          <p class="mt-1 text-xs text-muted">
            respostas 4xx/5xx (inclui bloqueios de permissão)
          </p>
        </UCard>
        <UCard>
          <p class="text-xs text-muted">
            Claude Code (MCP)
          </p>
          <p class="mt-1 text-base font-semibold text-highlighted">
            {{ { connected: 'Conectado', disconnected: 'Sem sessão ativa', not_configured: 'Não configurado' }[data.mcp.status.status] ?? data.mcp.status.status }}
          </p>
          <p class="mt-1 text-xs text-muted">
            {{ data.mcp.status.detail }}
          </p>
        </UCard>
      </div>

      <UCard>
        <UsageBarChart
          :data="series"
          title="Chamadas MCP por dia"
          unit="chamadas"
        />
      </UCard>

      <!-- Indisponível por meios oficiais -->
      <UCard variant="subtle">
        <template #header>
          <h2 class="text-sm font-semibold text-highlighted">
            Indisponível por meios oficiais
          </h2>
        </template>
        <dl class="grid gap-4 text-sm sm:grid-cols-3">
          <div>
            <dt class="font-medium text-default">
              Tokens de entrada/saída
            </dt><dd class="text-muted">
              {{ data.unavailable.tokens }}
            </dd>
          </div>
          <div>
            <dt class="font-medium text-default">
              Custos de API
            </dt><dd class="text-muted">
              {{ data.unavailable.costs }}
            </dd>
          </div>
          <div>
            <dt class="font-medium text-default">
              Cota restante do plano Max
            </dt><dd class="text-muted">
              {{ data.unavailable.max_quota }}
            </dd>
          </div>
        </dl>
      </UCard>

      <div class="grid gap-6 lg:grid-cols-2">
        <UCard :ui="{ body: 'p-0 sm:p-0' }">
          <template #header>
            <h2 class="text-sm font-semibold text-highlighted">
              Por ferramenta
            </h2>
          </template>
          <p
            v-if="!data.mcp.by_tool.length"
            class="p-4 text-sm text-dimmed"
          >
            Nenhuma chamada no período.
          </p>
          <table
            v-else
            class="w-full text-sm"
          >
            <thead>
              <tr class="text-left text-xs text-muted">
                <th class="px-4 py-2 font-medium">
                  Ferramenta (rota)
                </th><th class="px-4 py-2 font-medium">
                  Chamadas
                </th><th class="px-4 py-2 text-right font-medium">
                  Média
                </th><th class="px-4 py-2 text-right font-medium">
                  Erros
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="t in data.mcp.by_tool"
                :key="t.tool"
                class="border-t border-default"
              >
                <td class="px-4 py-2 font-mono text-xs">
                  {{ t.tool }}
                </td>
                <td class="px-4 py-2">
                  <div class="flex items-center gap-2">
                    <div
                      class="h-1.5 rounded-full"
                      :style="{ width: `${(t.calls / maxTool) * 100}px`, background: 'var(--chart-1)' }"
                    />
                    <span class="tabular-nums">{{ t.calls }}</span>
                  </div>
                </td>
                <td class="px-4 py-2 text-right tabular-nums text-muted">
                  {{ t.avg_ms }} ms
                </td>
                <td
                  class="px-4 py-2 text-right tabular-nums"
                  :class="t.errors ? 'text-warning' : 'text-dimmed'"
                >
                  {{ t.errors }}
                </td>
              </tr>
            </tbody>
          </table>
        </UCard>

        <UCard :ui="{ body: 'p-0 sm:p-0' }">
          <template #header>
            <h2 class="text-sm font-semibold text-highlighted">
              Por agente
            </h2>
          </template>
          <p
            v-if="!data.agents.replies.length && !data.agents.tasks.length"
            class="p-4 text-sm text-dimmed"
          >
            Nenhuma atividade de agentes no período.
          </p>
          <table
            v-else
            class="w-full text-sm"
          >
            <thead>
              <tr class="text-left text-xs text-muted">
                <th class="px-4 py-2 font-medium">
                  Agente
                </th><th class="px-4 py-2 font-medium">
                  Respostas
                </th><th class="px-4 py-2 text-right font-medium">
                  Tarefas concluídas
                </th><th class="px-4 py-2 text-right font-medium">
                  Tempo médio
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="r in data.agents.replies"
                :key="r.slug"
                class="border-t border-default"
              >
                <td class="px-4 py-2">
                  <span class="inline-flex items-center gap-2"><AgentAvatar
                    :src="r.avatar_path"
                    :name="r.name"
                    class="size-5 text-[8px]"
                  />{{ r.name }}</span>
                </td>
                <td class="px-4 py-2">
                  <div class="flex items-center gap-2">
                    <div
                      class="h-1.5 rounded-full"
                      :style="{ width: `${(r.replies / maxReplies) * 80}px`, background: 'var(--chart-1)' }"
                    /><span class="tabular-nums">{{ r.replies }}</span>
                  </div>
                </td>
                <td class="px-4 py-2 text-right tabular-nums">
                  {{ data.agents.tasks.find(t => t.name === r.name)?.done ?? 0 }}
                </td>
                <td class="px-4 py-2 text-right tabular-nums text-muted">
                  {{ data.agents.tasks.find(t => t.name === r.name)?.avg_minutes != null ? `${data.agents.tasks.find(t => t.name === r.name)?.avg_minutes} min` : '—' }}
                </td>
              </tr>
            </tbody>
          </table>
        </UCard>

        <UCard :ui="{ body: 'p-0 sm:p-0' }">
          <template #header>
            <h2 class="text-sm font-semibold text-highlighted">
              Tarefas por projeto
            </h2>
          </template>
          <p
            v-if="!data.projects.length"
            class="p-4 text-sm text-dimmed"
          >
            Nenhuma tarefa movimentada no período.
          </p>
          <table
            v-else
            class="w-full text-sm"
          >
            <thead>
              <tr class="text-left text-xs text-muted">
                <th class="px-4 py-2 font-medium">
                  Projeto
                </th><th class="px-4 py-2 text-right font-medium">
                  Movimentadas
                </th><th class="px-4 py-2 text-right font-medium">
                  Concluídas
                </th><th class="px-4 py-2 text-right font-medium">
                  Falhas
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="p in data.projects"
                :key="p.name"
                class="border-t border-default"
              >
                <td class="px-4 py-2">
                  <span class="inline-flex items-center gap-2"><span
                    class="size-2 rounded-full"
                    :style="{ background: p.color ?? 'var(--color-brand-terracota)' }"
                  />{{ p.name }}</span>
                </td>
                <td class="px-4 py-2 text-right tabular-nums">
                  {{ p.total }}
                </td>
                <td class="px-4 py-2 text-right tabular-nums">
                  {{ p.done }}
                </td>
                <td
                  class="px-4 py-2 text-right tabular-nums"
                  :class="p.failed ? 'text-error' : 'text-dimmed'"
                >
                  {{ p.failed }}
                </td>
              </tr>
            </tbody>
          </table>
        </UCard>

        <UCard>
          <template #header>
            <h2 class="text-sm font-semibold text-highlighted">
              Limites e proteções
            </h2>
          </template>
          <dl class="grid grid-cols-[1fr_auto] gap-y-2 text-sm">
            <dt class="text-muted">
              Kill switch
            </dt>
            <dd>
              <UBadge
                :label="data.limits.kill_switch ? 'Ativo' : 'Inativo'"
                :color="data.limits.kill_switch ? 'error' : 'success'"
                variant="subtle"
                size="sm"
              />
            </dd>
            <dt class="text-muted">
              Tarefas criadas por agentes (última hora)
            </dt>
            <dd class="tabular-nums">
              {{ data.limits.agent_tasks_last_hour }} / {{ data.limits.agent_tasks_per_hour_max }}
            </dd>
            <dt class="text-muted">
              Etapas em execução agora
            </dt>
            <dd class="tabular-nums">
              {{ data.limits.running_tasks }}
            </dd>
            <dt class="text-muted">
              Delegação entre agentes
            </dt>
            <dd class="tabular-nums">
              {{ data.limits.delegation_depth_max }} níveis × {{ data.limits.delegation_fanout_max }} agentes
            </dd>
            <dt class="text-muted">
              Etapas por plano
            </dt>
            <dd class="tabular-nums">
              até {{ data.limits.plan_steps_max }}
            </dd>
            <dt class="text-muted">
              Chamadas MCP por token
            </dt>
            <dd class="tabular-nums">
              {{ data.limits.mcp_rate_per_minute }}/min
            </dd>
            <dt class="text-muted">
              Armazenamento de artefatos
            </dt>
            <dd class="tabular-nums">
              {{ fileSize(data.storage.artifacts_bytes) }}
            </dd>
          </dl>
          <p class="mt-3 text-xs text-dimmed">
            Aprovações no período: {{ Object.entries(data.approvals).map(([s, n]) => `${n} ${s}`).join(' · ') || 'nenhuma' }}.
          </p>
        </UCard>
      </div>
    </template>
  </div>
</template>
