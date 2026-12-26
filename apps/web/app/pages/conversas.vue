<script setup lang="ts">
// Layout de duas colunas (estilo WhatsApp). Em telas pequenas mostra lista OU chat.
definePageMeta({ fullBleed: true })
useHead({ title: 'Conversas · Sissa Agents' })
const route = useRoute()
const inChat = computed(() => typeof route.params.id === 'string')
</script>

<template>
  <div class="flex h-full min-h-0">
    <ChatConversationList
      class="w-full md:w-[22rem] lg:w-[24rem] shrink-0"
      :class="inChat ? 'hidden md:flex' : 'flex'"
    />
    <div
      class="min-w-0 flex-1 min-h-0"
      :class="inChat ? 'flex' : 'hidden md:flex'"
    >
      <NuxtPage />
    </div>
  </div>
</template>
