import type { ActivityLog, ApiCollection } from '@sissa/contracts'
import { REALTIME_EVENTS } from '@sissa/contracts'

/**
 * Feed de atividades da organização: carga inicial via REST + novos itens via Reverb.
 * Ao reconectar o WebSocket, recarrega do backend (eventos perdidos não são reenviados).
 */
export function useActivityFeed(limit = 20, filters?: Ref<{ event?: string, actor_type?: string }>) {
  const { $api } = useNuxtApp()
  const { user } = useAuth()
  const realtime = useRealtime()

  const { data, status, error, refresh } = useAsyncData(`activity:${limit}`, () =>
    $api<ApiCollection<ActivityLog>>('/api/activity', { query: { limit, ...(filters?.value ?? {}) } }).then(r => r.data), { server: false, default: () => [], watch: filters ? [filters] : undefined })

  const orgId = computed(() => user.value?.current_organization?.id)
  let channelName: string | null = null
  const handler = (e: { activity: ActivityLog }) => {
    if (data.value.some(a => a.id === e.activity.id)) return
    const f = filters?.value
    if (f?.event && !e.activity.event.startsWith(f.event)) return
    if (f?.actor_type && e.activity.actor.type !== f.actor_type) return
    data.value = [e.activity, ...data.value].slice(0, limit)
  }

  onMounted(() => {
    const echo = realtime.connect()
    if (!echo || !orgId.value) return
    channelName = `organization.${orgId.value}`
    echo.private(channelName).listen(`.${REALTIME_EVENTS.activityLogged}`, handler)
  })

  realtime.onReconnect(() => refresh())

  onBeforeUnmount(() => {
    if (channelName) realtime.echo?.private(channelName).stopListening(`.${REALTIME_EVENTS.activityLogged}`, handler)
  })

  return { activities: data, status, error, refresh }
}
