# Guia: usar a Sissa Agents no Claude Code via MCP

Você conversa com os agentes no navegador; quem gera as respostas é uma sessão do **seu** Claude Code, conectada por MCP. Sem uma sessão atendendo, as mensagens ficam na fila.

## Pré-requisitos

- Docker com Docker Compose v2
- Node.js 22+ e pnpm
- [Claude Code](https://code.claude.com/docs) instalado e logado na sua conta

## 1. Subir a aplicação (uma vez)

Na raiz do repositório:

```bash
./scripts/setup.sh
```

O script pede nome, e-mail e senha do proprietário (mínimo de 12 caracteres, com maiúsculas, minúsculas e números). Nas próximas vezes basta `docker compose up -d`. Instalação manual em [DEVELOPMENT.md](DEVELOPMENT.md).

## 2. Gerar o token

1. Abra http://localhost:8090 e entre.
2. Vá em **Servidores MCP › Conectar Claude Code**.
3. Escolha os agentes que o token pode representar e a validade.
4. Clique em **Gerar token** e copie o comando exibido. O token só aparece essa vez.

## 3. Registrar o servidor no Claude Code

Cole no terminal o comando copiado. Ele tem este formato:

```bash
claude mcp add --transport http --scope user sissa-agents http://localhost:8090/mcp \
  --header "Authorization: Bearer <TOKEN>"
```

Não salve o token em arquivos versionados.

## 4. Conferir a conexão

```bash
claude mcp list
```

`sissa-agents` deve aparecer como conectado. Dentro do Claude Code, `/mcp` mostra as ferramentas disponíveis.

## 5. Atender mensagens

1. No navegador, envie uma mensagem a um agente em **Conversas**.
2. Abra o `claude` e execute:

   ```text
   /mcp__sissa-agents__atender_mensagens
   ```

3. A resposta aparece no chat, no personagem do agente.

## Outros comandos

| Comando no Claude Code | Para que serve |
|---|---|
| `/mcp__sissa-agents__trabalhar_tarefas back` | Executar as tarefas de um agente (troque `back` pelo agente) |
| `/mcp__sissa-agents__orquestrar` | Atlas planeja os pedidos da Central de comando |
| `/mcp__sissa-agents__agir_como front` | Conversar ou trabalhar como um agente |

`trabalhar_tarefas` atua no diretório onde o Claude Code está aberto: abra-o na pasta do projeto certo.

## 6. Opcional: atendimento contínuo

Para responder sem repetir o comando a cada mensagem:

```bash
docker compose exec api php artisan sissa:claude-agents
mkdir -p ~/.claude/skills && cp -r storage/claude-skills/sissa-plantao ~/.claude/skills/
```

Em `~/.claude/settings.json`, acrescente a permissão (mantenha o que já existir no arquivo):

```json
{ "permissions": { "allow": ["mcp__sissa-agents"] } }
```

Isso libera **todas** as ferramentas do servidor, inclusive as de escrita, sem pedir confirmação.

Depois, no Claude Code:

```text
/loop 1m /sissa-plantao
```

O plantão só funciona com o Claude Code aberto, consome o limite do seu plano e expira em 30 dias.

## 7. Opcional: agentes como subagentes

O mesmo comando `sissa:claude-agents` gera um subagente por agente:

```bash
mkdir -p ~/.claude/agents && cp storage/claude-agents/*.md ~/.claude/agents/
```

Ao mudar o prompt de um agente na interface, gere e copie de novo.

## Problemas comuns

| Sintoma | O que verificar |
|---|---|
| `ECONNREFUSED` | A aplicação está parada: inicie o Docker e rode `docker compose up -d` |
| Erro 401 | Token expirado ou revogado: gere outro, rode `claude mcp remove sissa-agents` e registre de novo |
| Erro 423 | O kill switch está ativo: escritas ficam bloqueadas |
| Porta diferente de 8090 | Use a mesma porta de `APP_PORT` na URL do servidor |
| Mensagem sem resposta | Confira se há uma sessão atendendo e se o token cobre aquele agente |

Detalhes técnicos em [MCP.md](MCP.md).
