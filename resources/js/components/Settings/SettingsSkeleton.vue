<script setup lang="ts">
withDefaults(
  defineProps<{
    rows?: number
    avatars?: boolean
  }>(),
  {
    rows: 4,
    avatars: false,
  },
)
</script>

<template>
  <div class="flex animate-pulse flex-col gap-5 py-3 motion-reduce:animate-none" aria-hidden="true">
    <div v-for="n in rows" :key="n" class="flex items-center gap-3">
      <span v-if="avatars" class="size-11 shrink-0 rounded-full bg-tile" />
      <span class="flex flex-1 flex-col gap-2">
        <span class="h-3.5 w-1/2 rounded-full bg-tile" />
        <span class="h-3 w-3/4 rounded-full bg-tile" />
      </span>
      <span v-if="!avatars" class="h-7 w-12 shrink-0 rounded-full bg-tile" />
    </div>
  </div>
</template>
