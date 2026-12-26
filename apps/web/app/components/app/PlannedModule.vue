<script setup lang="ts">
/**
 * Exibido em módulos ainda não implementados. Não simula dados nem funcionalidades:
 * informa claramente em que fase o módulo será entregue (docs/ROADMAP.md).
 */
const props = defineProps<{ path: string, highlights?: string[] }>()
const section = computed(() => sectionFor(props.path))
</script>

<template>
  <div class="mx-auto max-w-2xl py-12">
    <UEmpty
      :icon="section?.icon"
      :title="section?.label"
      :description="`Este módulo será entregue na Fase ${section?.phase} do roadmap. Nenhum dado é exibido aqui até que a funcionalidade exista de fato.`"
      variant="naked"
      :actions="[{ label: 'Ver roadmap', icon: 'i-lucide-map', color: 'neutral', variant: 'outline', to: '/configuracoes#sobre' }]"
    />
    <UCard
      v-if="highlights?.length"
      variant="subtle"
      class="mt-8"
    >
      <p class="text-xs font-medium uppercase tracking-wide text-muted mb-3">
        Escopo planejado
      </p>
      <ul class="space-y-2">
        <li
          v-for="h in highlights"
          :key="h"
          class="flex gap-2 text-sm text-default"
        >
          <UIcon
            name="i-lucide-circle-dashed"
            class="size-4 mt-0.5 text-dimmed shrink-0"
          />
          {{ h }}
        </li>
      </ul>
    </UCard>
  </div>
</template>
