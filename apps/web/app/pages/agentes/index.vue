<script setup lang="ts">
useHead({ title: 'Agentes · Sissa Agents' })
const { data: agents, status, error, refresh } = useAgents()
const canManage = useCanManage()
const createOpen = ref(false)
</script>

<template>
  <div class="mx-auto w-full max-w-6xl space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold tracking-tight text-highlighted">
          Agentes
        </h1>
        <p class="text-sm text-muted mt-1">
          Sua equipe digital. Abra uma conversa individual ou reúna vários agentes em um grupo.
        </p>
      </div>
      <div class="flex gap-2">
        <UButton
          to="/conversas?novo=grupo"
          icon="i-lucide-users-round"
          label="Novo grupo"
          color="neutral"
          variant="outline"
        />
        <UButton
          v-if="canManage"
          icon="i-lucide-plus"
          label="Novo agente"
          @click="createOpen = true"
        />
      </div>
    </header>

    <div
      v-if="status === 'pending' && !agents.length"
      class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5"
    >
      <USkeleton
        v-for="i in 10"
        :key="i"
        class="aspect-[3/4] rounded-xl"
      />
    </div>
    <UAlert
      v-else-if="error"
      color="error"
      variant="subtle"
      title="Não foi possível carregar os agentes"
      :actions="[{ label: 'Tentar novamente', onClick: () => refresh() }]"
    />
    <UEmpty
      v-else-if="!agents.length"
      icon="i-lucide-bot"
      title="Nenhum agente cadastrado"
      variant="naked"
    />
    <div
      v-else
      class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5"
    >
      <AgentCard
        v-for="a in agents"
        :key="a.id"
        :agent="a"
        @profile="navigateTo(`/agentes/${a.slug}`)"
      />
    </div>

    <AgentCreateModal v-model:open="createOpen" />
  </div>
</template>
