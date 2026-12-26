<script setup lang="ts">
useHead({ title: 'Configurações · Sissa Agents' })

const { $api } = useNuxtApp()
const toast = useToast()
const { user } = useAuth()
const { refresh: refreshStatus } = useSystemStatus()

interface KillSwitchState { active: boolean, reason: string | null, changed_at: string | null, changed_by: string | null }

const { data: ks, status, refresh } = useAsyncData('kill-switch', () =>
  $api<{ data: KillSwitchState }>('/api/kill-switch').then(r => r.data), { server: false })

const canManage = computed(() => ['owner', 'admin'].includes(user.value?.current_organization?.role ?? ''))
const confirmOpen = ref(false)
const reason = ref('')
const saving = ref(false)

async function setKillSwitch(active: boolean) {
  saving.value = true
  try {
    await $api('/api/kill-switch', { method: 'PUT', body: { active, reason: active ? reason.value || null : null } })
    toast.add({ title: active ? 'Kill switch ativado' : 'Kill switch desativado', color: active ? 'error' : 'success' })
    confirmOpen.value = false
    reason.value = ''
    await Promise.all([refresh(), refreshStatus()])
  }
  catch {
    toast.add({ title: 'Não foi possível alterar o kill switch', color: 'error' })
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="mx-auto w-full max-w-3xl space-y-8">
    <header>
      <h1 class="text-xl font-semibold tracking-tight text-highlighted">
        Configurações
      </h1>
      <p class="text-sm text-muted mt-1">
        Organização, segurança e informações da plataforma.
      </p>
    </header>

    <UCard>
      <template #header>
        <h2 class="text-sm font-semibold text-highlighted">
          Organização
        </h2>
      </template>
      <dl class="grid grid-cols-[8rem_1fr] gap-y-2 text-sm">
        <dt class="text-muted">
          Nome
        </dt><dd>{{ user?.current_organization?.name }}</dd>
        <dt class="text-muted">
          Seu papel
        </dt><dd class="capitalize">
          {{ user?.current_organization?.role }}
        </dd>
        <dt class="text-muted">
          Usuário
        </dt><dd>{{ user?.email }}</dd>
      </dl>
    </UCard>

    <UCard
      id="kill-switch"
      :ui="{ root: ks?.active ? 'ring-error/50' : '' }"
    >
      <template #header>
        <div class="flex items-center justify-between gap-4">
          <div>
            <h2 class="text-sm font-semibold text-highlighted">
              Kill switch global
            </h2>
            <p class="text-xs text-muted mt-0.5">
              Bloqueia novas execuções de agentes e cancela as em andamento quando tecnicamente possível.
            </p>
          </div>
          <UBadge
            v-if="ks"
            :color="ks.active ? 'error' : 'success'"
            variant="subtle"
            :label="ks.active ? 'Ativo' : 'Inativo'"
          />
          <USkeleton
            v-else
            class="h-5 w-14"
          />
        </div>
      </template>

      <div
        v-if="status === 'pending' && !ks"
        class="space-y-2"
      >
        <USkeleton class="h-4 w-1/2" />
      </div>
      <div
        v-else-if="ks"
        class="space-y-4"
      >
        <p
          v-if="ks.changed_at"
          class="text-sm text-muted"
        >
          Última alteração por <span class="text-default">{{ ks.changed_by }}</span> em {{ dateTime(ks.changed_at) }}<template v-if="ks.reason">
            — “{{ ks.reason }}”
          </template>.
        </p>
        <p class="text-sm text-muted">
          Na Fase 1 ainda não há executores; o bloqueio passa a ser verificado por todo executor e runner a partir da Fase 4.
        </p>
        <div class="flex gap-2">
          <UButton
            v-if="!ks.active"
            color="error"
            icon="i-lucide-octagon-x"
            label="Ativar kill switch"
            :disabled="!canManage"
            @click="confirmOpen = true"
          />
          <UButton
            v-else
            color="neutral"
            variant="outline"
            icon="i-lucide-play"
            label="Desativar"
            :loading="saving"
            :disabled="!canManage"
            @click="setKillSwitch(false)"
          />
        </div>
        <p
          v-if="!canManage"
          class="text-xs text-dimmed"
        >
          Somente proprietários e administradores podem alterar.
        </p>
      </div>
    </UCard>

    <UModal
      v-model:open="confirmOpen"
      title="Ativar kill switch?"
      description="Todas as novas execuções de agentes desta organização serão bloqueadas até a desativação."
    >
      <template #body>
        <UFormField label="Motivo (opcional)">
          <UTextarea
            v-model="reason"
            :maxlength="500"
            class="w-full"
            placeholder="Ex.: comportamento inesperado de um agente"
          />
        </UFormField>
      </template>
      <template #footer>
        <div class="flex justify-end gap-2 w-full">
          <UButton
            color="neutral"
            variant="ghost"
            label="Cancelar"
            @click="confirmOpen = false"
          />
          <UButton
            color="error"
            label="Ativar"
            :loading="saving"
            @click="setKillSwitch(true)"
          />
        </div>
      </template>
    </UModal>

    <UCard id="sobre">
      <template #header>
        <h2 class="text-sm font-semibold text-highlighted">
          Roadmap
        </h2>
      </template>
      <ol class="space-y-2 text-sm">
        <li
          v-for="(p, i) in ['Fundação', 'Equipe digital', 'Integração MCP', 'Execução e comunicação', 'Memória e conhecimento', 'Orquestração', 'Operação']"
          :key="p"
          class="flex items-center gap-3"
        >
          <span
            class="flex size-6 items-center justify-center rounded-full text-xs font-medium"
            :class="i + 1 === CURRENT_PHASE ? 'bg-primary text-inverted' : i + 1 < CURRENT_PHASE ? 'bg-success/15 text-success' : 'bg-elevated text-muted'"
          >{{ i + 1 }}</span>
          <span :class="i + 1 === CURRENT_PHASE ? 'text-highlighted font-medium' : 'text-muted'">{{ p }}</span>
          <UBadge
            v-if="i + 1 === CURRENT_PHASE"
            label="Em andamento"
            size="sm"
            variant="subtle"
          />
        </li>
      </ol>
      <p class="text-xs text-dimmed mt-4">
        Detalhes e critérios de aceite em docs/ROADMAP.md.
      </p>
    </UCard>
  </div>
</template>
