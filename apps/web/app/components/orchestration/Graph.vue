<script setup lang="ts">
import type { TaskStatus } from '@sissa/contracts'

/**
 * Grafo de dependências em camadas (DAG): colunas por nível de dependência,
 * arestas em SVG. Sem bibliotecas externas.
 */
export interface GraphNode {
  key: string
  title: string
  status?: TaskStatus
  agent?: { name: string, avatar_url: string | null } | null
  kind?: 'work' | 'checkpoint'
  depends_on: string[]
}

const props = defineProps<{ nodes: GraphNode[] }>()
const emit = defineEmits<{ select: [key: string] }>()

const NODE_W = 200
const NODE_H = 64
const GAP_X = 56
const GAP_Y = 20
const PAD = 12

const layout = computed(() => {
  const byKey = new Map(props.nodes.map(n => [n.key, n]))
  const level = new Map<string, number>()
  const depth = (key: string, seen = new Set<string>()): number => {
    if (level.has(key)) return level.get(key)!
    if (seen.has(key)) return 0
    seen.add(key)
    const deps = byKey.get(key)?.depends_on.filter(d => byKey.has(d)) ?? []
    const value = deps.length ? Math.max(...deps.map(d => depth(d, seen))) + 1 : 0
    level.set(key, value)
    return value
  }
  props.nodes.forEach(n => depth(n.key))

  const columns: GraphNode[][] = []
  for (const n of props.nodes) {
    const l = level.get(n.key) ?? 0
    ;(columns[l] ??= []).push(n)
  }
  const pos = new Map<string, { x: number, y: number }>()
  columns.forEach((col, ci) => col.forEach((n, ri) => pos.set(n.key, { x: PAD + ci * (NODE_W + GAP_X), y: PAD + ri * (NODE_H + GAP_Y) })))

  const edges = props.nodes.flatMap(n => n.depends_on.filter(d => pos.has(d)).map((d) => {
    const a = pos.get(d)!
    const b = pos.get(n.key)!
    const x1 = a.x + NODE_W
    const y1 = a.y + NODE_H / 2
    const x2 = b.x
    const y2 = b.y + NODE_H / 2
    const mid = (x1 + x2) / 2
    return { id: `${d}->${n.key}`, d: `M ${x1} ${y1} C ${mid} ${y1}, ${mid} ${y2}, ${x2} ${y2}`, done: byKey.get(d)?.status === 'done' }
  }))

  const width = PAD * 2 + columns.length * NODE_W + Math.max(0, columns.length - 1) * GAP_X
  const height = PAD * 2 + Math.max(1, ...columns.map(c => c.length)) * (NODE_H + GAP_Y) - GAP_Y
  return { pos, edges, width, height }
})

function tone(status?: TaskStatus) {
  switch (status) {
    case 'done': return 'ring-success/50 bg-success/8'
    case 'running': return 'ring-primary bg-primary/8'
    case 'failed':
    case 'blocked': return 'ring-error/60 bg-error/8'
    case 'awaiting_approval': return 'ring-warning/60 bg-warning/8'
    case 'cancelled': return 'ring-default opacity-60'
    default: return 'ring-default bg-default'
  }
}
</script>

<template>
  <div class="overflow-auto rounded-lg bg-elevated/40 ring-1 ring-default">
    <div
      class="relative"
      :style="{ width: `${layout.width}px`, height: `${layout.height}px` }"
    >
      <svg
        class="absolute inset-0"
        :width="layout.width"
        :height="layout.height"
        aria-hidden="true"
      >
        <defs>
          <marker
            id="arrow"
            viewBox="0 0 10 10"
            refX="9"
            refY="5"
            markerWidth="6"
            markerHeight="6"
            orient="auto-start-reverse"
          >
            <path
              d="M 0 0 L 10 5 L 0 10 z"
              fill="var(--ui-border-accented)"
            />
          </marker>
        </defs>
        <path
          v-for="e in layout.edges"
          :key="e.id"
          :d="e.d"
          fill="none"
          :stroke="e.done ? 'var(--ui-color-success-500)' : 'var(--ui-border-accented)'"
          stroke-width="1.5"
          marker-end="url(#arrow)"
        />
      </svg>
      <button
        v-for="n in nodes"
        :key="n.key"
        type="button"
        class="absolute flex flex-col justify-center gap-1 rounded-lg px-3 text-left ring-1 transition-shadow hover:shadow-sm focus-visible:outline-2 focus-visible:outline-primary"
        :class="tone(n.status)"
        :style="{ left: `${layout.pos.get(n.key)?.x}px`, top: `${layout.pos.get(n.key)?.y}px`, width: '200px', height: '64px' }"
        @click="emit('select', n.key)"
      >
        <span class="flex items-center gap-1.5 text-[11px] text-muted">
          <UIcon
            v-if="n.status"
            :name="TASK_STATUS[n.status].icon"
            class="size-3.5"
          />
          <UIcon
            v-if="n.kind === 'checkpoint'"
            name="i-lucide-shield-check"
            class="size-3.5 text-warning"
          />
          <span class="truncate">{{ n.kind === 'checkpoint' ? 'Aprovação humana' : (n.agent?.name ?? 'Sem agente') }}</span>
          <AgentAvatar
            v-if="n.agent && n.kind !== 'checkpoint'"
            :src="n.agent.avatar_url"
            :name="n.agent.name"
            class="ml-auto size-5 text-[8px]"
          />
        </span>
        <span class="line-clamp-2 text-xs font-medium leading-tight text-highlighted">{{ n.title }}</span>
      </button>
    </div>
  </div>
</template>
