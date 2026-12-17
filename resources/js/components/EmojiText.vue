<script setup lang="ts">
import { computed } from 'vue'
import { EMOJI_CLASS, emojiMap, splitEmoji, type RichEmojiRef } from '@/utils/richText'

const props = withDefaults(
  defineProps<{
    text?: string | null
    emojis?: RichEmojiRef[] | null
  }>(),
  {
    text: '',
    emojis: null,
  },
)

const parts = computed(() => splitEmoji(props.text ?? '', emojiMap(props.emojis)))
</script>

<template>
  <template v-for="(part, index) in parts" :key="index">
    <img
      v-if="part.type === 'emoji'"
      :src="part.url"
      :alt="`:${part.shortcode}:`"
      :title="`:${part.shortcode}:`"
      :class="EMOJI_CLASS"
      draggable="false"
      loading="lazy"
      decoding="async"
      :data-emoji="part.shortcode"
    />
    <template v-else>{{ part.text }}</template>
  </template>
</template>
