<script setup lang="ts">
import type { ApiCollection, ApiItem, KnowledgeDocument, KnowledgeVersion } from '@sissa/contracts'
import { refDebounced } from '@vueuse/core'

useHead({ title: 'Base de conhecimento · Sissa Agents' })
const route = useRoute()
const router = useRouter()
const { $api } = useNuxtApp()
const toast = useToast()
const canManage = useCanManage()
const { data: projects } = useProjects()

const tab = ref<'docs' | 'memories'>(route.query.aba === 'memorias' ? 'memories' : 'docs')
watch(tab, v => router.replace({ query: { ...route.query, aba: v === 'memories' ? 'memorias' : undefined } }))

// ---------------- Lista ----------------
const ALL = '__all'
const scope = ref<string>(ALL) // __all | org | <project slug>
const q = ref('')
const search = refDebounced(q, 300)
const { data: docs, status, refresh } = useAsyncData('knowledge', () =>
  $api<ApiCollection<KnowledgeDocument>>('/api/knowledge', { query: { project: scope.value === ALL ? undefined : scope.value, q: search.value || undefined } })
    .then(r => r.data), { server: false, default: () => [] as KnowledgeDocument[], watch: [scope, search] })

const grouped = computed(() => {
  const map = new Map<string, KnowledgeDocument[]>()
  for (const d of docs.value) {
    const key = d.folder || 'Sem pasta'
    map.set(key, [...(map.get(key) ?? []), d])
  }
  return [...map.entries()]
})

// ---------------- Documento aberto ----------------
const selectedId = computed(() => typeof route.query.doc === 'string' ? route.query.doc : null)
const doc = ref<KnowledgeDocument | null>(null)
const loadingDoc = ref(false)
async function loadDoc() {
  if (!selectedId.value) {
    doc.value = null
    return
  }
  loadingDoc.value = true
  try {
    doc.value = (await $api<ApiItem<KnowledgeDocument>>(`/api/knowledge/${selectedId.value}`)).data
  }
  catch {
    doc.value = null
  }
  finally {
    loadingDoc.value = false
  }
}
watch(selectedId, loadDoc, { immediate: true })
function select(id: string | null) {
  editing.value = false
  router.replace({ query: { ...route.query, doc: id ?? undefined } })
}

// ---------------- Edição ----------------
const editing = ref(false)
const preview = ref(false)
const form = reactive({ title: '', folder: '', content: '', tags: [] as string[], project_id: '' as string, summary: '' })
const isNew = ref(false)
const saving = ref(false)

function startNew() {
  isNew.value = true
  editing.value = true
  preview.value = false
  doc.value = null
  Object.assign(form, { title: '', folder: '', content: '', tags: [], project_id: scope.value !== ALL && scope.value !== 'org' ? projects.value.find(p => p.slug === scope.value)?.id ?? '' : '', summary: '' })
}
function startEdit() {
  if (!doc.value) return
  isNew.value = false
  editing.value = true
  preview.value = false
  Object.assign(form, { title: doc.value.title, folder: doc.value.folder, content: doc.value.content ?? '', tags: [...doc.value.tags], project_id: doc.value.project?.id ?? '', summary: '' })
}
async function save() {
  saving.value = true
  try {
    const body = { title: form.title, folder: form.folder, content: form.content, tags: form.tags, project_id: form.project_id || null }
    const res = isNew.value
      ? await $api<ApiItem<KnowledgeDocument>>('/api/knowledge', { method: 'POST', body })
      : await $api<ApiItem<KnowledgeDocument>>(`/api/knowledge/${doc.value!.id}`, { method: 'PATCH', body: { ...body, summary: form.summary || null } })
    editing.value = false
    doc.value = res.data
    await refresh()
    select(res.data.id)
    toast.add({ title: isNew.value ? 'Documento criado' : `Versão ${res.data.version} salva`, color: 'success' })
  }
  catch (e) {
    toast.add({ title: apiErrorMessage(e), color: 'error' })
  }
  finally {
    saving.value = false
  }
}

async function remove() {
  if (!doc.value || !confirm(`Excluir "${doc.value.title}"?`)) return
  await $api(`/api/knowledge/${doc.value.id}`, { method: 'DELETE' })
  select(null)
  await refresh()
}

