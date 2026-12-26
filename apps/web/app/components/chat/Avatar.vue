<script setup lang="ts">
import type { Conversation } from '@sissa/contracts'

const props = withDefaults(defineProps<{ conversation: Conversation, size?: 'sm' | 'md' | 'lg' }>(), { size: 'md' })

const box = computed(() => ({ sm: 'size-9', md: 'size-12', lg: 'size-20' }[props.size]))
const groupAgents = computed(() => props.conversation.participants.filter(p => p.type === 'agent' && p.avatar_url).slice(0, 4))
</script>

<template>
  <AgentAvatar
    v-if="conversation.type === 'direct'"
    :src="conversation.avatar_url"
    :name="conversation.title"
    :class="[box, size === 'lg' ? 'text-2xl' : 'text-sm']"
  />
  <div
    v-else-if="groupAgents.length >= 2"
    class="grid grid-cols-2 overflow-hidden rounded-full shrink-0 bg-elevated ring-1 ring-default"
    :class="box"
    aria-hidden="true"
  >
    <img
      v-for="(p, i) in groupAgents.slice(0, groupAgents.length >= 4 ? 4 : 2)"
      :key="p.id"
      :src="p.avatar_url!"
      alt=""
      class="size-full object-cover"
      :class="groupAgents.length < 4 && i < 2 ? 'row-span-2' : ''"
    >
  </div>
  <div
    v-else
    class="flex items-center justify-center rounded-full shrink-0 bg-primary/12 text-primary"
    :class="box"
  >
    <UIcon
      name="i-lucide-users-round"
      :class="size === 'lg' ? 'size-8' : 'size-5'"
    />
  </div>
</template>
