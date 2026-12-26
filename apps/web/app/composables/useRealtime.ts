import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import type { ChannelAuthorizationCallback } from 'pusher-js'

type ChannelAuthorizationData = Parameters<ChannelAuthorizationCallback>[1] & object

export type RealtimeState = 'idle' | 'connecting' | 'connected' | 'unavailable' | 'failed' | 'disconnected'

let echo: Echo<'reverb'> | null = null

/**
 * Conexão única com o Laravel Reverb. Reconexão automática é feita pelo pusher-js;
 * o estado é exposto para indicadores na interface. Após reconectar, os consumidores
 * devem recarregar seus dados (ver onReconnect) — eventos perdidos não são reenviados.
 */
export function useRealtime() {
  const state = useState<RealtimeState>('realtime:state', () => 'idle')
  const reconnectTick = useState<number>('realtime:reconnect', () => 0)
  const config = useRuntimeConfig().public
  const { $api } = useNuxtApp()

  function connect(): Echo<'reverb'> | null {
    if (echo) return echo
    if (!config.reverbKey) {
      state.value = 'unavailable'
      return null
    }
    const scheme = config.reverbScheme || location.protocol.replace(':', '')
    const port = Number(config.reverbPort || location.port || (scheme === 'https' ? 443 : 80))

    ;(window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher
    echo = new Echo({
      broadcaster: 'reverb',
      key: config.reverbKey,
      wsHost: config.reverbHost || location.hostname,
      wsPort: port,
      wssPort: port,
      forceTLS: scheme === 'https',
      enabledTransports: ['ws', 'wss'],
      authorizer: (channel: { name: string }) => ({
        authorize: (socketId: string, callback: ChannelAuthorizationCallback) => {
          $api<ChannelAuthorizationData>('/api/broadcasting/auth', { method: 'POST', body: { socket_id: socketId, channel_name: channel.name } })
            .then(data => callback(null, data))
            .catch(error => callback(error as Error, null))
        },
      }),
    })

    state.value = 'connecting'
    let wasConnected = false
    echo.connector.pusher.connection.bind('state_change', ({ current }: { current: string }) => {
      if (current === 'connected') {
        if (wasConnected) reconnectTick.value++
        wasConnected = true
        state.value = 'connected'
      }
      else if (current === 'connecting') state.value = 'connecting'
      else if (current === 'unavailable') state.value = 'unavailable'
      else if (current === 'failed') state.value = 'failed'
      else if (current === 'disconnected') state.value = 'disconnected'
    })
    return echo
  }

  function disconnect() {
    echo?.disconnect()
    echo = null
    state.value = 'idle'
  }

  /** Executa o callback sempre que a conexão for restabelecida (recuperação de estado). */
  function onReconnect(cb: () => void) {
    watch(reconnectTick, () => cb())
  }

  return {
    state,
    connect,
    disconnect,
    onReconnect,
    get echo() {
      return echo
    },
  }
}
