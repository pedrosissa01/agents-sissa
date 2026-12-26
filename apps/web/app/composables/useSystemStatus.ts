import type { ApiItem, SystemStatus } from '@sissa/contracts'

/** Status real dos serviços e integrações, consultado no backend. */
export function useSystemStatus() {
  const { $api } = useNuxtApp()
  return useAsyncData('system-status', () => $api<ApiItem<SystemStatus>>('/api/system/status').then(r => r.data), {
    server: false,
  })
}
