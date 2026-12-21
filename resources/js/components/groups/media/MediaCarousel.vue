<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import MediaFill from '@/components/groups/media/MediaFill.vue'
import { motionReduced } from '@/composables/useMotion'
import type { MediaAttachment } from '@/types/pixelfed'
import { photoLabel } from '@/utils/groups'
const { t } = useI18n()

const props = withDefaults(
  defineProps<{
    media: MediaAttachment[]
    height: number
    strip?: boolean
  }>(),
  {
    strip: false,
  },
)

const emit = defineEmits<{
  open: [index: number]
}>()

const track = ref<HTMLElement | null>(null)
const current = ref(0)

function onScroll() {
  const el = track.value
  if (!el || el.clientWidth === 0) {
    return
  }
  current.value = Math.min(props.media.length - 1, Math.max(0, Math.round(Math.abs(el.scrollLeft) / el.clientWidth)))
}

function go(index: number) {
  const el = track.value
  if (!el) {
    return
  }
  const target = Math.min(props.media.length - 1, Math.max(0, index))
  const reduced = motionReduced()
  el.scrollTo({ left: target * el.clientWidth, behavior: reduced ? 'auto' : 'smooth' })
  current.value = target
}

const arrow =
  'absolute top-1/2 z-10 hidden size-9 -translate-y-1/2 items-center justify-center rounded-full bg-surface text-ink shadow-dock group-hover/carousel:flex [@media(hover:none)]:hidden'
</script>

<template>
  <div class="flex flex-col gap-2">
    <div
      class="group/carousel relative overflow-hidden rounded-2xl bg-tile has-[img[data-loaded]]:bg-transparent"
      :style="{ height: `${height}px` }"
    >
      <div
        ref="track"
        class="flex size-full snap-x snap-mandatory [scrollbar-width:none] overflow-x-auto overscroll-x-contain [&::-webkit-scrollbar]:hidden"
        @scroll.passive="onScroll"
      >
        <button
          v-for="(item, index) in media"
          :key="item.id"
          type="button"
          :aria-label="photoLabel(index, media.length)"
          class="relative block size-full shrink-0 snap-center overflow-hidden"
          @click="emit('open', index)"
        >
          <MediaFill :item="item" :large="strip" fit="contain" />
        </button>
      </div>

      <template v-if="media.length > 1">
        <span
          aria-hidden="true"
          class="absolute top-2.5 right-2.5 flex h-[26px] items-center rounded-full bg-black/55 px-2.5 text-caption font-semibold text-white"
        >
          {{ current + 1 }}/{{ media.length }}
        </span>
        <button
          v-if="current > 0"
          type="button"
          :aria-label="t('webui.common.previous_photo')"
          :class="arrow"
          class="left-2.5"
          @click="go(current - 1)"
        >
          <AppIcon name="chevron-back" :size="18" />
        </button>
        <button
          v-if="current < media.length - 1"
          type="button"
          :aria-label="t('webui.common.next_photo')"
          :class="arrow"
          class="right-2.5"
          @click="go(current + 1)"
        >
          <AppIcon name="chevron-forward" :size="18" />
        </button>
        <span aria-hidden="true" class="absolute inset-x-0 bottom-2.5 flex justify-center gap-1.5">
          <span
            v-for="(item, index) in media"
            :key="item.id"
            class="size-1.5 rounded-full"
            :class="index === current ? 'bg-white' : 'bg-white/50'"
          />
        </span>
      </template>
    </div>

    <div v-if="strip && media.length > 1" class="flex gap-1.5" role="group" :aria-label="t('webui.common.photos')">
      <button
        v-for="(item, index) in media"
        :key="item.id"
        type="button"
        :aria-label="t('webui.groups.media_carousel.show_photo', { number: index + 1, total: media.length })"
        :aria-current="index === current ? 'true' : undefined"
        class="relative size-14 shrink-0 overflow-hidden rounded-[10px] bg-tile has-[img[data-loaded]]:bg-transparent"
        :class="index === current ? 'ring-2 ring-ink' : 'opacity-60 hover:opacity-100'"
        @click="go(index)"
      >
        <MediaFill :item="item" />
      </button>
    </div>
  </div>
</template>
