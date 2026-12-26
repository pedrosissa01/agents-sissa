<script setup lang="ts">
import type { ApiItem, Approval, ApprovalStatus } from '@sissa/contracts'

useHead({ title: 'Aprovações · Sissa Agents' })
const route = useRoute()
const { $api } = useNuxtApp()
const toast = useToast()
const canManage = useCanManage()

const tab = ref<'pending' | 'resolved'>('pending')
const { data, status, refresh } = useAsyncData('approvals', () =>
  $api<{ data: Approval[], meta: { pending: number } }>('/api/approvals', { query: { status: tab.value } }), { server: false, watch: [tab] })

const approvals = computed(() => data.value?.data ?? [])
const focusId = computed(() => typeof route.query.id === 'string' ? route.query.id : null)

// Atualiza ao chegar notificação/atividade de aprovação.
const { user } = useAuth()
const realtime = useRealtime()
const onActivity = (e: { activity: { event: string } }) => {
  if (e.activity.event.startsWith('approval.')) refresh()
}
onMounted(() => {
  const echo = realtime.connect()
  if (echo && user.value?.current_organization) echo.private(`organization.${user.value.current_organization.id}`).listen('.activity.logged', onActivity)
})
onBeforeUnmount(() => {
  if (user.value?.current_organization) realtime.echo?.private(`organization.${user.value.current_organization.id}`).stopListening('.activity.logged', onActivity)
})

const STATUS: Record<ApprovalStatus, { label: string, color: 'warning' | 'success' | 'error' | 'info' | 'neutral' }> = {
  pending: { label: 'Pendente', color: 'warning' },
  approved: { label: 'Aprovada', color: 'success' },
  rejected: { label: 'Rejeitada', color: 'error' },
  changes_requested: { label: 'Alterações solicitadas', color: 'info' },
  expired: { label: 'Expirada', color: 'neutral' },
  consumed: { label: 'Executada', color: 'success' },
}

const notes = reactive<Record<string, string>>({})
const busy = ref<string | null>(null)

async function resolve(a: Approval, decision: 'approved' | 'rejected' | 'changes_requested') {
  if (decision === 'approved' && !confirm(`Aprovar "${a.title}"? O agente poderá executar exatamente a operação descrita.`)) return
  busy.value = a.id
  try {
    await $api<ApiItem<Approval>>(`/api/approvals/${a.id}/resolve`, { method: 'POST', body: { decision, note: notes[a.id] || null } })
    toast.add({ title: STATUS[decision].label, color: decision === 'approved' ? 'success' : 'neutral' })
    await refresh()
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    busy.value = null
  }
}
</script>

