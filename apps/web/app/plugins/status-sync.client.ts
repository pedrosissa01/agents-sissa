import type { ActivityLog } from '@sissa/contracts'
import { REALTIME_EVENTS } from '@sissa/contracts'

/**
 * Mantém o status do sistema atualizado em todas as sessões abertas:
 * - recarrega quando um evento de kill switch chega em tempo real;
 * - recarrega ao reconectar o WebSocket;
 * - consulta periodicamente (60 s) como garantia.
 */
export default defineNuxtPlugin((nuxtApp) => {
  const { user } = useAuth()
  const realtime = useRealtime()
  let subscribed: string | null = null

  const refresh = () => Promise.all([
    refreshNuxtData('system-status'),
    refreshNuxtData('kill-switch'),
  ])

  const onActivity = (e: { activity: ActivityLog }) => {
    if (e.activity.event.startsWith('kill_switch.') || e.activity.event.startsWith('mcp_token.')) refresh()
  }
  // Status dos agentes muda com a presença real do Claude Code (MCP).
  const onAgentStatus = () => {
    refreshNuxtData(['agents', 'conversations', 'system-status'])
  }

  nuxtApp.hook('app:mounted', () => {
    watch(() => user.value?.current_organization?.id, (orgId) => {
      const echo = orgId ? realtime.connect() : null
      if (subscribed && subscribed !== `organization.${orgId}`) {
        realtime.echo?.private(subscribed).stopListening(`.${REALTIME_EVENTS.activityLogged}`, onActivity)
        realtime.echo?.private(subscribed).stopListening(`.${REALTIME_EVENTS.agentStatusUpdated}`, onAgentStatus)
        subscribed = null
      }
      if (echo && orgId && !subscribed) {
        subscribed = `organization.${orgId}`
        echo.private(subscribed).listen(`.${REALTIME_EVENTS.activityLogged}`, onActivity)
        echo.private(subscribed).listen(`.${REALTIME_EVENTS.agentStatusUpdated}`, onAgentStatus)
      }
    }, { immediate: true })

    realtime.onReconnect(() => refresh())
    setInterval(() => {
      if (user.value) refreshNuxtData('system-status')
    }, 60_000)
  })
})
