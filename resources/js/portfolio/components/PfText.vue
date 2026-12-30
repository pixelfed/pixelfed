<script setup lang="ts">
import { computed } from 'vue'
import { emojiParts } from '../emoji'
import type { PortfolioEmoji } from '../types'

const props = withDefaults(
  defineProps<{
    text?: string | null
    emojis?: PortfolioEmoji[] | null
  }>(),
  {
    text: '',
    emojis: null,
  },
)

const parts = computed(() => emojiParts(props.text ?? '', props.emojis))
</script>

<template>
  <template v-for="(part, index) in parts" :key="index">
    <img
      v-if="part.url"
      :src="part.url"
      :alt="`:${part.shortcode}:`"
      :title="`:${part.shortcode}:`"
      class="inline-block h-[1.2em] w-auto max-w-[3em] object-contain align-[-0.2em]"
      draggable="false"
      loading="lazy"
      decoding="async"
      :data-emoji="part.shortcode"
    />
    <template v-else>{{ part.text }}</template>
  </template>
</template>
