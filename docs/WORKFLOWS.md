# Workflows multiagentes

> Status: **implementado** (Fase 6). Etapas são guardadas em `workflows.steps` (jsonb) em vez de uma tabela `workflow_steps`: o workflow é versionado atomicamente e cada execução registra a versão usada (`commands.workflow_version`). Execuções ficam em `commands` + tarefas (`tasks.command_id`, `step_key`, `kind`, `attempts`, `max_attempts`, `timeout_minutes`).

## Modelo

`workflows` (definição versionada) → `workflow_steps` (agente, entrada esperada, dependências, condições, paralelismo, aprovação humana, retries, timeout, resultado esperado) → `workflow_executions` / `workflow_step_executions` (imutáveis, auditáveis).

Gatilhos: manual, a partir de tarefa, agendado (Scheduler) e — futuramente — webhooks.

## Limites obrigatórios

- Profundidade máxima de workflow/delegação (padrão 3).
- Número máximo de delegações por execução (padrão 10).
- Timeout por etapa e global; tentativas com backoff; idempotência por etapa.
- Kill switch verificado antes de cada etapa.
- Execuções automáticas respeitam as capacidades do modo de execução (ver CLAUDE-INTEGRATION.md). No Modo 1 (Claude Code + MCP), etapas ficam "aguardando executor" até serem reivindicadas.

## Modelos iniciais

| Workflow | Sequência |
|---|---|
| Desenvolvimento de funcionalidade | Axis → Atlas → (Back ∥ Front) → Sentinel → Titan |
| Campanha de marketing | Axis → Echo → Vektor → Atlas |
| Auditoria de aplicação | Sentinel → (Back ∥ Front) → Titan → Atlas |
| Relatório empresarial | Aurum → Axis → Atlas |

Editor por formulário primeiro; editor visual de nós depois.
