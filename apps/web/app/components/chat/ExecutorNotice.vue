<script setup lang="ts">
/**
 * Aviso honesto sobre quem responde: os agentes só respondem quando há uma sessão
 * do Claude Code (Modo 1) ou o executor de IA local processando a fila.
 */
const { data: status } = useSystemStatus()
const idle = computed(() => status.value !== undefined && status.value !== null
  && !status.value.integrations.some(i => ['claude_mcp', 'local_ai'].includes(i.key) && i.status === 'connected'))
</script>

<template>
  <div
    v-if="idle"
    class="flex items-start gap-2 border-t border-default bg-warning/8 px-4 py-2 text-xs text-muted"
    role="note"
  >
    <UIcon
      name="i-lucide-plug-zap"
      class="size-4 shrink-0 text-warning mt-px"
    />
    <p>
      <span class="font-medium text-default">Nenhum executor de IA ativo.</span>
      Suas mensagens ficam na fila até o Claude Code atendê-las ou a IA local ser ligada.
      <NuxtLink
        to="/mcp"
        class="font-medium text-primary hover:underline"
      >Ver como conectar</NuxtLink>
    </p>
  </div>
</template>
