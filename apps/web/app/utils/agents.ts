import type { AgentStatus } from '@sissa/contracts'

export const AGENT_STATUS_LABEL: Record<AgentStatus, string> = {
  available: 'Disponível',
  working: 'Trabalhando',
  planning: 'Planejando',
  waiting_agent: 'Aguardando outro agente',
  waiting_approval: 'Aguardando aprovação',
  paused: 'Pausado',
  offline: 'Offline',
  error: 'Erro',
  rate_limited: 'Limite atingido',
}

export function agentStatusTone(status: AgentStatus | null | undefined): 'ok' | 'warning' | 'error' | 'neutral' | 'info' {
  switch (status) {
    case 'available': return 'ok'
    case 'working':
    case 'planning': return 'info'
    case 'waiting_agent':
    case 'waiting_approval':
    case 'paused':
    case 'rate_limited': return 'warning'
    case 'error': return 'error'
    default: return 'neutral'
  }
}
