import type { MemoryCategory, MemoryScope } from '@sissa/contracts'

export const MEMORY_SCOPE: Record<MemoryScope, { label: string, icon: string }> = {
  organization: { label: 'Organização', icon: 'i-lucide-building-2' },
  project: { label: 'Projeto', icon: 'i-lucide-folder-kanban' },
  agent: { label: 'Agente', icon: 'i-lucide-bot' },
  execution: { label: 'Execução', icon: 'i-lucide-play' },
  conversation: { label: 'Conversa', icon: 'i-lucide-message-circle' },
}

export const MEMORY_CATEGORY: Record<MemoryCategory, string> = {
  preference: 'Preferência',
  decision: 'Decisão',
  requirement: 'Requisito',
  architecture: 'Arquitetura',
  fact: 'Fato',
  note: 'Nota',
  lesson: 'Lição aprendida',
}
