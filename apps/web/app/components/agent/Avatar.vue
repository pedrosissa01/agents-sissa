<script setup lang="ts">
/** Avatar de agente com fallback de iniciais (agentes personalizados sem imagem). */
withDefaults(defineProps<{ src?: string | null, name?: string | null, rounded?: string }>(), { rounded: 'rounded-full' })
</script>

<template>
  <img
    v-if="src"
    :src="src"
    :alt="name ?? ''"
    class="object-cover shrink-0 bg-elevated"
    :class="rounded"
  >
  <span
    v-else
    class="inline-flex shrink-0 items-center justify-center bg-primary/12 font-semibold uppercase text-primary"
    :class="rounded"
    :aria-label="name ?? undefined"
  >{{ (name ?? '?').slice(0, 2) }}</span>
</template>
