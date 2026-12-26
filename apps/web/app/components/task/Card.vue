<script setup lang="ts">
import type { Task } from '@sissa/contracts'

defineProps<{ task: Task }>()
</script>

<template>
  <div class="space-y-2 rounded-lg bg-default p-3 text-left ring-1 ring-default shadow-xs transition-shadow hover:shadow-sm">
    <div class="flex items-center gap-2 text-xs text-muted">
      <span
        class="size-2 rounded-full"
        :style="{ background: task.project.color ?? 'var(--color-brand-terracota)' }"
      />
      <span class="font-mono">{{ task.identifier }}</span>
      <UIcon
        :name="TASK_PRIORITY[task.priority].icon"
        class="ml-auto size-3.5"
        :class="TASK_PRIORITY[task.priority].class"
      />
    </div>
    <p class="text-sm font-medium leading-snug text-highlighted line-clamp-3">
      {{ task.title }}
    </p>
    <div class="flex items-center gap-2 text-xs text-muted">
      <AgentAvatar
        v-if="task.assignee"
        :src="task.assignee.avatar_url"
        :name="task.assignee.name"
        class="size-5 text-[8px]"
      />
      <span
        v-if="task.subtasks_count"
        class="inline-flex items-center gap-1"
      ><UIcon
        name="i-lucide-list-tree"
        class="size-3.5"
      />{{ task.subtasks_done ?? 0 }}/{{ task.subtasks_count }}</span>
      <span
        v-if="task.acceptance_criteria.length"
        class="inline-flex items-center gap-1"
      ><UIcon
        name="i-lucide-list-checks"
        class="size-3.5"
      />{{ task.acceptance_criteria.filter(c => c.done).length }}/{{ task.acceptance_criteria.length }}</span>
      <span
        v-if="task.due_at"
        class="inline-flex items-center gap-1"
        :class="new Date(task.due_at) < new Date() && task.status !== 'done' ? 'text-error' : ''"
      >
        <UIcon
          name="i-lucide-calendar"
          class="size-3.5"
        />{{ new Date(task.due_at).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' }) }}
      </span>
      <span
        v-if="task.progress && task.status !== 'done'"
        class="ml-auto font-mono tabular-nums"
      >{{ task.progress }}%</span>
    </div>
  </div>
</template>
