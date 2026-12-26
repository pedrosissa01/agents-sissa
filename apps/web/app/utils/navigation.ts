import type { NavigationMenuItem } from '@nuxt/ui'

/**
 * Fonte única da navegação: sidebar, command palette e breadcrumbs.
 * `phase` indica em qual fase do roadmap o módulo passa a funcionar (docs/ROADMAP.md).
 */
export interface AppSection {
  label: string
  to: string
  icon: string
  description: string
  phase: number
  /** Módulo já funcional. Os demais exibem o selo da fase prevista. */
  ready?: boolean
}

export const APP_SECTIONS: AppSection[] = [
  { label: 'Visão geral', to: '/', icon: 'i-lucide-layout-dashboard', description: 'Saúde do sistema e atividades', phase: 1, ready: true },
  { label: 'Conversas', to: '/conversas', icon: 'i-lucide-messages-square', description: 'Chats individuais e em grupo', phase: 2, ready: true },
  { label: 'Central de comando', to: '/comando', icon: 'i-lucide-terminal-square', description: 'Pedidos ao Atlas, planos e execuções', phase: 6, ready: true },
  { label: 'Agentes', to: '/agentes', icon: 'i-lucide-bot', description: 'Equipe digital e perfis', phase: 2, ready: true },
  { label: 'Projetos', to: '/projetos', icon: 'i-lucide-folder-kanban', description: 'Projetos, instruções e agentes', phase: 2, ready: true },
  { label: 'Tarefas', to: '/tarefas', icon: 'i-lucide-list-checks', description: 'Kanban, lista e dependências', phase: 4, ready: true },
  { label: 'Workflows', to: '/workflows', icon: 'i-lucide-workflow', description: 'Fluxos multiagentes reutilizáveis', phase: 6, ready: true },
  { label: 'Base de conhecimento', to: '/conhecimento', icon: 'i-lucide-library', description: 'Documentos, memórias, versões e busca', phase: 5, ready: true },
  { label: 'Ferramentas', to: '/ferramentas', icon: 'i-lucide-wrench', description: 'Ferramentas MCP disponíveis aos agentes', phase: 3, ready: true },
  { label: 'Servidores MCP', to: '/mcp', icon: 'i-lucide-plug', description: 'Conectar Claude Code e servidores', phase: 3, ready: true },
  { label: 'Aprovações', to: '/aprovacoes', icon: 'i-lucide-shield-check', description: 'Operações sensíveis pendentes', phase: 4, ready: true },
  { label: 'Atividades', to: '/atividades', icon: 'i-lucide-activity', description: 'Trilha de auditoria', phase: 1, ready: true },
  { label: 'Utilização', to: '/utilizacao', icon: 'i-lucide-gauge', description: 'Consumo real, limites e proteções', phase: 7, ready: true },
  { label: 'Configurações', to: '/configuracoes', icon: 'i-lucide-settings', description: 'Organização, segurança e kill switch', phase: 1, ready: true },
]

/** Fase em desenvolvimento atualmente. */
export const CURRENT_PHASE = 7

export function sectionFor(path: string): AppSection | undefined {
  if (path === '/') return APP_SECTIONS[0]
  return APP_SECTIONS.find(s => s.to !== '/' && (path === s.to || path.startsWith(`${s.to}/`)))
}

export function navigationItems(): NavigationMenuItem[][] {
  const [overview, ...rest] = APP_SECTIONS
  const settings = rest.pop()!
  const toItem = (s: AppSection): NavigationMenuItem => ({
    label: s.label,
    icon: s.icon,
    to: s.to,
    badge: !s.ready ? { label: `F${s.phase}`, color: 'neutral', variant: 'outline', size: 'sm' } : undefined,
  })
  return [[toItem(overview!), ...rest.map(toItem)], [toItem(settings)]]
}
