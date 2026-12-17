<script setup lang="ts">
withDefaults(
  defineProps<{
    title?: string
    footer?: string
  }>(),
  {
    title: '',
    footer: '',
  },
)
</script>

<template>
  <section class="flex flex-col gap-1.5" :aria-label="title || undefined" :data-setting="title || undefined">
    <h3 v-if="title" class="text-small font-semibold text-mute">{{ title }}</h3>
    <div class="flex flex-col divide-y divide-line border-y border-line">
      <slot />
    </div>
    <p v-if="footer" class="text-caption text-pretty text-mute">{{ footer }}</p>
  </section>
</template>
