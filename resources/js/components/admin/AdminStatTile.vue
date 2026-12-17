<script setup lang="ts">
withDefaults(
  defineProps<{
    label: string
    value: string
    sub?: string
    tone?: 'tile' | 'ink'
  }>(),
  {
    sub: '',
    tone: 'tile',
  },
)
</script>

<template>
  <section
    :aria-label="label"
    class="flex flex-col gap-1.5 rounded-[32px] p-[26px]"
    :class="tone === 'ink' ? 'bg-ink text-bg' : 'bg-tile'"
  >
    <span class="text-label" :class="tone === 'ink' ? 'opacity-75' : 'text-mute'">{{ label }}</span>
    <span class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[52px]">
      {{ value }}
    </span>
    <span v-if="sub" class="text-body" :class="tone === 'ink' ? 'opacity-75' : 'text-ink-soft'">{{ sub }}</span>
    <slot />
  </section>
</template>
