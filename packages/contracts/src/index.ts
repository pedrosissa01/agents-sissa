/**
 * Contratos compartilhados da API Sissa Agents.
 * Fonte da verdade: API Resources do Laravel (apps/api/app/Http/Resources).
 * Mantenha estes tipos sincronizados ao alterar um Resource.
 */

export type Uuid = string
export type IsoDateTime = string

export interface ApiItem<T> { data: T }
export interface ApiCollection<T> { data: T[] }

export interface ApiError {
  message: string
  errors?: Record<string, string[]>
}

// ---------- Identidade ----------

export type OrganizationRole = 'owner' | 'admin' | 'member'

export interface Organization {
  id: Uuid
  name: string
  slug: string
  role: OrganizationRole
}

export interface User {
  id: Uuid
  name: string
  email: string
  current_organization: Organization | null
  created_at: IsoDateTime
}

// ---------- Status do sistema ----------

export type HealthState = 'ok' | 'degraded' | 'down'

export interface ServiceCheck {
  key: 'database' | 'redis' | 'queue' | 'realtime' | 'storage' | 'scheduler' | 'backup'
  label: string
  status: HealthState
  detail: string | null
  latency_ms: number | null
}

/** Estados de integração. "not_configured" nunca deve ser exibido como "conectado". */
export type IntegrationState = 'connected' | 'disconnected' | 'not_configured' | 'unavailable'

export interface IntegrationStatus {
  key: 'claude_mcp' | 'agent_runner' | 'anthropic_api'
  label: string
  status: IntegrationState
  detail: string
  available_from_phase: number | null
}

export interface SystemStatus {
  status: HealthState
  checked_at: IsoDateTime
  services: ServiceCheck[]
  integrations: IntegrationStatus[]
  kill_switch: { active: boolean }
}

// ---------- Atividades ----------

export type ActorType = 'user' | 'agent' | 'system'

export interface ActivityLog {
  id: Uuid
  event: string
  description: string
  actor: { type: ActorType, id: Uuid | null, name: string | null }
  subject: { type: string, id: Uuid } | null
  properties: Record<string, unknown>
  created_at: IsoDateTime
}

// ---------- Notificações ----------

export interface AppNotification {
  id: Uuid
  type: string
  data: { title: string, body?: string, url?: string }
  read_at: IsoDateTime | null
  created_at: IsoDateTime
}

// ---------- Domínio (enums planejados — ver docs/DATABASE.md) ----------

export const AGENT_STATUSES = [
  'available', 'working', 'planning', 'waiting_agent', 'waiting_approval',
  'paused', 'offline', 'error', 'rate_limited',
] as const
export type AgentStatus = typeof AGENT_STATUSES[number]

export const TASK_STATUSES = [
  'backlog', 'pending', 'planning', 'running', 'blocked',
  'awaiting_approval', 'in_review', 'done', 'failed', 'cancelled',
] as const
export type TaskStatus = typeof TASK_STATUSES[number]

// ---------- Tempo real ----------

/** Nomes dos eventos transmitidos via Reverb (broadcastAs). */
export const REALTIME_EVENTS = {
  activityLogged: 'activity.logged',
  agentStatusUpdated: 'agent.status.updated',
  taskCreated: 'task.created',
  taskUpdated: 'task.updated',
  taskDeleted: 'task.deleted',
  workflowProgressUpdated: 'workflow.progress.updated',
  messageCreated: 'message.created',
  messageUpdated: 'message.updated',
  conversationUpdated: 'conversation.updated',
  messageDelta: 'message.delta',
  approvalRequested: 'approval.requested',
  approvalResolved: 'approval.resolved',
  runnerConnected: 'runner.connected',
  runnerDisconnected: 'runner.disconnected',
  usageLimitReached: 'usage.limit.reached',
} as const

// ---------- Agentes ----------

export interface Agent {
  id: Uuid
  slug: string
  name: string
  role_title: string
  avatar_url: string | null
  description: string
  personality: string | null
  specialties: string[]
  status: AgentStatus
  provider: string
  preferred_model: string | null
  autonomy_level: number
  is_system: boolean
  last_activity_at: IsoDateTime | null
  projects?: { id: Uuid, slug: string, name: string, color: string | null }[]
  current_version?: {
    version: number
    system_prompt: string
    instructions: string | null
    created_at: IsoDateTime
  } | null
}

