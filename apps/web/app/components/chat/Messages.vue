<script setup lang="ts">
import type { ChatMessage, Conversation } from '@sissa/contracts'

const props = defineProps<{
  conversation: Conversation
  messages: ChatMessage[]
  hasMore: boolean
  loadingOlder: boolean
  typing?: string[]
}>()

const DELIVERY_LABEL = { pending: 'aguardando', claimed: 'digitando…', replied: 'respondeu', dismissed: 'dispensou' } as const
function deliveryLabel(m: ChatMessage): string {
  return (m.deliveries ?? []).map(d => `${d.agent_name}: ${DELIVERY_LABEL[d.status]}`).join(' · ')
}
const emit = defineEmits<{ loadOlder: [], reply: [message: ChatMessage], createTask: [message: ChatMessage], edit: [message: ChatMessage] }>()

const { user } = useAuth()
const scroller = ref<HTMLElement | null>(null)
const isGroup = computed(() => props.conversation.type === 'group')

const isMine = (m: ChatMessage) => m.sender.type === 'user' && m.sender.id === user.value?.id

/** Agrupa mensagens consecutivas do mesmo remetente (balões "colados", como no WhatsApp). */
function startsRun(i: number): boolean {
  const m = props.messages[i]!
  const prev = props.messages[i - 1]
  if (!prev) return true
  if (!sameDay(prev.created_at, m.created_at)) return true
  return prev.sender.type !== m.sender.type || prev.sender.id !== m.sender.id
}

function newDay(i: number): boolean {
  const prev = props.messages[i - 1]
  return !prev || !sameDay(prev.created_at, props.messages[i]!.created_at)
}

