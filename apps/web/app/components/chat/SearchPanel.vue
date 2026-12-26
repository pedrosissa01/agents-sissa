<script setup lang="ts">
import type { ApiCollection, ChatMessage } from '@sissa/contracts'
import { refDebounced } from '@vueuse/core'

const props = defineProps<{ conversationId: string }>()
const open = defineModel<boolean>('open', { default: false })
const { $api } = useNuxtApp()

const q = ref('')
const term = refDebounced(q, 300)
const results = ref<ChatMessage[]>([])
const loading = ref(false)

watch(term, async (t) => {
  if (t.trim().length < 2) {
    results.value = []
    return
  }
  loading.value = true
  try {
    results.value = (await $api<ApiCollection<ChatMessage>>(`/api/conversations/${props.conversationId}/search`, { query: { q: t } })).data
  }
  finally {
    loading.value = false
  }
})

function escapeRegExp(s: string): string {
  return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

function highlight(body: string): { text: string, hit: boolean }[] {
  const t = term.value.trim()
  if (!t) return [{ text: body, hit: false }]
  return body.split(new RegExp(`(${escapeRegExp(t)})`, 'gi')).map(part => ({ text: part, hit: part.toLowerCase() === t.toLowerCase() }))
}
</script>

<template>
  <USlideover
    v-model:open="open"
    title="Buscar na conversa"
  >
    <template #body>
      <UInput
        v-model="q"
        icon="i-lucide-search"
        placeholder="Digite ao menos 2 caracteres"
        class="w-full"
        autofocus
        :loading="loading"
      />
      <p
        v-if="term.trim().length >= 2 && !loading && !results.length"
        class="mt-6 text-center text-sm text-muted"
      >
        Nada encontrado.
      </p>
      <ul class="mt-4 space-y-3">
        <li
          v-for="m in results"
          :key="m.id"
          class="rounded-lg p-3 ring-1 ring-default"
        >
          <p class="text-xs text-muted">
            <span class="font-medium text-default">{{ m.sender.name ?? 'Sistema' }}</span> · {{ dateTime(m.created_at) }}
          </p>
          <p class="mt-1 line-clamp-4 whitespace-pre-wrap text-sm">
            <template
              v-for="(p, i) in highlight(m.body)"
              :key="i"
            >
              <mark
                v-if="p.hit"
                class="rounded bg-primary/20 px-0.5 text-default"
              >{{ p.text }}</mark><template v-else>
                {{ p.text }}
              </template>
            </template>
          </p>
        </li>
      </ul>
    </template>
  </USlideover>
</template>
