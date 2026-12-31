<script setup lang="ts">
import { MARK_PATH, type BrandLogoStyle, type BrandPicture } from '@/lib/brand'

withDefaults(
  defineProps<{
    logo: BrandLogoStyle
    letter?: string
    picture?: BrandPicture | null
    fill?: string
    text?: string
  }>(),
  {
    letter: '',
    picture: null,
    fill: 'var(--color-primary)',
    text: 'var(--color-on-primary)',
  },
)
</script>

<template>
  <img
    v-if="logo === 'own' && picture"
    :src="picture.src"
    :srcset="picture.srcset"
    alt=""
    class="shrink-0 object-contain"
    :class="picture.round ? 'rounded-[22%]' : ''"
  />
  <img v-else-if="logo === 'color'" src="/img/pixelfed-icon-color.svg" alt="" class="shrink-0" />
  <svg v-else-if="logo === 'letter'" viewBox="0 0 50 50" aria-hidden="true" class="shrink-0">
    <circle cx="25" cy="25" r="25" :fill="fill" />
    <text x="25" y="35" text-anchor="middle" font-size="28" font-weight="700" :fill="text" class="font-display">
      {{ letter }}
    </text>
  </svg>
  <svg
    v-else-if="logo !== 'none'"
    viewBox="0 0 50 50"
    :fill="logo === 'tint' ? fill : 'currentColor'"
    aria-hidden="true"
    class="shrink-0"
  >
    <path fill-rule="evenodd" :d="MARK_PATH" />
  </svg>
</template>
