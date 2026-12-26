import type { CommandStatus } from '@sissa/contracts'

export const COMMAND_STATUS: Record<CommandStatus, { label: string, color: 'neutral' | 'info' | 'warning' | 'error' | 'success' | 'primary', icon: string }> = {
  awaiting_plan: { label: 'Aguardando plano do Atlas', color: 'warning', icon: 'i-lucide-hourglass' },
  running: { label: 'Em execução', color: 'primary', icon: 'i-lucide-loader-circle' },
  awaiting_report: { label: 'Aguardando relatório', color: 'info', icon: 'i-lucide-file-pen-line' },
  completed: { label: 'Concluído', color: 'success', icon: 'i-lucide-circle-check' },
  failed: { label: 'Com falhas', color: 'error', icon: 'i-lucide-circle-x' },
  cancelled: { label: 'Cancelado', color: 'neutral', icon: 'i-lucide-ban' },
}
