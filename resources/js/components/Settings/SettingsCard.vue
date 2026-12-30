<script setup lang="ts">
withDefaults(
  defineProps<{
    title?: string
  }>(),
  {
    title: '',
  },
)
</script>

<template>
  <section class="flex flex-col gap-1.5" :aria-label="title || undefined" :data-setting="title || undefined">
    <h2 v-if="title" class="px-1 text-small font-semibold text-mute">{{ title }}</h2>
    <div class="flex flex-col divide-y divide-line overflow-hidden rounded-2xl border border-line">
      <slot />
    </div>
  </section>
</template>
