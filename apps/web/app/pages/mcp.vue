<script setup lang="ts">
import type { McpToken } from '@sissa/contracts'

useHead({ title: 'Servidores MCP · Sissa Agents' })
const { $api } = useNuxtApp()
const toast = useToast()
const canManage = useCanManage()
const { data: status, refresh: refreshStatus } = useSystemStatus()
const { data: agents } = useAgents()

const mcp = computed(() => status.value?.integrations.find(i => i.key === 'claude_mcp'))
const localAi = computed(() => status.value?.integrations.find(i => i.key === 'local_ai'))
const endpoint = computed(() => import.meta.client ? `${location.origin}/mcp` : '/mcp')

const { data: tokens, status: tokensStatus, refresh } = useAsyncData('mcp-tokens', () =>
  $api<{ data: McpToken[] }>('/api/mcp-tokens').then(r => r.data), { server: false, default: () => [] as McpToken[], immediate: canManage.value })

// ---- Criação ----
const createOpen = ref(false)
const form = reactive({ name: 'Claude Code', scope: 'all' as 'all' | 'some', agent_ids: [] as string[], expires_in_days: 90 as number | null })
const creating = ref(false)
const created = ref<McpToken | null>(null)

watch(createOpen, (v) => {
  if (v) {
    created.value = null
    Object.assign(form, { name: 'Claude Code', scope: 'all', agent_ids: [], expires_in_days: 90 })
  }
})

async function create() {
  creating.value = true
  try {
    const res = await $api<{ data: McpToken }>('/api/mcp-tokens', {
      method: 'POST',
      body: { name: form.name, agent_ids: form.scope === 'all' ? null : form.agent_ids, expires_in_days: form.expires_in_days },
    })
    created.value = res.data
    await Promise.all([refresh(), refreshStatus()])
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    creating.value = false
  }
}

const addCommand = computed(() => created.value?.plain_text_token
  ? `claude mcp add --transport http --scope user sissa-agents ${endpoint.value} \\\n  --header "Authorization: Bearer ${created.value.plain_text_token}"`
  : '')

async function copy(text: string, label = 'Copiado') {
  await navigator.clipboard.writeText(text)
  toast.add({ title: label, color: 'success' })
}

