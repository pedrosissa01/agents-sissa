<script setup lang="ts">
import type { FormSubmitEvent } from '@nuxt/ui'
import { z } from 'zod'

definePageMeta({ layout: 'auth', public: true })
useHead({ title: 'Entrar · Sissa Agents' })

const schema = z.object({
  email: z.email('Informe um e-mail válido.'),
  password: z.string().min(1, 'Informe a senha.'),
  remember: z.boolean(),
})
type Schema = z.output<typeof schema>

const state = reactive<Schema>({ email: '', password: '', remember: true })
const loading = ref(false)
const errorMessage = ref<string | null>(null)
const { login } = useAuth()
const route = useRoute()

async function onSubmit(event: FormSubmitEvent<Schema>) {
  loading.value = true
  errorMessage.value = null
  try {
    await login(event.data.email, event.data.password, event.data.remember)
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') && !route.query.redirect.startsWith('//')
      ? route.query.redirect
      : '/'
    await navigateTo(redirect)
  }
  catch (e: unknown) {
    const data = (e as { data?: { message?: string, errors?: Record<string, string[]> } }).data
    errorMessage.value = data?.errors?.email?.[0] ?? data?.message ?? 'Não foi possível entrar. Tente novamente.'
  }
  finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="w-full max-w-sm space-y-8">
    <div class="space-y-2">
      <img
        src="/brand/sissa-studio-logo.png"
        alt="Sissa Studio"
        class="size-11 rounded-lg lg:hidden"
      >
      <h1 class="text-2xl font-semibold tracking-tight text-highlighted">
        Entrar
      </h1>
      <p class="text-sm text-muted">
        Acesso restrito a usuários autorizados.
      </p>
    </div>

    <UForm
      :schema="schema"
      :state="state"
      class="space-y-5"
      @submit="onSubmit"
    >
      <UAlert
        v-if="errorMessage"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="errorMessage"
      />
      <UFormField
        label="E-mail"
        name="email"
      >
        <UInput
          v-model="state.email"
          type="email"
          autocomplete="username"
          placeholder="voce@example.com"
          class="w-full"
          size="lg"
          autofocus
        />
      </UFormField>
      <UFormField
        label="Senha"
        name="password"
      >
        <UInput
          v-model="state.password"
          type="password"
          autocomplete="current-password"
          class="w-full"
          size="lg"
        />
      </UFormField>
      <UCheckbox
        v-model="state.remember"
        label="Manter conectado"
      />
      <UButton
        type="submit"
        block
        size="lg"
        :loading="loading"
        label="Entrar"
      />
    </UForm>
  </div>
</template>
