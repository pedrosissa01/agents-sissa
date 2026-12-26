<script setup lang="ts">
interface RepoRow { url: string, branch: string }

// Inputs nativos: o vue-tsc 3.3 perde o escopo do v-for dentro do UInput (componente genérico).
const rows = defineModel<RepoRow[]>({ required: true })
defineProps<{ disabled?: boolean }>()

function update(index: number, key: keyof RepoRow, event: Event) {
  const value = (event.target as HTMLInputElement).value
  rows.value = rows.value.map((row, i) => (i === index ? { ...row, [key]: value } : row))
}
function remove(index: number) {
  rows.value = rows.value.filter((_, i) => i !== index)
}

const inputClass = 'h-8 rounded-md bg-default px-2.5 text-sm text-highlighted ring-1 ring-inset ring-accented placeholder:text-dimmed focus:outline-none focus:ring-2 focus:ring-primary disabled:opacity-75'
</script>

<template>
  <div
    v-if="rows.length"
    class="space-y-2"
  >
    <div
      v-for="(row, index) in rows"
      :key="index"
      class="flex gap-2"
    >
      <input
        :value="row.url"
        placeholder="https://github.com/org/repo"
        :class="[inputClass, 'flex-1 min-w-0']"
        :disabled="disabled"
        aria-label="URL do repositório"
        @input="update(index, 'url', $event)"
      >
      <input
        :value="row.branch"
        placeholder="main"
        :class="[inputClass, 'w-28']"
        :disabled="disabled"
        aria-label="Branch"
        @input="update(index, 'branch', $event)"
      >
      <UButton
        v-if="!disabled"
        icon="i-lucide-x"
        color="neutral"
        variant="ghost"
        square
        aria-label="Remover repositório"
        @click="remove(index)"
      />
    </div>
  </div>
  <p
    v-else
    class="text-sm text-dimmed"
  >
    Nenhum repositório cadastrado.
  </p>
</template>
