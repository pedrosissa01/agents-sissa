<script setup lang="ts">
/**
 * Aviso honesto sobre quem responde: os agentes só respondem quando há uma sessão
 * do Claude Code conectada via MCP processando a fila (Modo 1).
 */
const { data: status } = useSystemStatus()
const mcp = computed(() => status.value?.integrations.find(i => i.key === 'claude_mcp'))
</script>

<template>
  <div
    v-if="mcp && mcp.status !== 'connected'"
    class="flex items-start gap-2 border-t border-default bg-warning/8 px-4 py-2 text-xs text-muted"
    role="note"
  >
    <UIcon
      name="i-lucide-plug-zap"
      class="size-4 shrink-0 text-warning mt-px"
    />
    <p>
      <span class="font-medium text-default">Nenhuma sessão do Claude Code ativa.</span>
      Suas mensagens ficam na fila e são respondidas quando o Claude Code estiver conectado e você pedir para atender as mensagens.
      <NuxtLink
        to="/mcp"
        class="font-medium text-primary hover:underline"
      >Conectar Claude Code</NuxtLink>
    </p>
  </div>
</template>
