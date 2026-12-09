<script setup lang="ts">
import { computed } from 'vue'
import EmojiText from '@/components/EmojiText.vue'
import type { CustomEmoji } from '@/types/pixelfed'
import { splitLinks } from '@/utils/linkCards'

const props = defineProps<{
  text: string
  emojis?: CustomEmoji[] | null
}>()

const parts = computed(() => splitLinks(props.text))
</script>

<template>
  <template v-for="(part, index) in parts" :key="index">
    <RouterLink
      v-if="part.type === 'link' && part.path"
      :to="part.path"
      class="underline decoration-current/40 underline-offset-2 hover:decoration-current"
      data-message-link
    >
      {{ part.text }}
    </RouterLink>
    <a
      v-else-if="part.type === 'link'"
      :href="part.url"
      target="_blank"
      rel="noopener noreferrer nofollow"
      class="underline decoration-current/40 underline-offset-2 hover:decoration-current"
      data-message-link
    >
      {{ part.text }}
    </a>
    <EmojiText v-else :text="part.text" :emojis="emojis" />
  </template>
</template>
