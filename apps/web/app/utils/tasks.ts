import type { TaskPriority, TaskStatus } from '@sissa/contracts'

export const TASK_STATUS: Record<TaskStatus, { label: string, color: 'neutral' | 'info' | 'warning' | 'error' | 'success' | 'primary', icon: string }> = {
  backlog: { label: 'Backlog', color: 'neutral', icon: 'i-lucide-circle-dashed' },
  pending: { label: 'Pendente', color: 'neutral', icon: 'i-lucide-circle' },
  planning: { label: 'Planejando', color: 'info', icon: 'i-lucide-compass' },
  running: { label: 'Em execução', color: 'primary', icon: 'i-lucide-loader-circle' },
  blocked: { label: 'Bloqueada', color: 'error', icon: 'i-lucide-octagon-pause' },
  awaiting_approval: { label: 'Aguardando aprovação', color: 'warning', icon: 'i-lucide-shield-question' },
  in_review: { label: 'Em revisão', color: 'info', icon: 'i-lucide-eye' },
  done: { label: 'Concluída', color: 'success', icon: 'i-lucide-circle-check' },
  failed: { label: 'Falhou', color: 'error', icon: 'i-lucide-circle-x' },
  cancelled: { label: 'Cancelada', color: 'neutral', icon: 'i-lucide-ban' },
}

/** Colunas do kanban (cancelada/falhou ficam ao fim). */
export const KANBAN_COLUMNS: TaskStatus[] = ['backlog', 'pending', 'planning', 'running', 'blocked', 'awaiting_approval', 'in_review', 'done', 'failed', 'cancelled']

export const TASK_PRIORITY: Record<TaskPriority, { label: string, icon: string, class: string }> = {
  urgent: { label: 'Urgente', icon: 'i-lucide-siren', class: 'text-error' },
  high: { label: 'Alta', icon: 'i-lucide-signal-high', class: 'text-warning' },
  medium: { label: 'Média', icon: 'i-lucide-signal-medium', class: 'text-muted' },
  low: { label: 'Baixa', icon: 'i-lucide-signal-low', class: 'text-dimmed' },
}

export function fileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`
}
