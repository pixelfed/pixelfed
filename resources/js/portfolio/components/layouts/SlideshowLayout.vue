<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { usePortfolioNav } from '../../nav'
import type { PortfolioPost } from '../../types'
import PfIcon from '../PfIcon.vue'
import PfText from '../PfText.vue'

const props = withDefaults(
  defineProps<{
    posts: PortfolioPost[]
    gallery: string | null
    done: boolean
    interactive?: boolean
    start?: number
  }>(),
  {
    interactive: false,
    start: 0,
  },
)

const emit = defineEmits<{
  more: []
  change: [index: number]
}>()

const nav = usePortfolioNav()
const index = ref(Math.max(0, props.start))
const revealed = ref<Record<string, boolean>>({})
let pointerX: number | null = null

const current = computed(() => props.posts[Math.min(index.value, props.posts.length - 1)] ?? null)
const media = computed(() => current.value?.media[0] ?? null)
const hidden = computed(() => !!current.value?.sensitive && !revealed.value[current.value.id])
const total = computed(() => (props.done ? String(props.posts.length) : `${props.posts.length}+`))
const target = computed(() => ({ name: 'post' as const, id: current.value?.id ?? '', gallery: props.gallery }))

function go(step: number) {
  const next = index.value + step
  if (next < 0 || next >= props.posts.length) {
    return
  }
  index.value = next
}

watch(index, (value) => {
  emit('change', value)
  if (!props.done && value >= props.posts.length - 3) {
    emit('more')
  }
})

watch(
  () => props.start,
  (value) => {
    if (value !== index.value) {
      index.value = Math.max(0, value)
    }
  },
)

function onKeydown(event: KeyboardEvent) {
  const target = event.target as HTMLElement | null
  if (target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) {
    return
  }
  if (event.key === 'ArrowLeft') {
    go(-1)
  } else if (event.key === 'ArrowRight') {
    go(1)
  }
}

function onPointerDown(event: PointerEvent) {
  pointerX = event.clientX
}

function onPointerUp(event: PointerEvent) {
  if (pointerX === null) {
    return
  }
  const delta = event.clientX - pointerX
  pointerX = null
  if (Math.abs(delta) > 48) {
    go(delta < 0 ? 1 : -1)
  }
}

onMounted(() => {
  if (props.interactive) {
    window.addEventListener('keydown', onKeydown)
  }
})

onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))

const arrow =
  'flex size-11 shrink-0 items-center justify-center rounded-full border border-(--pf-line) text-(--pf-ink) hover:bg-(--pf-tile) disabled:opacity-30 disabled:hover:bg-transparent'
</script>

<template>
  <section v-if="current && media" aria-roledescription="slideshow" aria-label="Slideshow" class="flex flex-col gap-4">
    <div
      class="relative flex h-[min(76vh,860px)] min-h-72 items-center justify-center overflow-hidden select-none"
      @pointerdown="onPointerDown"
      @pointerup="onPointerUp"
    >
      <a
        :href="nav.href(target)"
        class="relative flex size-full items-center justify-center"
        :aria-label="media.description || current.caption || 'Open photo'"
        @click="nav.go(target, $event)"
      >
        <img
          :key="current.id"
          :src="media.type === 'image' ? media.url : media.preview_url"
          alt=""
          draggable="false"
          class="max-h-full max-w-full object-contain"
          :class="hidden ? 'blur-2xl' : ''"
        />
        <span
          v-if="media.type === 'video'"
          class="absolute flex size-14 items-center justify-center rounded-full bg-black/55 text-white"
        >
          <PfIcon name="play" :size="22" />
        </span>
      </a>
      <button
        v-if="hidden"
        type="button"
        class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-black/35 text-white"
        @click="revealed = { ...revealed, [current.id]: true }"
      >
        <PfIcon name="eye-off" :size="26" />
        <span class="text-[15px] font-semibold">
          <PfText v-if="current.spoiler_text" :text="current.spoiler_text" :emojis="current.emojis" />
          <template v-else>Sensitive content</template>
        </span>
        <span class="text-[13px] underline underline-offset-4">Show</span>
      </button>
    </div>

    <div class="flex items-center justify-between gap-4">
      <button type="button" aria-label="Previous photo" :class="arrow" :disabled="index === 0" @click="go(-1)">
        <PfIcon name="chevron-back" :size="18" />
      </button>
      <p class="min-w-0 truncate text-center text-[13px] text-(--pf-mute)" aria-live="polite">
        <span class="font-semibold text-(--pf-ink)">{{ index + 1 }}</span>
        of {{ total }}
        <template v-if="current.caption">
          <span aria-hidden="true">&#183;</span>
          <PfText :text="` ${current.caption}`" :emojis="current.emojis" />
        </template>
      </p>
      <button type="button" aria-label="Next photo" :class="arrow" :disabled="index >= posts.length - 1" @click="go(1)">
        <PfIcon name="chevron-forward" :size="18" />
      </button>
    </div>
  </section>
</template>
