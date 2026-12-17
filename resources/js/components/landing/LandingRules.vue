<script setup lang="ts">
import type { InstanceRule } from '@/types/pixelfed'

defineProps<{ rules: InstanceRule[] }>()
</script>

<template>
  <ol class="flex flex-col gap-3">
    <li v-for="(rule, index) in rules" :key="rule.id" class="flex gap-3 text-[15px] leading-[1.45]">
      <span class="font-semibold text-mute">{{ index + 1 }}</span>
      <span>{{ rule.text }}</span>
    </li>
  </ol>
  <RouterLink :to="{ name: 'communityGuidelines' }" class="self-start text-[15px] font-semibold text-accent">
    Read all guidelines
  </RouterLink>
</template>
