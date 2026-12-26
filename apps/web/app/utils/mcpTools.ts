/**
 * Catálogo das ferramentas expostas pelo servidor MCP (apps/mcp-server/src/server.ts).
 * Mantenha sincronizado ao adicionar/remover ferramentas.
 */
export interface McpToolInfo {
  name: string
  title: string
  description: string
  group: 'Identidade' | 'Mensagens' | 'Projetos' | 'Tarefas' | 'Aprovações' | 'Artefatos' | 'Memória' | 'Conhecimento' | 'Orquestração' | 'Operacional'
  write: boolean
}

export const MCP_TOOLS: McpToolInfo[] = [
  { name: 'whoami', title: 'Identidade do token', description: 'Usuário, organização e agentes que o token representa.', group: 'Identidade', write: false },
  { name: 'list_agents', title: 'Listar agentes', description: 'Agentes do escopo do token com status e especialidades.', group: 'Identidade', write: false },
  { name: 'get_agent_context', title: 'Contexto do agente', description: 'Perfil, system prompt vigente e projetos do agente.', group: 'Identidade', write: false },
  { name: 'update_agent_status', title: 'Atualizar status', description: 'Atualiza o status operacional exibido na interface.', group: 'Identidade', write: true },
  { name: 'list_pending_messages', title: 'Mensagens pendentes', description: 'Fila de mensagens aguardando resposta dos agentes.', group: 'Mensagens', write: false },
  { name: 'wait_for_messages', title: 'Aguardar mensagens', description: 'Long-poll (até ~40s): retorna assim que chega mensagem. Base do plantão.', group: 'Mensagens', write: false },
  { name: 'claim_message', title: 'Assumir mensagem', description: 'Marca como em atendimento ("digitando…").', group: 'Mensagens', write: true },
  { name: 'reply_to_message', title: 'Responder como agente', description: 'Publica a resposta; menções encaminham a outros agentes.', group: 'Mensagens', write: true },
  { name: 'dismiss_message', title: 'Dispensar mensagem', description: 'Retira da fila sem responder, com motivo.', group: 'Mensagens', write: true },
  { name: 'get_conversation_history', title: 'Histórico da conversa', description: 'Mensagens recentes de uma conversa do agente.', group: 'Mensagens', write: false },
  { name: 'send_agent_message', title: 'Mensagem proativa', description: 'Agente envia mensagem em conversa da qual participa.', group: 'Mensagens', write: true },
  { name: 'list_projects', title: 'Listar projetos', description: 'Projetos vinculados aos agentes do escopo.', group: 'Projetos', write: false },
  { name: 'get_project_context', title: 'Contexto do projeto', description: 'Instruções, stack e repositórios (exige vínculo do agente).', group: 'Projetos', write: false },
  { name: 'list_tasks', title: 'Listar tarefas', description: 'Tarefas abertas dos projetos do agente, por prioridade.', group: 'Tarefas', write: false },
  { name: 'get_task', title: 'Detalhes da tarefa', description: 'Descrição, critérios, subtarefas, dependências e comentários.', group: 'Tarefas', write: false },
  { name: 'create_task', title: 'Criar tarefa', description: 'Cria tarefa em projeto vinculado (limite por hora).', group: 'Tarefas', write: true },
  { name: 'create_subtask', title: 'Criar subtarefa', description: 'Subtarefa no mesmo projeto (máx. 3 níveis).', group: 'Tarefas', write: true },
  { name: 'claim_task', title: 'Assumir tarefa', description: 'Atribui ao agente e inicia (respeita dependências).', group: 'Tarefas', write: true },
  { name: 'update_task_status', title: 'Atualizar status', description: 'planning, running, blocked, in_review, failed.', group: 'Tarefas', write: true },
  { name: 'add_task_comment', title: 'Comentar tarefa', description: 'Comentário no histórico da tarefa.', group: 'Tarefas', write: true },
  { name: 'report_task_progress', title: 'Reportar progresso', description: 'Progresso 0–100% com resumo.', group: 'Tarefas', write: true },
  { name: 'complete_task', title: 'Entregar tarefa', description: 'Envia o resultado para revisão humana.', group: 'Tarefas', write: true },
  { name: 'fail_task', title: 'Marcar falha', description: 'Registra que não foi possível concluir.', group: 'Tarefas', write: true },
  { name: 'request_approval', title: 'Solicitar aprovação', description: 'Obrigatório antes de operações sensíveis.', group: 'Aprovações', write: true },
  { name: 'get_approval_status', title: 'Status da aprovação', description: 'Decisão e nota do humano.', group: 'Aprovações', write: false },
  { name: 'confirm_approved_action', title: 'Confirmar operação aprovada', description: 'Valida o payload exato e consome a aprovação (uso único).', group: 'Aprovações', write: true },
  { name: 'upload_artifact', title: 'Enviar artefato', description: 'Salva arquivo de texto vinculado a tarefa ou conversa.', group: 'Artefatos', write: true },
  { name: 'get_artifact', title: 'Ler artefato', description: 'Conteúdo textual de artefatos e anexos (até 200 KB).', group: 'Artefatos', write: false },
  { name: 'search_memory', title: 'Buscar memórias', description: 'Busca textual nas memórias visíveis ao agente.', group: 'Memória', write: false },
  { name: 'get_agent_memory', title: 'Memória do agente', description: 'Preferências e lições do próprio agente.', group: 'Memória', write: false },
  { name: 'save_agent_memory', title: 'Salvar memória do agente', description: 'Registra algo para lembrar depois.', group: 'Memória', write: true },
  { name: 'get_project_memory', title: 'Memória do projeto', description: 'Decisões e requisitos do projeto.', group: 'Memória', write: false },
  { name: 'save_project_memory', title: 'Salvar memória do projeto', description: 'Registra decisão/requisito de projeto vinculado.', group: 'Memória', write: true },
  { name: 'search_knowledge', title: 'Buscar documentos', description: 'Base de conhecimento da organização e projetos.', group: 'Conhecimento', write: false },
  { name: 'get_document', title: 'Ler documento', description: 'Conteúdo marcado como não confiável.', group: 'Conhecimento', write: false },
  { name: 'create_document', title: 'Criar documento', description: 'Documento em projeto vinculado.', group: 'Conhecimento', write: true },
  { name: 'update_document', title: 'Atualizar documento', description: 'Nova versão de documento de projeto.', group: 'Conhecimento', write: true },
  { name: 'list_pending_commands', title: 'Comandos pendentes', description: 'Pedidos aguardando plano ou relatório.', group: 'Orquestração', write: false },
  { name: 'get_command', title: 'Detalhes do comando', description: 'Pedido, agentes do projeto, etapas e atualizações.', group: 'Orquestração', write: false },
  { name: 'create_plan', title: 'Criar plano', description: 'Etapas viram tarefas com dependências (autonomia 3).', group: 'Orquestração', write: true },
  { name: 'report_workflow_progress', title: 'Reportar progresso', description: 'Atualização na linha do tempo do comando.', group: 'Orquestração', write: true },
  { name: 'complete_command', title: 'Consolidar relatório', description: 'Relatório final após todas as etapas.', group: 'Orquestração', write: true },
  { name: 'get_workflow', title: 'Ler workflow', description: 'Estrutura de um workflow reutilizável.', group: 'Orquestração', write: false },
  { name: 'register_activity', title: 'Registrar atividade', description: 'Nota na trilha de auditoria em tempo real.', group: 'Operacional', write: true },
]

export const MCP_PROMPTS = [
  { name: 'atender_mensagens', description: 'Processa a fila respondendo no personagem de cada agente.' },
  { name: 'plantao', description: 'Atendimento contínuo: use com /loop no Claude Code.' },
  { name: 'trabalhar_tarefas', description: 'Executa as tarefas abertas de um agente e entrega para revisão.' },
  { name: 'orquestrar', description: 'Atlas planeja pedidos e consolida os concluídos.' },
  { name: 'agir_como', description: 'Carrega o contexto de um agente para trabalhar como ele.' },
]
