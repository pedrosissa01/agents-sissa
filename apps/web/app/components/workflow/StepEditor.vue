<script setup lang="ts">
import type { Agent, WorkflowStep } from '@sissa/contracts'

/**
 * Editor de uma etapa. Inputs nativos/USelect fora de v-for genérico para evitar
 * a perda de escopo do vue-tsc em componentes genéricos dentro de v-for.
 */
const step = defineModel<WorkflowStep>({ required: true })
defineProps<{ index: number, otherKeys: string[], agents: Agent[], disabled?: boolean }>()
defineEmits<{ remove: [], up: [], down: [] }>()

function set<K extends keyof WorkflowStep>(key: K, value: WorkflowStep[K]) {
  step.value = { ...step.value, [key]: value }
}
function toggleDep(key: string) {
  const deps = step.value.depends_on ?? []
  set('depends_on', deps.includes(key) ? deps.filter(d => d !== key) : [...deps, key])
}
const input = 'h-8 w-full rounded-md bg-default px-2.5 text-sm text-highlighted ring-1 ring-inset ring-accented placeholder:text-dimmed focus:outline-none focus:ring-2 focus:ring-primary disabled:opacity-75'
</script>

<template>
  <div class="space-y-3 rounded-lg p-3 ring-1 ring-default">
    <div class="flex items-center gap-2">
      <span class="flex size-6 items-center justify-center rounded-full bg-elevated text-xs font-semibold">{{ index + 1 }}</span>
      <input
        :value="step.title"
        :class="input"
        placeholder="Título da etapa"
        :disabled="disabled"
        aria-label="Título da etapa"
        @input="set('title', ($event.target as HTMLInputElement).value)"
      >
      <input
        :value="step.key"
        :class="[input, 'w-32 font-mono']"
        placeholder="chave"
        :disabled="disabled"
        aria-label="Chave da etapa"
        @input="set('key', ($event.target as HTMLInputElement).value.toLowerCase().replace(/[^a-z0-9-]/g, '-'))"
      >
      <template v-if="!disabled">
        <UButton
          icon="i-lucide-arrow-up"
          size="xs"
          color="neutral"
          variant="ghost"
          square
          aria-label="Mover para cima"
          @click="$emit('up')"
        />
        <UButton
          icon="i-lucide-arrow-down"
          size="xs"
          color="neutral"
          variant="ghost"
          square
          aria-label="Mover para baixo"
          @click="$emit('down')"
        />
        <UButton
          icon="i-lucide-trash-2"
          size="xs"
          color="error"
          variant="ghost"
          square
          aria-label="Remover etapa"
          @click="$emit('remove')"
        />
      </template>
    </div>
    <div class="grid gap-2 sm:grid-cols-3">
      <label class="space-y-1 text-xs text-muted">Agente
        <select
          :value="step.agent ?? ''"
          :class="input"
          :disabled="disabled || step.requires_approval"
          @change="set('agent', ($event.target as HTMLSelectElement).value || null)"
        >
          <option value="">— nenhum —</option>
          <option
            v-for="a in agents"
            :key="a.id"
            :value="a.slug"
          >{{ a.name }} · {{ a.role_title }}</option>
        </select>
      </label>
      <label class="space-y-1 text-xs text-muted">Timeout (min)
        <input
          type="number"
          min="5"
          max="10080"
          :value="step.timeout_minutes ?? ''"
          :class="input"
          :disabled="disabled"
          @input="set('timeout_minutes', Number(($event.target as HTMLInputElement).value) || null)"
        >
      </label>
      <label class="space-y-1 text-xs text-muted">Tentativas
        <input
          type="number"
          min="1"
          max="5"
          :value="step.max_attempts ?? 1"
          :class="input"
          :disabled="disabled"
          @input="set('max_attempts', Number(($event.target as HTMLInputElement).value) || 1)"
        >
      </label>
    </div>
    <textarea
      :value="step.instructions ?? ''"
      rows="2"
      :class="[input, 'h-auto py-1.5']"
      placeholder="Instruções para o agente"
      :disabled="disabled"
      @input="set('instructions', ($event.target as HTMLTextAreaElement).value)"
    />
    <input
      :value="step.expected_output ?? ''"
      :class="input"
      placeholder="Resultado esperado"
      :disabled="disabled"
      @input="set('expected_output', ($event.target as HTMLInputElement).value || null)"
    >
    <div class="flex flex-wrap items-center gap-2 text-xs">
      <span class="text-muted">Depende de:</span>
      <button
        v-for="k in otherKeys"
        :key="k"
        type="button"
        class="rounded-full px-2 py-0.5 font-mono ring-1"
        :class="(step.depends_on ?? []).includes(k) ? 'bg-primary/10 text-primary ring-primary/40' : 'text-muted ring-default'"
        :disabled="disabled"
        @click="toggleDep(k)"
      >
        {{ k }}
      </button>
      <span
        v-if="!otherKeys.length"
        class="text-dimmed"
      >—</span>
      <label class="ml-auto inline-flex items-center gap-1.5 text-muted">
        <input
          type="checkbox"
          :checked="!!step.requires_approval"
          :disabled="disabled"
          @change="set('requires_approval', ($event.target as HTMLInputElement).checked)"
        >
        Aprovação humana
      </label>
    </div>
  </div>
</template>