async function revoke(t: McpToken) {
  if (!confirm(`Revogar o token "${t.name}"? Sessões do Claude Code usando-o deixam de funcionar.`)) return
  try {
    await $api(`/api/mcp-tokens/${t.id}`, { method: 'DELETE' })
    toast.add({ title: 'Token revogado', color: 'success' })
    await Promise.all([refresh(), refreshStatus()])
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
}

function scopeLabel(t: McpToken): string {
  if (!t.agent_ids) return 'Todos os agentes'
  return t.agent_ids.map(id => agents.value.find(a => a.id === id)?.name ?? '?').join(', ')
}

const STATUS_COLOR = { connected: 'success', disconnected: 'warning', not_configured: 'neutral', unavailable: 'neutral' } as const
const STATUS_LABEL = { connected: 'Conectado', disconnected: 'Sem sessão ativa', not_configured: 'Não configurado', unavailable: 'Indisponível' } as const
</script>

<template>
  <div class="mx-auto w-full max-w-4xl space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold tracking-tight text-highlighted">
          Servidores MCP
        </h1>
        <p class="text-sm text-muted mt-1">
          Conecte o Claude Code (sua assinatura) para que os agentes respondam às conversas.
        </p>
      </div>
      <UButton
        v-if="canManage"
        icon="i-lucide-plug"
        label="Conectar Claude Code"
        @click="createOpen = true"
      />
    </header>

    <UCard>
      <div class="flex flex-wrap items-center gap-4">
        <span class="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
          <UIcon
            name="i-lucide-terminal"
            class="size-5"
          />
        </span>
        <div class="min-w-0 flex-1">
          <p class="font-semibold text-highlighted">
            Servidor MCP da Sissa Agents
          </p>
          <p class="text-sm text-muted">
            {{ mcp?.detail ?? 'Verificando…' }}
          </p>
          <p class="mt-1 font-mono text-xs text-dimmed">
            {{ endpoint }} · Streamable HTTP · {{ MCP_TOOLS.length }} ferramentas · {{ MCP_PROMPTS.length }} prompts
          </p>
        </div>
        <UBadge
          v-if="mcp"
          :color="STATUS_COLOR[mcp.status]"
          variant="subtle"
          :label="STATUS_LABEL[mcp.status]"
        />
      </div>
    </UCard>

    <UCard>
      <template #header>
        <h2 class="text-sm font-semibold text-highlighted">
          Como os agentes respondem
        </h2>
      </template>
      <ol class="space-y-3 text-sm">
        <li class="flex gap-3">
          <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-elevated text-xs font-semibold">1</span><span>Crie um token em <strong>Conectar Claude Code</strong> e rode o comando exibido no terminal (uma vez).</span>
        </li>
        <li class="flex gap-3">
          <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-elevated text-xs font-semibold">2</span><span>Abra o Claude Code (<code class="font-mono text-xs">claude</code>) logado com sua conta Max e execute <code class="font-mono text-xs text-primary">/mcp__sissa-agents__atender_mensagens</code>.</span>
        </li>
        <li class="flex gap-3">
          <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-elevated text-xs font-semibold">3</span><span>O Claude Code lê a fila, assume cada mensagem (você vê <em>digitando…</em>) e responde no personagem do agente.</span>
        </li>
      </ol>
      <p class="mt-4 text-xs text-dimmed">
        A Sissa Agents nunca armazena credenciais do Claude: cada atendimento é feito pela sua sessão do Claude Code, por iniciativa sua.
        Respostas automáticas sem supervisão não são oferecidas — ver docs/CLAUDE-INTEGRATION.md.
      </p>
    </UCard>

    <UCard>
      <template #header>
        <div class="flex items-center gap-2">
          <UIcon
            name="i-lucide-repeat"
            class="size-4 text-primary"
          />
          <h2 class="text-sm font-semibold text-highlighted">
            Atendimento contínuo (plantão)
          </h2>
        </div>
      </template>
      <div class="space-y-3 text-sm">
        <p class="text-muted">
          Deixe uma sessão do Claude Code aberta com o <code class="font-mono">/loop</code> (recurso nativo do Claude Code) executando a skill de plantão.
          Cada rodada espera até ~40 s por mensagens e responde assim que chegam; rodadas sem mensagens terminam sem gastar respostas do modelo.
        </p>
        <ol class="list-decimal space-y-2 pl-5">
          <li>
            Instale a skill (uma vez):
            <pre class="mt-1 overflow-x-auto rounded-lg bg-elevated p-3 font-mono text-xs ring-1 ring-default">docker compose exec api php artisan sissa:claude-agents
mkdir -p ~/.claude/skills && cp -r storage/claude-skills/sissa-plantao ~/.claude/skills/</pre>
          </li>
          <li>
            Permita as ferramentas da Sissa Agents sem confirmação a cada chamada — em <code class="font-mono">~/.claude/settings.json</code>:
            <pre class="mt-1 overflow-x-auto rounded-lg bg-elevated p-3 font-mono text-xs ring-1 ring-default">{ "permissions": { "allow": ["mcp__sissa-agents"] } }</pre>
          </li>
          <li>
            No Claude Code:
            <div class="relative mt-1">
              <pre class="rounded-lg bg-elevated p-3 pr-12 font-mono text-xs ring-1 ring-default">/loop 1m /sissa-plantao</pre>
              <UButton
                class="absolute right-2 top-2"
                size="xs"
                color="neutral"
                variant="ghost"
                icon="i-lucide-copy"
                aria-label="Copiar comando do plantão"
                @click="copy('/loop 1m /sissa-plantao', 'Comando copiado')"
              />
            </div>
          </li>
        </ol>
        <ul class="list-disc space-y-1 pl-5 text-xs text-muted">
          <li>Roda enquanto o Claude Code estiver aberto e ocioso; fechar o terminal interrompe. Loops expiram em 30 dias.</li>
          <li>Cada mensagem respondida consome o limite do seu plano Max — acompanhe com <code class="font-mono">/usage</code>.</li>
          <li>O <code class="font-mono">/loop</code> não executa prompts MCP (como <code class="font-mono">/mcp__sissa-agents__plantao</code>) — por isso a skill.</li>
          <li>Respostas sem nenhum Claude Code aberto exigiriam a API paga da Anthropic (Modo 3), não ativada.</li>
        </ul>
      </div>
    </UCard>

    <UCard>
      <template #header>
        <div class="flex items-center gap-2">
          <UIcon
            name="i-lucide-cpu"
            class="size-4 text-primary"
          />
          <h2 class="text-sm font-semibold text-highlighted">
            IA local (opcional)
          </h2>
          <UBadge
            v-if="localAi"
            class="ml-auto"
            :color="STATUS_COLOR[localAi.status]"
            variant="subtle"
            :label="STATUS_LABEL[localAi.status]"
          />
        </div>
      </template>
      <div class="space-y-3 text-sm">
        <p class="text-muted">
          Responda as conversas com um modelo rodando na sua máquina (Ollama, LM Studio, llama.cpp).
          {{ localAi?.detail }}
        </p>
        <ol class="list-decimal space-y-2 pl-5">
          <li>Crie um token em <strong>Conectar Claude Code</strong>, escolhendo os agentes que a IA local vai atender.</li>
          <li>Copie <code class="font-mono text-xs">apps/agent-runner/.env.example</code> para <code class="font-mono text-xs">.env</code> e preencha o token e o modelo.</li>
          <li>
            Ligue o executor:
            <pre class="mt-1 overflow-x-auto rounded-lg bg-elevated p-3 font-mono text-xs ring-1 ring-default">pnpm --filter @sissa/local-ai start</pre>
          </li>
        </ol>
        <p class="text-xs text-muted">
          A IA local só responde mensagens: não usa ferramentas, não executa tarefas e não planeja comandos. Guia em docs/IA-LOCAL.md.
        </p>
      </div>
    </UCard>

    <UCard
      v-if="canManage"
      :ui="{ body: 'p-0 sm:p-0' }"
    >
      <template #header>
        <h2 class="text-sm font-semibold text-highlighted">
          Tokens de acesso
        </h2>
      </template>
      <div
        v-if="tokensStatus === 'pending' && !tokens.length"
        class="p-4"
      >
        <USkeleton class="h-10 w-full" />
      </div>
      <UEmpty
        v-else-if="!tokens.length"
        icon="i-lucide-key-round"
        title="Nenhum token"
        description="Crie um token para conectar o Claude Code."
        variant="naked"
        class="py-10"
      />
      <ul
        v-else
        class="divide-y divide-default"
      >
        <li
          v-for="t in tokens"
          :key="t.id"
          class="flex flex-wrap items-center gap-3 px-4 py-3"
        >
          <UIcon
            name="i-lucide-key-round"
            class="size-4 text-muted"
          />
          <div class="min-w-0 flex-1">
            <p class="text-sm font-medium text-highlighted">
              {{ t.name }}
            </p>
            <p class="text-xs text-muted">
              {{ scopeLabel(t) }} · criado por {{ t.owner }} {{ timeAgo(t.created_at) }}
              · {{ t.last_used_at ? `usado ${timeAgo(t.last_used_at)}` : 'nunca usado' }}
              <template v-if="t.expires_at">
                · expira {{ dateTime(t.expires_at) }}
              </template>
            </p>
          </div>
          <UButton
            size="xs"
            color="error"
            variant="ghost"
            icon="i-lucide-trash-2"
            label="Revogar"
            @click="revoke(t)"
          />
        </li>
      </ul>
    </UCard>

    <UCard>
      <template #header>
        <h2 class="text-sm font-semibold text-highlighted">
          Servidores MCP externos
        </h2>
      </template>
      <p class="text-sm text-muted">
        Cadastro de servidores externos (GitHub, PostgreSQL, Playwright, Notion, Figma…) com credenciais criptografadas,
        agentes e projetos autorizados. Previsto para a etapa seguinte — nenhuma ferramenta de alto risco é habilitada automaticamente.
      </p>
    </UCard>

    <UModal
      v-model:open="createOpen"
      :title="created ? 'Token criado' : 'Conectar Claude Code'"
      :ui="{ content: 'sm:max-w-2xl' }"
    >
      <template #body>
        <div
          v-if="created"
          class="space-y-4"
        >
          <UAlert
            color="warning"
            variant="subtle"
            icon="i-lucide-eye-off"
            title="Copie agora: o token não será exibido novamente."
          />
          <div>
            <p class="text-sm font-medium mb-1.5">
              1. Adicione o servidor no Claude Code
            </p>
            <div class="relative">
              <pre class="overflow-x-auto rounded-lg bg-elevated p-3 pr-12 font-mono text-xs ring-1 ring-default">{{ addCommand }}</pre>
              <UButton
                class="absolute right-2 top-2"
                size="xs"
                color="neutral"
                variant="ghost"
                icon="i-lucide-copy"
                aria-label="Copiar comando"
                @click="copy(addCommand, 'Comando copiado')"
              />
            </div>
          </div>
          <div>
            <p class="text-sm font-medium mb-1.5">
              2. No Claude Code, atenda as mensagens
            </p>
            <div class="relative">
              <pre class="rounded-lg bg-elevated p-3 font-mono text-xs ring-1 ring-default">/mcp__sissa-agents__atender_mensagens</pre>
              <UButton
                class="absolute right-2 top-2"
                size="xs"
                color="neutral"
                variant="ghost"
                icon="i-lucide-copy"
                aria-label="Copiar comando"
                @click="copy('/mcp__sissa-agents__atender_mensagens')"
              />
            </div>
          </div>
        </div>
        <form
          v-else
          id="mcp-token-form"
          class="space-y-4"
          @submit.prevent="create"
        >
          <UFormField label="Nome do token">
            <UInput
              v-model="form.name"
              class="w-full"
              :maxlength="80"
            />
          </UFormField>
          <UFormField label="Agentes que este token pode representar">
            <URadioGroup
              v-model="form.scope"
              :items="[{ label: 'Todos os agentes', value: 'all' }, { label: 'Somente os selecionados', value: 'some' }]"
              orientation="horizontal"
            />
          </UFormField>
          <ChatAgentPicker
            v-if="form.scope === 'some'"
            v-model="form.agent_ids"
            :agents="agents"
            multiple
          />
          <UFormField label="Validade">
            <USelect
              v-model="form.expires_in_days"
              class="w-48"
              :items="[{ label: '30 dias', value: 30 }, { label: '90 dias', value: 90 }, { label: '1 ano', value: 365 }, { label: 'Sem expiração', value: null }]"
            />
          </UFormField>
        </form>
      </template>
      <template #footer>
        <div class="flex w-full justify-end gap-2">
          <UButton
            v-if="created"
            label="Concluir"
            @click="createOpen = false"
          />
          <template v-else>
            <UButton
              color="neutral"
              variant="ghost"
              label="Cancelar"
              @click="createOpen = false"
            />
            <UButton
              type="submit"
              form="mcp-token-form"
              label="Gerar token"
              :loading="creating"
              :disabled="!form.name || (form.scope === 'some' && !form.agent_ids.length)"
            />
          </template>
        </div>
      </template>
    </UModal>
  </div>
</template>
