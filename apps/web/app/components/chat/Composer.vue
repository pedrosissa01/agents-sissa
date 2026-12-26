<script setup lang="ts">
import type { ChatMessage, Participant } from '@sissa/contracts'

const props = defineProps<{ participants: Participant[], sending: boolean, replyTo: ChatMessage | null, editing?: ChatMessage | null }>()
const emit = defineEmits<{ send: [body: string], cancelReply: [], attach: [file: File], cancelEdit: [] }>()
const fileInput = ref<HTMLInputElement | null>(null)
function pickFile(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (file) emit('attach', file)
  if (fileInput.value) fileInput.value.value = ''
}

const { user } = useAuth()
const text = ref('')
const textarea = ref<HTMLTextAreaElement | null>(null)

// ---- Autocompletar @menção ----
const mentionQuery = ref<string | null>(null)
const mentionIndex = ref(0)
const agents = computed(() => props.participants.filter(p => p.type === 'agent'))
const suggestions = computed(() => {
  if (mentionQuery.value === null) return []
  const q = mentionQuery.value.toLowerCase()
  return agents.value.filter(a => (a.name ?? '').toLowerCase().startsWith(q) || (a.slug ?? '').startsWith(q)).slice(0, 6)
})

function detectMention() {
  const el = textarea.value
  if (!el) return
  const before = text.value.slice(0, el.selectionStart ?? text.value.length)
  const match = before.match(/(?:^|[\s(])@([\p{L}\p{N}_]*)$/u)
  mentionQuery.value = match ? match[1]! : null
  mentionIndex.value = 0
}

function applyMention(p: Participant) {
  const el = textarea.value
  if (!el || !p.name) return
  const caret = el.selectionStart ?? text.value.length
  const before = text.value.slice(0, caret).replace(/@([\p{L}\p{N}_]*)$/u, `@${p.name} `)
  text.value = before + text.value.slice(caret)
  mentionQuery.value = null
  nextTick(() => {
    el.focus()
    el.setSelectionRange(before.length, before.length)
    autosize()
  })
}

function autosize() {
  const el = textarea.value
  if (!el) return
  el.style.height = 'auto'
  el.style.height = `${Math.min(el.scrollHeight, 160)}px`
}

function onKeydown(e: KeyboardEvent) {
  if (suggestions.value.length) {
    if (e.key === 'ArrowDown') {
      e.preventDefault()
      mentionIndex.value = (mentionIndex.value + 1) % suggestions.value.length
      return
    }
    if (e.key === 'ArrowUp') {
      e.preventDefault()
      mentionIndex.value = (mentionIndex.value - 1 + suggestions.value.length) % suggestions.value.length
      return
    }
    if (e.key === 'Enter' || e.key === 'Tab') {
      e.preventDefault()
      applyMention(suggestions.value[mentionIndex.value]!)
      return
    }
    if (e.key === 'Escape') {
      mentionQuery.value = null
      return
    }
  }
  // Enter envia; Shift+Enter quebra linha (como no WhatsApp Web).
  if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
    e.preventDefault()
    submit()
  }
  if (e.key === 'Escape' && props.replyTo) emit('cancelReply')
  if (e.key === 'Escape' && props.editing) emit('cancelEdit')
}

function submit() {
  const body = text.value.trim()
  if (!body || props.sending) return
  emit('send', body)
  text.value = ''
  mentionQuery.value = null
  nextTick(autosize)
}

function focus() {
  textarea.value?.focus()
}

watch(() => props.replyTo, (v) => {
  if (v) nextTick(focus)
})
watch(() => props.editing, (m) => {
  text.value = m ? m.body : ''
  nextTick(() => {
    autosize()
    focus()
  })
})

defineExpose({ focus })
</script>

<template>
  <div class="relative border-t border-default bg-default px-3 py-2.5 sm:px-4">
    <!-- Sugestões de menção -->
    <ul
      v-if="suggestions.length"
      class="absolute bottom-full left-3 mb-2 w-64 overflow-hidden rounded-lg bg-default shadow-lg ring-1 ring-default"
      role="listbox"
      aria-label="Mencionar agente"
    >
      <li
        v-for="(s, i) in suggestions"
        :key="s.id"
      >
        <button
          type="button"
          role="option"
          :aria-selected="i === mentionIndex"
          class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm"
          :class="i === mentionIndex ? 'bg-elevated' : ''"
          @mousedown.prevent="applyMention(s)"
          @mouseenter="mentionIndex = i"
        >
          <AgentAvatar
            :src="s.avatar_url"
            :name="s.name"
            class="size-6 text-[9px]"
          />
          <span class="font-medium text-highlighted">{{ s.name }}</span>
          <span class="truncate text-xs text-muted">{{ s.role_title }}</span>
        </button>
      </li>
    </ul>
    <!-- Edição -->
    <div
      v-if="editing"
      class="mb-2 flex items-center gap-2 rounded-md border-l-[3px] border-primary bg-elevated px-3 py-2 text-xs"
    >
      <UIcon
        name="i-lucide-pencil"
        class="size-4 text-primary"
      />
      <span class="flex-1 font-semibold text-primary">Editando mensagem</span>
      <UButton
        icon="i-lucide-x"
        color="neutral"
        variant="ghost"
        size="xs"
        square
        aria-label="Cancelar edição"
        @click="emit('cancelEdit')"
      />
    </div>

    <!-- Resposta -->
    <div
      v-if="replyTo"
      class="mb-2 flex items-start gap-2 rounded-md border-l-[3px] border-primary bg-elevated px-3 py-2"
    >
      <div class="min-w-0 flex-1 text-xs">
        <p class="font-semibold text-primary">
          Respondendo a {{ replyTo.sender.type === 'user' && replyTo.sender.id === user?.id ? 'você' : replyTo.sender.name }}
        </p>
        <p class="line-clamp-2 text-muted">
          {{ replyTo.body }}
        </p>
      </div>
      <UButton
        icon="i-lucide-x"
        color="neutral"
        variant="ghost"
        size="xs"
        square
        aria-label="Cancelar resposta"
        @click="emit('cancelReply')"
      />
    </div>

    <form
      class="flex items-end gap-2"
      @submit.prevent="submit"
    >
      <UTooltip text="Anexar arquivo">
        <UButton
          icon="i-lucide-paperclip"
          color="neutral"
          variant="ghost"
          size="lg"
          square
          class="rounded-full"
          aria-label="Anexar arquivo"
          @click="fileInput?.click()"
        />
      </UTooltip>
      <input
        ref="fileInput"
        type="file"
        class="hidden"
        @change="pickFile"
      >
      <div class="flex-1 rounded-2xl bg-elevated px-4 py-2 ring-1 ring-default focus-within:ring-primary/60 transition-shadow">
        <textarea
          ref="textarea"
          v-model="text"
          rows="1"
          class="block w-full resize-none bg-transparent text-[14.5px] leading-6 text-default placeholder:text-dimmed focus:outline-none"
          :placeholder="agents.length > 1 ? 'Mensagem — use @ para mencionar um agente' : 'Mensagem'"
          aria-label="Mensagem"
          maxlength="10000"
          @input="autosize(); detectMention()"
          @click="detectMention"
          @keydown="onKeydown"
        />
      </div>
      <UButton
        type="submit"
        icon="i-lucide-send-horizontal"
        size="lg"
        class="rounded-full"
        square
        :loading="sending"
        :disabled="!text.trim()"
        aria-label="Enviar"
      />
    </form>
  </div>
</template>
