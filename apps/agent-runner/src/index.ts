import { setTimeout as sleep } from 'node:timers/promises'
import { localModel, sissaClient } from './clients.js'
import { loadConfig } from './config.js'
import { isFatal, runRound } from './worker.js'

const log = (line: string) => console.log(`${new Date().toLocaleTimeString('pt-BR')} ${line}`)

async function main() {
  const config = loadConfig(process.env)
  const sissa = sissaClient(config)
  const model = localModel(config)
  log(`IA local: ${config.model} em ${config.aiUrl}. Ctrl+C para parar.`)

  for (;;) {
    try {
      if (await runRound(sissa, model, log) === 'model_unavailable') {
        log(`Modelo "${config.model}" indisponível em ${config.aiUrl}. Nova tentativa em 30 s.`)
        await sleep(30_000)
      }
    }
    catch (e) {
      if (isFatal(e)) throw new Error('Token recusado pela Sissa Agents (inválido, expirado, revogado ou sem permissão).')
      log(`Erro: ${e instanceof Error ? e.message : String(e)}. Nova tentativa em 30 s.`)
      await sleep(30_000)
    }
  }
}

main().catch((e: unknown) => {
  console.error(e instanceof Error ? e.message : String(e))
  process.exit(1)
})