// ---------------- Versões ----------------
const versionsOpen = ref(false)
const versions = ref<KnowledgeVersion[]>([])
async function openVersions() {
  if (!doc.value) return
  versions.value = (await $api<{ data: KnowledgeVersion[] }>(`/api/knowledge/${doc.value.id}/versions`)).data
  versionsOpen.value = true
}
async function restore(v: KnowledgeVersion) {
  if (!doc.value) return
  doc.value = (await $api<ApiItem<KnowledgeDocument>>(`/api/knowledge/${doc.value.id}/versions/${v.version}/restore`, { method: 'POST' })).data
  versionsOpen.value = false
  toast.add({ title: `v${v.version} restaurada como v${doc.value.version}`, color: 'success' })
  await refresh()
}

// ---------------- Importação ----------------
const fileInput = ref<HTMLInputElement | null>(null)
const importing = ref(false)
async function importFile(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (!file) return
  importing.value = true
  const body = new FormData()
  body.append('file', file)
  const project = projects.value.find(p => p.slug === scope.value)
  if (project) body.append('project_id', project.id)
  try {
    const res = await $api<ApiItem<KnowledgeDocument>>('/api/knowledge/import', { method: 'POST', body })
    await refresh()
    select(res.data.id)
    toast.add({ title: `"${res.data.title}" importado`, color: 'success' })
  }
  catch (err) {
    toast.add({ title: apiErrorMessage(err), color: 'error' })
  }
  finally {
    importing.value = false
    if (fileInput.value) fileInput.value.value = ''
  }
}

const scopeItems = computed(() => [
  { label: 'Tudo', value: ALL },
  { label: 'Organização', value: 'org', icon: 'i-lucide-building-2' },
  ...projects.value.map(p => ({ label: p.name, value: p.slug, icon: 'i-lucide-folder' })),
])
</script>

