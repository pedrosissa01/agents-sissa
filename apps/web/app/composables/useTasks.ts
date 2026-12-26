import type { ApiCollection, Task } from '@sissa/contracts'
import { REALTIME_EVENTS } from '@sissa/contracts'

/** Lista de tarefas com filtros e atualização em tempo real (canal da organização). */
export function useTasks(filters: Ref<{ project?: string, assignee?: string, q?: string }>) {
  const { $api } = useNuxtApp()
  const { user } = useAuth()
  const realtime = useRealtime()

  const result = useAsyncData('tasks', () => $api<ApiCollection<Task>>('/api/tasks', {
    query: { project: filters.value.project || undefined, assignee: filters.value.assignee || undefined, q: filters.value.q || undefined },
  }).then(r => r.data), { server: false, default: () => [] as Task[], watch: [filters] })

  let channel: string | null = null
  const onChange = () => result.refresh()

  onMounted(() => {
    const echo = realtime.connect()
    const org = user.value?.current_organization?.id
    if (!echo || !org) return
    channel = `organization.${org}`
    for (const e of [REALTIME_EVENTS.taskCreated, REALTIME_EVENTS.taskUpdated, REALTIME_EVENTS.taskDeleted]) echo.private(channel).listen(`.${e}`, onChange)
  })
  onBeforeUnmount(() => {
    if (!channel) return
    for (const e of [REALTIME_EVENTS.taskCreated, REALTIME_EVENTS.taskUpdated, REALTIME_EVENTS.taskDeleted]) realtime.echo?.private(channel).stopListening(`.${e}`, onChange)
  })
  realtime.onReconnect(() => result.refresh())

  return result
}
