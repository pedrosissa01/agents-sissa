import type { ApiCollection, Project } from '@sissa/contracts'

export function useProjects() {
  const { $api } = useNuxtApp()
  return useAsyncData('projects', () => $api<ApiCollection<Project>>('/api/projects').then(r => r.data), {
    server: false,
    default: () => [] as Project[],
  })
}
