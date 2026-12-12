<script setup lang="ts">
import { computed } from 'vue'
import type { PortfolioEmoji } from '../types'
import PfText from './PfText.vue'

const URL_PATTERN = /https?:\/\/[^\s<>"]+[^\s<>".,:;!?)\]'’"]/g

const props = withDefaults(
  defineProps<{
    text: string
    emojis?: PortfolioEmoji[] | null
  }>(),
  {
    emojis: null,
  },
)

const parts = computed(() => {
  const out: { text: string; href: string | null }[] = []
  let last = 0
  for (const match of props.text.matchAll(URL_PATTERN)) {
    const index = match.index ?? 0
    if (index > last) {
      out.push({ text: props.text.slice(last, index), href: null })
    }
    out.push({ text: match[0].replace(/^https?:\/\//, ''), href: match[0] })
    last = index + match[0].length
  }
  if (last < props.text.length) {
    out.push({ text: props.text.slice(last), href: null })
  }
  return out
})
</script>

<template>
  <template v-for="(part, index) in parts" :key="index">
    <a
      v-if="part.href"
      :href="part.href"
      rel="nofollow noopener ugc"
      target="_blank"
      class="wrap-anywhere underline underline-offset-3"
    >
      {{ part.text }}
    </a>
    <PfText v-else :text="part.text" :emojis="emojis" />
  </template>
</template>
