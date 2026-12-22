<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { plainText } from '../emoji'
import { cropSrc, focusPosition } from '../focus'
import { usePortfolioNav } from '../nav'
import type { PortfolioPost } from '../types'
import PfIcon from './PfIcon.vue'

const props = withDefaults(
  defineProps<{
    post: PortfolioPost
    gallery?: string | null
    aspect?: number | null
    quality?: 'preview' | 'full'
    rounded?: string
  }>(),
  {
    gallery: null,
    aspect: null,
    quality: 'preview',
    rounded: '',
  },
)

const { t } = useI18n()
const nav = usePortfolioNav()

const media = computed(() => props.post.media[0] ?? null)
const src = computed(() => {
  if (!media.value) {
    return ''
  }
  return props.quality === 'full' && media.value.type === 'image' ? media.value.url : cropSrc(media.value)
})
const position = computed(() => focusPosition(media.value))
const target = computed(() => ({ name: 'post' as const, id: props.post.id, gallery: props.gallery }))
const label = computed(() => {
  const caption = props.post.caption ? plainText(props.post.caption, props.post.emojis) : ''
  const base =
    media.value?.description ||
    caption ||
    (media.value?.type === 'video' ? t('webui.common.video') : t('webui.common.photo'))
  return props.post.sensitive ? t('webui.portfolio.photo_tile.sensitive_label', { label: base }) : base
})
const badge = computed(() => {
  if (props.post.media.length > 1) {
    return 'albums' as const
  }
  return media.value?.type === 'video' ? ('play' as const) : null
})
</script>

<template>
  <a
    :href="nav.href(target)"
    :aria-label="label"
    class="group relative block overflow-hidden bg-(--pf-tile)"
    :class="[rounded, aspect ? '' : 'size-full']"
    :style="aspect ? { aspectRatio: String(aspect) } : undefined"
    @click="nav.go(target, $event)"
  >
    <img
      v-if="src"
      :src="src"
      alt=""
      loading="lazy"
      decoding="async"
      draggable="false"
      class="absolute inset-0 size-full object-cover transition-opacity duration-200 group-hover:opacity-90 motion-reduce:transition-none"
      :class="post.sensitive ? 'scale-110 blur-2xl' : ''"
      :style="position ? { objectPosition: position } : undefined"
    />
    <span
      v-if="post.sensitive"
      class="absolute inset-0 flex flex-col items-center justify-center gap-1.5 bg-black/30 p-3 text-center text-white"
    >
      <PfIcon name="eye-off" :size="22" />
      <span class="text-[13px] font-semibold">{{ t('webui.common.sensitive') }}</span>
    </span>
    <span
      v-if="badge"
      class="absolute top-2 right-2 flex size-6 items-center justify-center rounded-full bg-black/55 text-white"
    >
      <PfIcon :name="badge" :size="12" />
    </span>
  </a>
</template>
