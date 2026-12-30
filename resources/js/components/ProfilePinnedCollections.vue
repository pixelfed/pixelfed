<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import PinnedCollectionCard from '@/components/PinnedCollectionCard.vue'
import { motionReduced } from '@/composables/useMotion'
import type { PinnedCollection, ProfileCollectionStyle } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    collections: PinnedCollection[]
    kind: ProfileCollectionStyle
    compact?: boolean
    seeAll?: boolean
  }>(),
  {
    compact: false,
    seeAll: true,
  },
)

const emit = defineEmits<{
  seeAll: []
}>()

const SIZES: Record<ProfileCollectionStyle, [number, number, number, number]> = {
  square: [166, 104, 16, 12],
  portrait: [166, 104, 16, 12],
  circle: [92, 70, 18, 10],
  mosaic: [166, 104, 16, 12],
  stack: [150, 96, 26, 18],
  overlay: [300, 236, 14, 10],
}

const track = ref<HTMLElement | null>(null)
const atStart = ref(true)
const atEnd = ref(true)
let observer: ResizeObserver | null = null

const size = computed(() => SIZES[props.kind][props.compact ? 1 : 0])
const gap = computed(() => SIZES[props.kind][props.compact ? 3 : 2])
const arrowTop = computed(() => {
  const height =
    props.kind === 'portrait' ? size.value * 1.25 : props.kind === 'overlay' ? size.value * 0.75 : size.value
  return `${Math.round(height / 2) + (props.kind === 'stack' ? 8 : 0)}px`
})

function update() {
  const el = track.value
  if (!el) {
    return
  }
  const left = Math.abs(el.scrollLeft)
  atStart.value = left <= 2
  atEnd.value = left + el.clientWidth >= el.scrollWidth - 2
}

function scrollBy(direction: 1 | -1) {
  track.value?.scrollBy({
    left: direction * track.value.clientWidth * 0.8,
    behavior: motionReduced() ? 'auto' : 'smooth',
  })
}

watch(track, (el) => {
  observer?.disconnect()
  if (el) {
    observer = new ResizeObserver(update)
    observer.observe(el)
    update()
  }
})

onBeforeUnmount(() => observer?.disconnect())

const arrow =
  'absolute z-10 hidden size-9 -translate-y-1/2 items-center justify-center rounded-full bg-surface text-ink shadow-dock group-hover/pins:flex focus-visible:flex [@media(hover:none)]:hidden'
</script>

<template>
  <section
    v-if="collections.length"
    data-pinned-collections
    :data-style="kind"
    aria-labelledby="pinned-collections-heading"
    class="flex flex-col gap-3"
  >
    <div class="flex items-center justify-between gap-3">
      <h2 id="pinned-collections-heading" class="font-semibold" :class="compact ? 'text-[15px]' : 'text-[16px]'">
        Pinned collections
      </h2>
      <button v-if="seeAll" type="button" class="text-small font-semibold text-accent" @click="emit('seeAll')">
        See all
      </button>
    </div>
    <div class="group/pins relative">
      <div
        ref="track"
        class="flex snap-x [scrollbar-width:none] overflow-x-auto overscroll-x-contain [&::-webkit-scrollbar]:hidden"
        :class="kind === 'stack' ? '-mx-2 px-2 pt-2' : ''"
        :style="{ gap: `${gap}px` }"
        @scroll.passive="update"
      >
        <RouterLink
          v-for="collection in collections"
          :key="collection.id"
          :to="{ name: 'collection', params: { id: collection.id } }"
          :aria-label="`${collection.title?.trim() || 'Untitled'}, ${collection.post_count} posts`"
          class="shrink-0 snap-start rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2"
        >
          <PinnedCollectionCard :collection="collection" :kind="kind" :size="size" :compact="compact" />
        </RouterLink>
      </div>
      <button
        v-if="!atStart"
        type="button"
        aria-label="Previous collections"
        :class="arrow"
        class="-left-2"
        :style="{ top: arrowTop }"
        @click="scrollBy(-1)"
      >
        <AppIcon name="chevron-back" :size="18" />
      </button>
      <button
        v-if="!atEnd"
        type="button"
        aria-label="Next collections"
        :class="arrow"
        class="-right-2"
        :style="{ top: arrowTop }"
        @click="scrollBy(1)"
      >
        <AppIcon name="chevron-forward" :size="18" />
      </button>
    </div>
  </section>
</template>
