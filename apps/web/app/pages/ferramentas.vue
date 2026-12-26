<script setup lang="ts">
useHead({ title: 'Ferramentas · Sissa Agents' })
const groups = computed(() => {
  const map = new Map<string, typeof MCP_TOOLS>()
  for (const t of MCP_TOOLS) map.set(t.group, [...(map.get(t.group) ?? []), t])
  return [...map.entries()]
})
</script>

<template>
  <div class="mx-auto w-full max-w-4xl space-y-6">
    <header>
      <h1 class="text-xl font-semibold tracking-tight text-highlighted">
        Ferramentas
      </h1>
      <p class="text-sm text-muted mt-1">
        Ferramentas que o servidor MCP da Sissa Agents oferece ao Claude Code. Toda chamada é autenticada pelo token,
        limitada aos agentes do escopo e registrada na auditoria.
      </p>
    </header>

    <UCard
      v-for="[group, tools] in groups"
      :key="group"
      :ui="{ body: 'p-0 sm:p-0' }"
    >
      <template #header>
        <h2 class="text-sm font-semibold text-highlighted">
          {{ group }}
        </h2>
      </template>
      <ul class="divide-y divide-default">
        <li
          v-for="t in tools"
          :key="t.name"
          class="flex items-start gap-3 px-4 py-3"
        >
          <UIcon
            :name="t.write ? 'i-lucide-pencil-line' : 'i-lucide-eye'"
            class="size-4 mt-0.5 shrink-0"
            :class="t.write ? 'text-warning' : 'text-muted'"
          />
          <div class="min-w-0 flex-1">
            <p class="text-sm font-medium text-highlighted">
              {{ t.title }} <code class="ml-1 font-mono text-xs text-muted">{{ t.name }}</code>
            </p>
            <p class="text-sm text-muted">
              {{ t.description }}
            </p>
          </div>
          <UBadge
            :label="t.write ? 'Escrita' : 'Leitura'"
            :color="t.write ? 'warning' : 'neutral'"
            variant="subtle"
            size="sm"
          />
        </li>
      </ul>
    </UCard>

    <UCard>
      <template #header>
        <h2 class="text-sm font-semibold text-highlighted">
          Prompts MCP
        </h2>
        <p class="text-xs text-muted mt-1">
          No Claude Code, aparecem como comandos <code class="font-mono">/mcp__sissa-agents__&lt;nome&gt;</code>.
        </p>
      </template>
      <ul class="space-y-2">
        <li
          v-for="p in MCP_PROMPTS"
          :key="p.name"
          class="text-sm"
        >
          <code class="font-mono text-primary">{{ p.name }}</code> — <span class="text-muted">{{ p.description }}</span>
        </li>
      </ul>
    </UCard>
  </div>
</template>