// ---------- Conversas ----------

export type ConversationType = 'direct' | 'group'
export type SenderType = 'user' | 'agent' | 'system'

export interface Participant {
  type: 'user' | 'agent'
  id: Uuid
  name: string | null
  avatar_url: string | null
  role_title: string | null
  slug: string | null
  status: AgentStatus | null
  role: string
}

export interface MessageSender {
  type: SenderType
  id: Uuid | null
  name: string | null
  avatar_url: string | null
}

export interface Conversation {
  id: Uuid
  type: ConversationType
  title: string | null
  avatar_url: string | null
  participants: Participant[]
  last_message: { id: Uuid, excerpt: string, sender: MessageSender, created_at: IsoDateTime } | null
  unread_count: number
  last_message_at: IsoDateTime | null
  created_at: IsoDateTime
}

export interface ChatMessage {
  id: Uuid
  conversation_id: Uuid
  sender: MessageSender
  body: string
  reply_to: { id: Uuid, excerpt: string, sender: MessageSender } | null
  mentions: Uuid[]
  /** Entregas aos agentes (somente mensagens do usuário/agente que exigem resposta). */
  deliveries: MessageDelivery[]
  attachments: MessageAttachment[]
  edited_at: IsoDateTime | null
  created_at: IsoDateTime
}

// ---------- Projetos ----------

export type ProjectStatus = 'active' | 'paused' | 'archived'

export interface Project {
  id: Uuid
  slug: string
  key: string
  name: string
  description: string | null
  status: ProjectStatus
  color: string | null
  stack: string[]
  repositories: { url: string, branch?: string | null }[]
  instructions: string | null
  agents?: { id: Uuid, slug: string, name: string, role_title: string, avatar_url: string | null }[]
  updated_at: IsoDateTime
}

export interface AgentVersion {
  id: Uuid
  version: number
  system_prompt: string
  instructions: string | null
  created_by: string | null
  created_at: IsoDateTime
  current: boolean
}

export type DeliveryStatus = 'pending' | 'claimed' | 'replied' | 'dismissed'

export interface MessageDelivery {
  agent_id: Uuid
  agent_name: string | null
  status: DeliveryStatus
}

// ---------- MCP ----------

export interface McpToken {
  id: number
  name: string
  agent_ids: Uuid[] | null
  owner: string | null
  last_used_at: IsoDateTime | null
  expires_at: IsoDateTime | null
  created_at: IsoDateTime
  plain_text_token?: string
}

// ---------- Tarefas ----------

export type TaskPriority = 'low' | 'medium' | 'high' | 'urgent'

export interface AgentRef { id: Uuid, slug: string, name: string, avatar_url: string | null }
export interface TaskRef { id: Uuid, identifier: string, title: string, status: TaskStatus }

export interface Task {
  id: Uuid
  identifier: string
  number: number
  project: { id: Uuid, key: string, slug: string, name: string, color: string | null }
  parent?: TaskRef | null
  title: string
  description: string | null
  status: TaskStatus
  priority: TaskPriority
  assignee: AgentRef | null
  collaborators?: AgentRef[]
  acceptance_criteria: { text: string, done: boolean }[]
  progress: number
  result: string | null
  due_at: IsoDateTime | null
  started_at: IsoDateTime | null
  completed_at: IsoDateTime | null
  created_by: { type: ActorType, name: string | null }
  source_message_id: Uuid | null
  subtasks_count?: number
  subtasks_done?: number
  dependencies?: TaskRef[]
  dependents?: TaskRef[]
  subtasks?: (TaskRef & { assignee: AgentRef | null })[]
  comments?: { id: Uuid, author: { type: ActorType, name: string | null, avatar_url: string | null }, body: string, kind: 'comment' | 'progress' | 'result' | 'system', created_at: IsoDateTime }[]
  events?: { id: Uuid, actor: { type: ActorType, name: string | null }, field: string, from: unknown, to: unknown, created_at: IsoDateTime }[]
  created_at: IsoDateTime
  updated_at: IsoDateTime
}

// ---------- Aprovações e artefatos ----------

export type ApprovalStatus = 'pending' | 'approved' | 'rejected' | 'changes_requested' | 'expired' | 'consumed'

