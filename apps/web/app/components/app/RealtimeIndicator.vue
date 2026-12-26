<script setup lang="ts">
const { state } = useRealtime()

const view = computed(() => {
  switch (state.value) {
    case 'connected': return { tone: 'ok' as const, label: 'Tempo real ativo', pulse: false }
    case 'connecting': return { tone: 'warning' as const, label: 'Conectando ao tempo real…', pulse: true }
    case 'idle': return { tone: 'neutral' as const, label: 'Tempo real não iniciado', pulse: false }
    default: return { tone: 'error' as const, label: 'Tempo real indisponível — reconectando automaticamente', pulse: false }
  }
})
</script>

<template>
  <UTooltip :text="view.label">
    <span
      class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs text-muted"
      role="status"
      :aria-label="view.label"
    >
      <AppStatusDot
        :tone="view.tone"
        :pulse="view.pulse"
      />
      <span class="hidden lg:inline">Ao vivo</span>
    </span>
  </UTooltip>
</template>
