<script setup lang="ts">
import type { LandingLayoutKey } from '@/lib/landingLayouts'

defineProps<{ layout: LandingLayoutKey }>()
</script>

<template>
  <span aria-hidden="true" class="relative block h-[92px] overflow-hidden rounded-[10px] bg-tile">
    <template v-if="layout === 'gallery'">
      <span class="absolute inset-1.5 grid grid-cols-5 gap-1">
        <span v-for="index in 15" :key="index" class="rounded-[4px] bg-faint" />
      </span>
      <span
        class="absolute top-1/2 left-1/2 flex h-[46px] w-[44%] -translate-x-1/2 -translate-y-1/2 flex-col items-center justify-center gap-1.5 rounded-lg bg-surface shadow-sm"
      >
        <span class="h-1.5 w-1/2 rounded-full bg-ink" />
        <span class="h-2 w-[70%] rounded-full bg-ink" />
      </span>
    </template>
    <template v-else-if="layout === 'server'">
      <span class="absolute inset-x-2 top-2 h-6 rounded-md bg-faint" />
      <span class="absolute top-6 left-3.5 size-[18px] rounded-md bg-surface ring-2 ring-tile" />
      <span class="absolute top-[46px] left-3.5 h-1.5 w-[36%] rounded-full bg-ink" />
      <span class="absolute top-[60px] left-3.5 grid w-[58%] grid-cols-4 gap-1">
        <span v-for="index in 4" :key="index" class="aspect-square rounded-[3px] bg-faint" />
      </span>
      <span class="absolute top-[60px] right-2 h-[24px] w-[26%] rounded-md bg-screen" />
    </template>
    <template v-else-if="layout === 'feed'">
      <span class="absolute top-2.5 left-3 h-1.5 w-[22%] rounded-full bg-ink" />
      <span class="absolute top-[22px] left-3 h-[62px] w-[48%] rounded-md bg-faint" />
      <span class="absolute top-2.5 right-3 h-[34px] w-[30%] rounded-md bg-screen" />
      <span class="absolute top-[50px] right-3 h-[34px] w-[30%] rounded-md bg-screen" />
    </template>
    <template v-else>
      <span class="absolute top-2.5 left-3 h-2 w-[58%] rounded-full bg-ink" />
      <span class="absolute top-[22px] left-3 h-2 w-[40%] rounded-full bg-ink" />
      <span class="absolute inset-x-3 top-[38px] bottom-2.5 rounded-md bg-faint" />
    </template>
  </span>
</template>
