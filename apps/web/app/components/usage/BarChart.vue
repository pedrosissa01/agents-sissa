<script setup lang="ts">
/**
 * Barras verticais de série única (sem legenda: o título nomeia a série).
 * Marcas finas, topo arredondado de 4px ancorado na base, gap de 2px,
 * tooltip por barra com área de toque maior que a marca, e tabela alternativa.
 */
const props = defineProps<{ data: { label: string, value: number, extra?: string }[], title: string, unit?: string }>()

const max = computed(() => Math.max(1, ...props.data.map(d => d.value)))
const ticks = computed(() => {
  const m = max.value
  const step = Math.max(1, Math.ceil(m / 4))
  return [0, step, step * 2, step * 3, step * 4].filter(t => t <= Math.max(m, step * 4))
})
const top = computed(() => ticks.value[ticks.value.length - 1] || 1)
const hover = ref<number | null>(null)
const showTable = ref(false)
</script>

<template>
  <div class="space-y-2">
    <div class="flex items-center justify-between">
      <h3 class="text-sm font-semibold text-highlighted">
        {{ title }}
      </h3>
      <UButton
        size="xs"
        color="neutral"
        variant="ghost"
        :icon="showTable ? 'i-lucide-bar-chart-3' : 'i-lucide-table'"
        :label="showTable ? 'Gráfico' : 'Tabela'"
        @click="showTable = !showTable"
      />
    </div>

    <table
      v-if="showTable"
      class="w-full text-sm"
    >
      <thead>
        <tr class="text-left text-xs text-muted">
          <th class="py-1 font-medium">
            Dia
          </th><th class="py-1 text-right font-medium">
            {{ unit ?? 'Valor' }}
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="d in data"
          :key="d.label"
          class="border-t border-default"
        >
          <td class="py-1 text-default">
            {{ d.label }}
          </td>
          <td class="py-1 text-right font-mono tabular-nums">
            {{ d.value }}<span
              v-if="d.extra"
              class="ml-2 text-xs text-muted"
            >{{ d.extra }}</span>
          </td>
        </tr>
      </tbody>
    </table>

    <div
      v-else
      class="relative flex h-44 gap-2"
      role="img"
      :aria-label="`${title}: máximo ${max} ${unit ?? ''}`"
    >
      <!-- Eixo Y recessivo -->
      <div class="flex h-full flex-col-reverse justify-between pb-5 text-right text-[10px] text-dimmed tabular-nums">
        <span
          v-for="t in ticks"
          :key="t"
        >{{ t }}</span>
      </div>
      <div class="relative flex-1">
        <div class="absolute inset-x-0 top-0 bottom-5 flex flex-col-reverse justify-between">
          <div
            v-for="t in ticks"
            :key="t"
            class="border-t border-default/60"
          />
        </div>
        <div class="absolute inset-x-0 top-0 bottom-5 flex items-end gap-[2px]">
          <div
            v-for="(d, i) in data"
            :key="d.label"
            class="relative flex h-full flex-1 items-end justify-center"
            tabindex="0"
            :aria-label="`${d.label}: ${d.value} ${unit ?? ''}`"
            @mouseenter="hover = i"
            @mouseleave="hover = null"
            @focus="hover = i"
            @blur="hover = null"
          >
            <div
              class="w-full max-w-4 rounded-t-[4px] transition-opacity"
              :class="hover !== null && hover !== i ? 'opacity-50' : ''"
              :style="{ height: `${(d.value / top) * 100}%`, minHeight: d.value ? '2px' : '0', background: 'var(--chart-1)' }"
            />
            <div
              v-if="hover === i"
              class="pointer-events-none absolute bottom-full z-10 mb-1 whitespace-nowrap rounded-md bg-default px-2 py-1 text-xs shadow-md ring-1 ring-default"
            >
              <p class="text-muted">
                {{ d.label }}
              </p>
              <p class="font-medium text-highlighted tabular-nums">
                {{ d.value }} {{ unit }}
              </p>
              <p
                v-if="d.extra"
                class="text-muted"
              >
                {{ d.extra }}
              </p>
            </div>
          </div>
        </div>
        <div class="absolute inset-x-0 bottom-0 flex justify-between text-[10px] text-dimmed">
          <span>{{ data[0]?.label }}</span><span>{{ data[data.length - 1]?.label }}</span>
        </div>
      </div>
    </div>
  </div>
</template>
