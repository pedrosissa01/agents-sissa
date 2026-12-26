<script setup lang="ts">
definePageMeta({ title: 'Visão geral' })
useHead({ title: 'Visão geral · Sissa Agents' })

const { user } = useAuth()
const { data: status, status: statusState, error: statusError, refresh } = useSystemStatus()
const { activities, status: feedStatus, error: feedError } = useActivityFeed(12)

const { data: agents, status: agentsStatus } = useAgents()

const greeting = computed(() => {
  const h = new Date().getHours()
  return h < 12 ? 'Bom dia' : h < 18 ? 'Boa tarde' : 'Boa noite'
})
</script>

<template>
  <div class="mx-auto w-full max-w-6xl space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-semibold tracking-tight text-highlighted">
          {{ greeting }}, {{ user?.name?.split(' ')[0] }}.
        </h1>
        <p class="text-sm text-muted mt-1">
          Estado atual da plataforma. Os indicadores exibem apenas dados reais do backend.
        </p>
      </div>
      <UBadge
        color="neutral"
        variant="outline"
        icon="i-lucide-flag"
        :label="`Fase ${CURRENT_PHASE} · Integração MCP`"
      />
    </header>

    <UAlert
      v-if="status?.kill_switch.active"
      color="error"
      variant="subtle"
      icon="i-lucide-octagon-x"
      title="Kill switch global ativo"
      description="Novas execuções de agentes estão bloqueadas para esta organização."
      :actions="[{ label: 'Gerenciar', to: '/configuracoes#kill-switch', color: 'error', variant: 'outline' }]"
    />

    <section
      aria-labelledby="team-title"
      class="space-y-3"
    >
      <div class="flex items-end justify-between gap-4">
        <div>
          <h2
            id="team-title"
            class="text-sm font-semibold text-highlighted"
          >
            Minha equipe
          </h2>
          <p class="text-xs text-muted">
            Status real: agentes ficam disponíveis enquanto uma sessão do Claude Code está conectada via MCP.
          </p>
        </div>
        <UButton
          to="/agentes"
          label="Ver todos"
          color="neutral"
          variant="ghost"
          size="xs"
          trailing-icon="i-lucide-arrow-right"
        />
      </div>
      <div
        v-if="agentsStatus === 'pending' && !agents.length"
        class="grid grid-cols-2 gap-3 sm:grid-cols-5"
      >
        <USkeleton
          v-for="i in 5"
          :key="i"
          class="aspect-[3/4] rounded-xl"
        />
      </div>
      <UEmpty
        v-else-if="!agents.length"
        icon="i-lucide-bot"
        title="Nenhum agente cadastrado"
        variant="naked"
      />
      <div
        v-else
        class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5"
      >
        <AgentCard
          v-for="a in agents"
          :key="a.id"
          :agent="a"
          compact
          @profile="navigateTo(`/agentes/${a.slug}`)"
        />
      </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-5">
      <section
        class="lg:col-span-3"
        aria-label="Atividade em tempo real"
      >
        <UCard :ui="{ body: 'p-0 sm:p-0', header: 'flex items-center justify-between' }">
          <template #header>
            <div>
              <h2 class="text-sm font-semibold text-highlighted">
                Atividade em tempo real
              </h2>
              <p class="text-xs text-muted">
                Trilha de auditoria da organização
              </p>
            </div>
            <UButton
              to="/atividades"
              label="Ver tudo"
              color="neutral"
              variant="ghost"
              size="xs"
              trailing-icon="i-lucide-arrow-right"
            />
          </template>
          <DashboardActivityFeed
            :activities="activities"
            :loading="feedStatus === 'pending'"
            :error="feedError"
            compact
          />
        </UCard>
      </section>

      <div class="lg:col-span-2 space-y-6">
        <DashboardServiceHealth
          :status="status"
          :loading="statusState === 'pending'"
          :error="statusError"
          @refresh="refresh()"
        />
        <DashboardIntegrations :status="status" />
      </div>
    </div>
  </div>
</template>
