<script setup lang="ts">
import { pt_br } from '@nuxt/ui/locale'
</script>

<template>
  <UApp
    :locale="pt_br"
    :toaster="{ position: 'bottom-right' }"
  >
    <NuxtLoadingIndicator
      color="var(--color-brand-terracota)"
      :height="2"
    />
    <NuxtLayout>
      <NuxtPage />
    </NuxtLayout>
  </UApp>
</template>