<template>
  <div class="flex h-full min-h-0 flex-col gap-4">
    <header class="flex flex-wrap items-center gap-3">
      <h1 class="text-xl font-semibold tracking-tight text-highlighted">
        Base de conhecimento
      </h1>
      <UTabs
        v-model="tab"
        :items="[{ label: 'Documentos', value: 'docs', icon: 'i-lucide-file-text' }, { label: 'Memórias', value: 'memories', icon: 'i-lucide-brain' }]"
        :content="false"
        size="sm"
      />
      <p class="ml-auto hidden text-xs text-dimmed lg:block">
        Busca textual em português · busca semântica desativada (sem provedor de embeddings configurado)
      </p>
    </header>

    <KnowledgeMemories
      v-if="tab === 'memories'"
      class="mx-auto w-full max-w-4xl"
    />

    <div
      v-else
      class="grid min-h-0 flex-1 gap-4 lg:grid-cols-[20rem_1fr]"
    >
      <!-- Lista -->
      <aside
        class="flex min-h-0 flex-col gap-2 rounded-xl bg-default p-3 ring-1 ring-default"
        :class="selectedId || editing ? 'hidden lg:flex' : 'flex'"
      >
        <div class="flex gap-2">
          <USelect
            v-model="scope"
            :items="scopeItems"
            size="sm"
            class="flex-1"
          />
          <UTooltip text="Importar .md, .txt ou .pdf">
            <UButton
              icon="i-lucide-upload"
              size="sm"
              color="neutral"
              variant="outline"
              square
              :loading="importing"
              aria-label="Importar arquivo"
              @click="fileInput?.click()"
            />
          </UTooltip>
          <input
            ref="fileInput"
            type="file"
            accept=".md,.markdown,.txt,.pdf"
            class="hidden"
            @change="importFile"
          >
          <UButton
            icon="i-lucide-plus"
            size="sm"
            square
            aria-label="Novo documento"
            @click="startNew"
          />
        </div>
        <UInput
          v-model="q"
          icon="i-lucide-search"
          placeholder="Buscar documentos"
          size="sm"
        />
        <div class="min-h-0 flex-1 overflow-y-auto">
          <div
            v-if="status === 'pending' && !docs.length"
            class="space-y-2 pt-2"
          >
            <USkeleton
              v-for="i in 5"
              :key="i"
              class="h-10 w-full"
            />
          </div>
          <UEmpty
            v-else-if="!docs.length"
            icon="i-lucide-library"
            title="Nenhum documento"
            description="Crie ou importe documentos, regras de negócio, ADRs e manuais."
            variant="naked"
            class="py-10"
          />
          <div
            v-for="[folder, items] in grouped"
            v-else
            :key="folder"
            class="mb-2"
          >
            <p class="flex items-center gap-1.5 px-1 py-1 text-xs font-medium text-muted">
              <UIcon
                name="i-lucide-folder"
                class="size-3.5"
              />{{ folder }}
            </p>
            <button
              v-for="d in items"
              :key="d.id"
              type="button"
              class="flex w-full flex-col rounded-md px-2 py-1.5 text-left transition-colors hover:bg-elevated"
              :class="selectedId === d.id ? 'bg-elevated' : ''"
              @click="select(d.id)"
            >
              <span class="flex items-center gap-1.5 text-sm text-highlighted">
                <UIcon
                  :name="d.kind === 'pdf' ? 'i-lucide-file-type' : 'i-lucide-file-text'"
                  class="size-3.5 shrink-0 text-muted"
                />
                <span class="truncate">{{ d.title }}</span>
              </span>
              <span class="truncate pl-5 text-xs text-dimmed">{{ d.project?.name ?? 'Organização' }} · v{{ d.version }} · {{ timeAgo(d.updated_at) }}</span>
            </button>
          </div>
        </div>
      </aside>

      <!-- Documento -->
      <section
        class="min-h-0 overflow-y-auto rounded-xl bg-default ring-1 ring-default"
        :class="selectedId || editing ? 'block' : 'hidden lg:block'"
      >
        <form
          v-if="editing"
          class="flex h-full flex-col gap-3 p-5"
          @submit.prevent="save"
        >
          <div class="flex items-center gap-2">
            <UButton
              icon="i-lucide-arrow-left"
              color="neutral"
              variant="ghost"
              square
              aria-label="Cancelar edição"
              @click="editing = false; isNew && select(null)"
            />
            <UInput
              v-model="form.title"
              placeholder="Título"
              class="flex-1"
              size="lg"
              :maxlength="200"
              autofocus
            />
          </div>
          <div class="grid gap-2 sm:grid-cols-3">
            <USelect
              :items="[{ label: 'Organização', value: '__org' }, ...projects.map(p => ({ label: p.name, value: p.id }))]"
              :model-value="form.project_id || '__org'"
              size="sm"
              @update:model-value="form.project_id = $event === '__org' ? '' : String($event)"
            />
            <UInput
              v-model="form.folder"
              placeholder="Pasta (ex.: Arquitetura/ADRs)"
              size="sm"
            />
            <UInputTags
              v-model="form.tags"
              placeholder="Tags"
              size="sm"
            />
          </div>
          <div class="flex items-center gap-2">
            <UFieldGroup size="xs">
              <UButton
                :variant="preview ? 'ghost' : 'soft'"
                color="neutral"
                label="Editar"
                @click="preview = false"
              />
              <UButton
                :variant="preview ? 'soft' : 'ghost'"
                color="neutral"
                label="Visualizar"
                @click="preview = true"
              />
            </UFieldGroup>
            <UInput
              v-if="!isNew"
              v-model="form.summary"
              placeholder="Resumo da alteração (opcional)"
              size="xs"
              class="flex-1"
              :maxlength="300"
            />
          </div>
          <UTextarea
            v-if="!preview"
            v-model="form.content"
            class="flex-1 font-mono text-xs"
            :rows="20"
            placeholder="Markdown…"
          />
          <div
            v-else
            class="flex-1 rounded-md bg-elevated/40 p-4 ring-1 ring-default"
          >
            <ChatMarkdown :source="form.content || '_Sem conteúdo_'" />
          </div>
          <div class="flex justify-end gap-2">
            <UButton
              color="neutral"
              variant="ghost"
              label="Cancelar"
              @click="editing = false; isNew && select(null)"
            />
            <UButton
              type="submit"
              :label="isNew ? 'Criar documento' : 'Salvar nova versão'"
              :loading="saving"
              :disabled="!form.title.trim() || !form.content.trim()"
            />
          </div>
        </form>

        <div
          v-else-if="loadingDoc && !doc"
          class="space-y-3 p-6"
        >
          <USkeleton class="h-7 w-1/2" /><USkeleton class="h-48 w-full" />
        </div>

        <article
          v-else-if="doc"
          class="p-6"
        >
          <div class="mb-4 flex flex-wrap items-start gap-3">
            <UButton
              icon="i-lucide-arrow-left"
              color="neutral"
              variant="ghost"
              square
              class="lg:hidden"
              aria-label="Voltar"
              @click="select(null)"
            />
            <div class="min-w-0 flex-1">
              <p class="text-xs text-muted">
                {{ doc.project?.name ?? 'Organização' }}<template v-if="doc.folder">
                  · {{ doc.folder }}
                </template>
              </p>
              <h2 class="text-2xl font-semibold tracking-tight text-highlighted">
                {{ doc.title }}
              </h2>
              <p class="mt-1 text-xs text-dimmed">
                v{{ doc.version }} · atualizado por {{ doc.updated_by }} {{ timeAgo(doc.updated_at) }}
              </p>
            </div>
            <div class="flex gap-1">
              <UButton
                icon="i-lucide-history"
                size="sm"
                color="neutral"
                variant="ghost"
                label="Versões"
                @click="openVersions"
              />
              <a
                v-if="doc.artifact_url"
                :href="doc.artifact_url"
                download
                class="inline-flex h-7 items-center gap-1.5 rounded-md px-2.5 text-xs font-medium text-default hover:bg-elevated"
              ><UIcon
                name="i-lucide-download"
                class="size-4"
              />Original</a>
              <UButton
                icon="i-lucide-pencil"
                size="sm"
                variant="soft"
                label="Editar"
                @click="startEdit"
              />
              <UButton
                v-if="canManage"
                icon="i-lucide-trash-2"
                size="sm"
                color="error"
                variant="ghost"
                square
                aria-label="Excluir documento"
                @click="remove"
              />
            </div>
          </div>
          <div
            v-if="doc.tags.length"
            class="mb-4 flex flex-wrap gap-1"
          >
            <UBadge
              v-for="t in doc.tags"
              :key="t"
              :label="`#${t}`"
              variant="subtle"
              size="sm"
            />
          </div>
          <ChatMarkdown
            v-if="doc.kind !== 'pdf'"
            :source="doc.content ?? ''"
            class="max-w-3xl"
          />
          <pre
            v-else
            class="max-w-3xl whitespace-pre-wrap font-sans text-sm text-default"
          >{{ doc.content }}</pre>
        </article>

        <UEmpty
          v-else
          icon="i-lucide-book-open"
          title="Selecione um documento"
          description="Ou crie um novo. Agentes vinculados ao projeto consultam estes documentos via MCP."
          variant="naked"
          class="py-24"
        />
      </section>
    </div>

    <USlideover
      v-model:open="versionsOpen"
      title="Histórico de versões"
    >
      <template #body>
        <ul class="space-y-3">
          <li
            v-for="v in versions"
            :key="v.version"
            class="rounded-lg p-3 ring-1 ring-default"
          >
            <div class="flex items-center gap-2">
              <UBadge
                :label="`v${v.version}`"
                :variant="v.current ? 'solid' : 'subtle'"
              />
              <span class="text-xs text-muted">{{ v.created_by_type === 'agent' ? 'Agente' : 'Usuário' }} · {{ dateTime(v.created_at) }}</span>
              <UButton
                v-if="!v.current"
                class="ml-auto"
                size="xs"
                variant="outline"
                color="neutral"
                icon="i-lucide-rotate-ccw"
                label="Restaurar"
                @click="restore(v)"
              />
            </div>
            <p
              v-if="v.summary"
              class="mt-1 text-sm text-default"
            >
              {{ v.summary }}
            </p>
            <p class="mt-1 line-clamp-3 text-xs text-muted">
              {{ v.content }}
            </p>
          </li>
        </ul>
      </template>
    </USlideover>
  </div>
</template>