export interface Approval {
  id: Uuid
  action: string
  action_label: string
  title: string
  justification: string
  affected_resources: string[]
  risks: string[]
  payload: Record<string, unknown>
  status: ApprovalStatus
  requested_by: { type: ActorType, name: string | null, avatar_url: string | null }
  project: { id: Uuid, name: string, slug: string } | null
  task: { id: Uuid, identifier: string, title: string } | null
  expires_at: IsoDateTime
  resolved_by: string | null
  resolved_at: IsoDateTime | null
  resolution_note: string | null
  consumed_at: IsoDateTime | null
  created_at: IsoDateTime
}

export interface Artifact {
  id: Uuid
  name: string
  mime_type: string
  size: number
  created_by: { type: ActorType, name: string | null }
  task_id: Uuid | null
  conversation_id: Uuid | null
  download_url: string
  created_at: IsoDateTime
}

export interface MessageAttachment { id: Uuid, name: string, size: number, mime_type: string, download_url: string }

// ---------- Memória e conhecimento ----------

export type MemoryScope = 'agent' | 'project' | 'organization' | 'execution' | 'conversation'
export type MemoryCategory = 'preference' | 'decision' | 'requirement' | 'architecture' | 'fact' | 'note' | 'lesson'

export interface Memory {
  id: Uuid
  scope: MemoryScope
  category: MemoryCategory
  tags: string[]
  content: string
  importance: number
  agent: AgentRef | null
  project: { id: Uuid, slug: string, name: string } | null
  task: { id: Uuid, title: string } | null
  conversation_id: Uuid | null
  created_by: { type: ActorType, name: string | null }
  created_at: IsoDateTime
  updated_at: IsoDateTime
}

export interface KnowledgeDocument {
  id: Uuid
  title: string
  folder: string
  kind: 'markdown' | 'text' | 'pdf'
  tags: string[]
  project: { id: Uuid, slug: string, name: string, color: string | null } | null
  version: number
  excerpt: string
  content?: string
  artifact_url: string | null
  created_by: string | null
  updated_by: string | null
  created_at: IsoDateTime
  updated_at: IsoDateTime
}

export interface KnowledgeVersion {
  version: number
  title: string
  content: string
  summary: string | null
  created_by_type: ActorType
  created_at: IsoDateTime
  current: boolean
}

// ---------- Orquestração ----------

export type CommandStatus = 'awaiting_plan' | 'running' | 'awaiting_report' | 'completed' | 'failed' | 'cancelled'

export interface CommandStep {
  id: Uuid
  identifier: string
  key: string | null
  kind: 'work' | 'checkpoint'
  title: string
  description: string | null
  status: TaskStatus
  progress: number
  assignee: AgentRef | null
  depends_on: string[]
  result: string | null
  attempts: number
  max_attempts: number
  started_at: IsoDateTime | null
  completed_at: IsoDateTime | null
}

export interface Command {
  id: Uuid
  title: string
  request: string
  status: CommandStatus
  project: { id: Uuid, slug: string, name: string, color: string | null, key: string }
  workflow: { id: Uuid, name: string, version: number | null } | null
  requested_by: string | null
  max_parallel: number
  plan_summary: string | null
  report: string | null
  progress: { done: number, total: number }
  agents: AgentRef[]
  steps?: CommandStep[]
  updates?: { id: Uuid, author: string | null, author_type: ActorType, body: string, created_at: IsoDateTime }[]
  approvals?: { id: Uuid, title: string, status: ApprovalStatus, created_at: IsoDateTime }[]
  artifacts?: { id: Uuid, name: string, size: number, task_id: Uuid | null, download_url: string }[]
  planned_at: IsoDateTime | null
  completed_at: IsoDateTime | null
  created_at: IsoDateTime
  updated_at: IsoDateTime
}

export interface WorkflowStep {
  key: string
  title: string
  agent?: string | null
  instructions?: string | null
  depends_on?: string[]
  requires_approval?: boolean
  expected_output?: string | null
  timeout_minutes?: number | null
  max_attempts?: number | null
}

export interface Workflow {
  id: Uuid
  name: string
  description: string | null
  steps: WorkflowStep[]
  max_parallel: number
  version: number
  is_system: boolean
  updated_at: IsoDateTime
}