<template>
  <div class="mx-auto w-full max-w-4xl space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold tracking-tight text-highlighted">
          Aprovações
        </h1>
        <p class="text-sm text-muted mt-1">
          Agentes pedem aprovação antes de operações sensíveis. Cada aprovação vale para uma única operação, com exatamente os dados exibidos.
        </p>
      </div>
      <UTabs
        v-model="tab"
        :items="[{ label: `Pendentes${data?.meta.pending ? ` (${data.meta.pending})` : ''}`, value: 'pending' }, { label: 'Resolvidas', value: 'resolved' }]"
        :content="false"
        size="sm"
      />
    </header>

    <div
      v-if="status === 'pending' && !approvals.length"
      class="space-y-3"
    >
      <USkeleton
        v-for="i in 2"
        :key="i"
        class="h-40 w-full rounded-xl"
      />
    </div>
    <UEmpty
      v-else-if="!approvals.length"
      icon="i-lucide-shield-check"
      :title="tab === 'pending' ? 'Nenhuma aprovação pendente' : 'Nenhuma aprovação resolvida'"
      description="Quando um agente precisar fazer deploy, excluir dados, enviar mensagens externas ou usar provedores pagos, a solicitação aparece aqui."
      variant="naked"
      class="py-16"
    />

    <UCard
      v-for="a in approvals"
      :key="a.id"
      :data-approval-id="a.id"
      :class="focusId === a.id ? 'ring-2 ring-primary' : ''"
    >
      <div class="flex flex-wrap items-start gap-3">
        <AgentAvatar
          :src="a.requested_by.avatar_url"
          :name="a.requested_by.name"
          class="size-10 text-sm"
        />
        <div class="min-w-0 flex-1">
          <p class="text-xs text-muted">
            <span class="font-medium text-default">{{ a.requested_by.name }}</span> · {{ a.action_label }}
            <template v-if="a.project">
              · {{ a.project.name }}
            </template>
            <template v-if="a.task">
              · <NuxtLink
                :to="`/tarefas?t=${a.task.identifier}`"
                class="font-mono text-primary"
              >{{ a.task.identifier }}</NuxtLink>
            </template>
          </p>
          <h2 class="mt-0.5 font-semibold text-highlighted">
            {{ a.title }}
          </h2>
        </div>
        <UBadge
          :label="STATUS[a.status].label"
          :color="STATUS[a.status].color"
          variant="subtle"
        />
      </div>

      <div class="mt-4 space-y-4 text-sm">
        <section>
          <h3 class="text-xs font-medium uppercase tracking-wide text-muted mb-1">
            Justificativa
          </h3>
          <ChatMarkdown :source="a.justification" />
        </section>
        <div class="grid gap-4 sm:grid-cols-2">
          <section v-if="a.affected_resources.length">
            <h3 class="text-xs font-medium uppercase tracking-wide text-muted mb-1">
              Recursos afetados
            </h3>
            <ul class="list-disc pl-5 space-y-0.5">
              <li
                v-for="r in a.affected_resources"
                :key="r"
                class="break-all"
              >
                {{ r }}
              </li>
            </ul>
          </section>
          <section v-if="a.risks.length">
            <h3 class="text-xs font-medium uppercase tracking-wide text-error mb-1">
              Riscos
            </h3>
            <ul class="list-disc pl-5 space-y-0.5">
              <li
                v-for="r in a.risks"
                :key="r"
              >
                {{ r }}
              </li>
            </ul>
          </section>
        </div>
        <section v-if="Object.keys(a.payload).length">
          <h3 class="text-xs font-medium uppercase tracking-wide text-muted mb-1">
            Dados / alterações previstas
          </h3>
          <pre class="max-h-64 overflow-auto rounded-lg bg-elevated p-3 font-mono text-xs ring-1 ring-default">{{ JSON.stringify(a.payload, null, 2) }}</pre>
        </section>
        <p class="text-xs text-muted">
          Solicitada {{ timeAgo(a.created_at) }} · {{ a.status === 'pending' ? `expira ${timeAgo(a.expires_at)}` : `validade até ${dateTime(a.expires_at)}` }}
          <template v-if="a.resolved_by">
            · resolvida por {{ a.resolved_by }} {{ timeAgo(a.resolved_at) }}
          </template>
          <template v-if="a.consumed_at">
            · executada {{ timeAgo(a.consumed_at) }}
          </template>
        </p>
        <p
          v-if="a.resolution_note"
          class="rounded-md bg-elevated px-3 py-2 text-sm"
        >
          <span class="text-muted">Nota:</span> {{ a.resolution_note }}
        </p>

        <div
          v-if="a.status === 'pending' && canManage"
          class="space-y-2 border-t border-default pt-4"
        >
          <UTextarea
            v-model="notes[a.id]"
            :rows="2"
            autoresize
            placeholder="Nota para o agente (obrigatória ao rejeitar ou pedir alterações)"
            class="w-full"
          />
          <div class="flex flex-wrap justify-end gap-2">
            <UButton
              color="neutral"
              variant="outline"
              icon="i-lucide-message-square-diff"
              label="Pedir alterações"
              :loading="busy === a.id"
              @click="resolve(a, 'changes_requested')"
            />
            <UButton
              color="error"
              variant="soft"
              icon="i-lucide-x"
              label="Rejeitar"
              :loading="busy === a.id"
              @click="resolve(a, 'rejected')"
            />
            <UButton
              color="success"
              icon="i-lucide-check"
              label="Aprovar"
              :loading="busy === a.id"
              @click="resolve(a, 'approved')"
            />
          </div>
        </div>
        <p
          v-else-if="a.status === 'pending'"
          class="text-xs text-dimmed"
        >
          Somente proprietários e administradores podem decidir.
        </p>
      </div>
    </UCard>
  </div>
</template>
