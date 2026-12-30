# IA local

Alternativa opcional ao Claude Code: um modelo rodando na sua máquina responde as conversas dos agentes.

```text
chat → fila de mensagens → apps/agent-runner → seu servidor de modelo (Ollama, LM Studio…)
```

O executor usa a mesma API do servidor MCP, com um token seu. Escopo por agente, isolamento entre
organizações, kill switch e trilha de atividades continuam valendo.

## O que faz e o que não faz

| Faz | Não faz |
|---|---|
| Responde mensagens diretas e de grupo, no personagem do agente | Usar ferramentas ou consultar memória, projetos e anexos |
| Encaminha para outro agente se a resposta mencionar `@Nome` | Criar ou executar tarefas, pedir aprovações |
| | Planejar comandos do Atlas |

Para essas funções, use o [Claude Code](GUIA-MCP.md). Modelos pequenos seguem as instruções pior que
os grandes: revise as respostas.

## Como ligar

1. Instale um servidor de modelos e baixe um modelo. Com [Ollama](https://ollama.com):

   ```bash
   ollama pull qwen2.5:7b
   ```

   O modelo é só um exemplo; escolha um que caiba na memória da sua máquina.

2. Na interface, em **Servidores MCP › Conectar Claude Code**, gere um token. Escolha os agentes que a
   IA local vai atender.

3. Configure e ligue, na raiz do repositório:

   ```bash
   cp apps/agent-runner/.env.example apps/agent-runner/.env
   # preencha SISSA_TOKEN e LOCAL_AI_MODEL
   pnpm --filter @sissa/local-ai start
   ```

Pare com `Ctrl+C`.

| Servidor | `LOCAL_AI_URL` |
|---|---|
| Ollama | `http://localhost:11434/v1` |
| LM Studio | `http://localhost:1234/v1` |
| llama.cpp (`llama-server`) | `http://localhost:8080/v1` |

No WSL2, se o servidor de modelos roda no Windows e `localhost` não responder, use o IP do host e
libere o acesso no servidor.

## Privacidade e custo

Por padrão só são aceitos endereços da própria máquina ou da rede local. `LOCAL_AI_ALLOW_REMOTE=true`
permite um servidor externo: **as conversas passam a ser enviadas para ele**, possivelmente com cobrança.

## Usando junto com o Claude Code

Os dois podem atender ao mesmo tempo; cada mensagem é assumida por um só. Para dividir, gere tokens
com agentes diferentes. Use um token separado para a IA local, para o status aparecer corretamente.

## Problemas comuns

| Sintoma | O que verificar |
|---|---|
| "Modelo indisponível" | Servidor ligado e `LOCAL_AI_MODEL` igual ao nome instalado (`ollama list`) |
| "Token recusado" | Token expirado ou revogado: gere outro |
| Erro 423 | Kill switch ativo |
| Mensagem presa em *digitando…* | A geração falhou; volta para a fila em 15 minutos. Se for lentidão, aumente `LOCAL_AI_TIMEOUT_S` |
