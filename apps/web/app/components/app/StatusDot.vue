<script setup lang="ts">
type Tone = 'ok' | 'warning' | 'error' | 'neutral' | 'info'

const props = withDefaults(defineProps<{ tone: Tone, pulse?: boolean }>(), { pulse: false })

const color = computed(() => ({
  ok: 'bg-success',
  warning: 'bg-warning',
  error: 'bg-error',
  info: 'bg-info',
  neutral: 'bg-(--ui-text-dimmed)',
}[props.tone]))
</script>

<template>
  <span
    class="relative inline-flex size-2 shrink-0"
    aria-hidden="true"
  >
    <span
      v-if="pulse"
      class="absolute inset-0 rounded-full opacity-60 animate-ping"
      :class="color"
    />
    <span
      class="relative inline-flex size-2 rounded-full"
      :class="color"
    />
  </span>
</template>