/** Destaca @menções dos agentes participantes (texto escapado — sem v-html de conteúdo bruto). */
const mentionNames = computed(() => props.conversation.participants
  .filter(p => p.type === 'agent')
  .flatMap(p => [p.name, p.slug])
  .filter((v): v is string => !!v)
  .map(v => v.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')))

function parts(body: string): { text: string, mention: boolean }[] {
  if (!mentionNames.value.length) return [{ text: body, mention: false }]
  const re = new RegExp(`(@(?:${mentionNames.value.join('|')}))(?![\\p{L}\\p{N}_])`, 'giu')
  const out: { text: string, mention: boolean }[] = []
  let last = 0
  for (const match of body.matchAll(re)) {
    const idx = match.index ?? 0
    const before = body[idx - 1]
    if (idx > 0 && before && !/[\s(]/.test(before)) continue
    if (idx > last) out.push({ text: body.slice(last, idx), mention: false })
    out.push({ text: match[0], mention: true })
    last = idx + match[0].length
  }
  if (last < body.length) out.push({ text: body.slice(last), mention: false })
  return out
}

// Mantém o scroll no fim ao chegar mensagem nova; preserva a posição ao carregar antigas.
let prevHeight = 0
let prevFirstId: string | undefined
watch(() => props.messages, async (now) => {
  const el = scroller.value
  if (!el) return
  const loadedOlder = prevFirstId && now[0]?.id !== prevFirstId && now.some(m => m.id === prevFirstId)
  const nearBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 160
  const lastIsMine = now.length ? isMine(now[now.length - 1]!) : false
  prevHeight = el.scrollHeight
  await nextTick()
  if (loadedOlder) el.scrollTop = el.scrollHeight - prevHeight + el.scrollTop
  else if (nearBottom || lastIsMine || !prevFirstId) el.scrollTop = el.scrollHeight
  prevFirstId = now[0]?.id
}, { flush: 'pre' })

watch(() => props.typing?.length, async (n) => {
  const el = scroller.value
  if (!el || !n) return
  const nearBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 160
  await nextTick()
  if (nearBottom) el.scrollTop = el.scrollHeight
})

onMounted(() => {
  if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight
  prevFirstId = props.messages[0]?.id
})

function onScroll() {
  if (scroller.value && scroller.value.scrollTop < 80 && props.hasMore && !props.loadingOlder) emit('loadOlder')
}
</script>

<template>
  <div
    ref="scroller"
    class="chat-wallpaper flex-1 min-h-0 overflow-y-auto px-3 py-4 sm:px-[6%]"
    role="log"
    aria-live="polite"
    aria-label="Mensagens"
    @scroll.passive="onScroll"
  >
    <div
      v-if="loadingOlder"
      class="flex justify-center py-2"
    >
      <UIcon
        name="i-lucide-loader-circle"
        class="size-5 animate-spin text-muted"
      />
    </div>

    <template
      v-for="(m, i) in messages"
      :key="m.id"
    >
      <div
        v-if="newDay(i)"
        class="sticky top-0 z-10 flex justify-center py-2"
      >
        <span class="rounded-md bg-default/90 px-2.5 py-1 text-xs font-medium text-muted shadow-xs ring-1 ring-default backdrop-blur">
          {{ dayLabel(m.created_at) }}
        </span>
      </div>

      <div
        v-if="m.sender.type === 'system'"
        class="flex justify-center py-1.5"
      >
        <span class="max-w-[85%] rounded-md bg-default/80 px-3 py-1 text-center text-xs text-muted ring-1 ring-default">{{ m.body }}</span>
      </div>

      <div
        v-else
        class="group flex items-end gap-2"
        :class="[isMine(m) ? 'justify-end' : 'justify-start', startsRun(i) ? 'mt-2.5' : 'mt-0.5']"
      >
        <template v-if="!isMine(m) && isGroup">
          <AgentAvatar
            v-if="startsRun(i)"
            :src="m.sender.avatar_url"
            :name="m.sender.name"
            class="size-7 text-[10px] self-start"
          />
          <span
            v-else
            class="w-7 shrink-0"
          />
        </template>

        <div
          v-if="isMine(m)"
          class="flex items-center self-center opacity-0 group-hover:opacity-100 focus-within:opacity-100 transition-opacity"
        >
          <UButton
            icon="i-lucide-pencil"
            color="neutral"
            variant="ghost"
            size="xs"
            square
            aria-label="Editar mensagem"
            @click="emit('edit', m)"
          />
          <UButton
            icon="i-lucide-reply"
            color="neutral"
            variant="ghost"
            size="xs"
            square
            aria-label="Responder"
            @click="emit('reply', m)"
          />
          <UButton
            icon="i-lucide-list-plus"
            color="neutral"
            variant="ghost"
            size="xs"
            square
            aria-label="Criar tarefa a partir da mensagem"
            @click="emit('createTask', m)"
          />
        </div>

        <div
          class="relative max-w-[78%] sm:max-w-[65%] rounded-lg px-2.5 pt-1.5 pb-1 shadow-xs"
          :class="[
            isMine(m)
              ? 'bg-terracota-100 dark:bg-terracota-900/60 text-default'
              : 'bg-default text-default ring-1 ring-default',
            startsRun(i) ? (isMine(m) ? 'rounded-tr-sm' : 'rounded-tl-sm') : '',
          ]"
        >
          <p
            v-if="isGroup && !isMine(m) && startsRun(i)"
            class="text-xs font-semibold text-primary mb-0.5"
          >
            {{ m.sender.name }}
          </p>

          <div
            v-if="m.reply_to"
            class="mb-1 rounded-md border-l-[3px] border-primary bg-elevated/70 px-2 py-1 text-xs"
          >
            <p class="font-semibold text-primary">
              {{ m.reply_to.sender.type === 'user' && m.reply_to.sender.id === user?.id ? 'Você' : (m.reply_to.sender.name ?? 'Sistema') }}
            </p>
            <p class="line-clamp-2 text-muted">
              {{ m.reply_to.excerpt }}
            </p>
          </div>

          <ChatMarkdown
            v-if="m.sender.type === 'agent'"
            :source="m.body"
            class="pr-10"
          />
          <p
            v-else
            class="whitespace-pre-wrap break-words text-[14.5px] leading-snug"
          >
            <template
              v-for="(part, k) in parts(m.body)"
              :key="k"
            >
              <span
                v-if="part.mention"
                class="font-medium text-primary"
              >{{ part.text }}</span>
              <template v-else>
                {{ part.text }}
              </template>
            </template>
            <span
              class="invisible inline-block w-12"
              aria-hidden="true"
            />
          </p>
          <span class="absolute bottom-1 right-2 inline-flex items-center gap-0.5 text-[10.5px] text-dimmed">
            <span
              v-if="m.edited_at"
              class="italic"
            >editada</span>
            <time :datetime="m.created_at">{{ clockTime(m.created_at) }}</time>
            <UTooltip
              v-if="isMine(m) && m.deliveries?.length"
              :text="deliveryLabel(m)"
            >
              <UIcon
                :name="m.deliveries.every(d => d.status === 'replied' || d.status === 'dismissed') ? 'i-lucide-check-check' : 'i-lucide-check'"
                class="size-3.5"
                :class="m.deliveries.every(d => d.status === 'replied' || d.status === 'dismissed') ? 'text-primary' : ''"
              />
            </UTooltip>
          </span>
        </div>

        <div
          v-if="!isMine(m)"
          class="flex items-center self-center opacity-0 group-hover:opacity-100 focus-within:opacity-100 transition-opacity"
        >
          <UButton
            icon="i-lucide-reply"
            color="neutral"
            variant="ghost"
            size="xs"
            square
            aria-label="Responder"
            @click="emit('reply', m)"
          />
          <UButton
            icon="i-lucide-list-plus"
            color="neutral"
            variant="ghost"
            size="xs"
            square
            aria-label="Criar tarefa a partir da mensagem"
            @click="emit('createTask', m)"
          />
        </div>
      </div>
    </template>

    <div
      v-if="typing?.length"
      class="mt-2.5 flex items-end gap-2"
      aria-live="polite"
    >
      <div class="rounded-lg rounded-tl-sm bg-default px-3 py-2 ring-1 ring-default shadow-xs">
        <p
          v-if="conversation.type === 'group'"
          class="text-xs font-semibold text-primary mb-0.5"
        >
          {{ typing.join(', ') }}
        </p>
        <span
          class="typing-dots inline-flex gap-1"
          :aria-label="`${typing.join(', ')} digitando`"
        >
          <span /><span /><span />
        </span>
      </div>
    </div>
  </div>
</template>

<style scoped>
.typing-dots span {
  width: 6px; height: 6px; border-radius: 9999px;
  background: var(--ui-text-dimmed);
  animation: typing 1.2s infinite ease-in-out;
}
.typing-dots span:nth-child(2) { animation-delay: .15s; }
.typing-dots span:nth-child(3) { animation-delay: .3s; }
@keyframes typing { 0%, 60%, 100% { opacity: .3; transform: translateY(0) } 30% { opacity: 1; transform: translateY(-2px) } }

/* Fundo discreto com o motivo geométrico da marca (sem imagens externas). */
.chat-wallpaper {
  background-color: var(--ui-bg-muted);
  background-image: radial-gradient(color-mix(in oklab, var(--color-brand-terracota) 12%, transparent) 1px, transparent 1px);
  background-size: 22px 22px;
}
</style>
