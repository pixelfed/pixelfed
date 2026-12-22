<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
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

const { t } = useI18n()
const nav = usePortfolioNav()
const index = ref(Math.max(0, props.start))
const revealed = ref<Record<string, boolean>>({})
const stage = ref<HTMLElement | null>(null)
const box = ref({ width: 0, height: 0 })
const natural = ref<Record<string, number>>({})
const hoverSide = ref<-1 | 0 | 1>(0)
let pointerX: number | null = null
let swiped = false
let observer: ResizeObserver | null = null

const current = computed(() => props.posts[Math.min(index.value, props.posts.length - 1)] ?? null)
const media = computed(() => current.value?.media[0] ?? null)
const hidden = computed(() => !!current.value?.sensitive && !revealed.value[current.value.id])
const total = computed(() => (props.done ? String(props.posts.length) : `${props.posts.length}+`))
const target = computed(() => ({ name: 'post' as const, id: current.value?.id ?? '', gallery: props.gallery }))
const aspect = computed(() => {
  const item = media.value
  if (item?.width && item.height) {
    return item.width / item.height
  }
  return natural.value[current.value?.id ?? ''] ?? 1.5
})
const photoSize = computed(() => {
  const { width, height } = box.value
  if (!width || !height) {
    return undefined
  }
  const fitted = Math.min(width, height * aspect.value)
  return { width: `${Math.round(fitted)}px`, height: `${Math.round(fitted / aspect.value)}px` }
})

function onLoad(event: Event) {
  const img = event.target as HTMLImageElement
  const id = current.value?.id
  if (id && !media.value?.width && img.naturalWidth && img.naturalHeight) {
    natural.value = { ...natural.value, [id]: img.naturalWidth / img.naturalHeight }
  }
}

function measure() {
  const el = stage.value
  if (el) {
    box.value = { width: el.clientWidth, height: el.clientHeight }
  }
}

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
  swiped = false
}

function onPointerUp(event: PointerEvent) {
  if (pointerX === null) {
    return
  }
  const delta = event.clientX - pointerX
  pointerX = null
  if (Math.abs(delta) > 48) {
    swiped = true
    go(delta < 0 ? 1 : -1)
  }
}

function sideOf(event: MouseEvent): -1 | 0 | 1 {
  const rect = stage.value?.getBoundingClientRect()
  if (!rect || !rect.width) {
    return 0
  }
  const x = (event.clientX - rect.left) / rect.width
  if (x < 0.3) {
    return index.value > 0 ? -1 : 0
  }
  if (x > 0.7) {
    return index.value < props.posts.length - 1 ? 1 : 0
  }
  return 0
}

function onStageMove(event: MouseEvent) {
  hoverSide.value = sideOf(event)
}

function onStageClick(event: MouseEvent) {
  if (swiped) {
    swiped = false
    return
  }
  const onControl = event
    .composedPath()
    .some((node) => node instanceof HTMLElement && (node.tagName === 'A' || node.tagName === 'BUTTON'))
  if (onControl) {
    return
  }
  const rect = stage.value?.getBoundingClientRect()
  go(sideOf(event) || (rect && event.clientX < rect.left + rect.width / 2 ? -1 : 1))
}

function onPhotoClick(event: MouseEvent) {
  if (swiped) {
    swiped = false
    event.preventDefault()
    return
  }
  const step = event.detail === 0 ? 0 : sideOf(event)
  if (step) {
    event.preventDefault()
    go(step)
    return
  }
  nav.go(target.value, event)
}

onMounted(() => {
  if (props.interactive) {
    window.addEventListener('keydown', onKeydown)
  }
  measure()
  if (stage.value && typeof ResizeObserver !== 'undefined') {
    observer = new ResizeObserver(measure)
    observer.observe(stage.value)
  }
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  observer?.disconnect()
})

const overlay =
  'absolute top-1/2 z-10 hidden size-14 -translate-y-1/2 items-center justify-center rounded-full bg-white text-[#1d1b18] shadow-[0_6px_18px_rgba(0,0,0,0.22)] hover:bg-[#f2f2f2] @2xl:flex'
const arrow =
  'flex size-13 shrink-0 items-center justify-center rounded-full bg-(--pf-ink) text-(--pf-bg) disabled:opacity-25 @2xl:hidden'
</script>

<template>
  <section
    v-if="current && media"
    aria-roledescription="slideshow"
    :aria-label="t('webui.portfolio.slideshow_layout.label')"
    class="flex flex-col gap-4"
  >
    <div
      ref="stage"
      class="relative flex h-[min(76vh,860px)] min-h-72 items-center justify-center overflow-hidden select-none"
      :class="hoverSide < 0 ? 'cursor-w-resize' : hoverSide > 0 ? 'cursor-e-resize' : 'cursor-pointer'"
      data-slideshow-stage
      @pointerdown="onPointerDown"
      @pointerup="onPointerUp"
      @mousemove="onStageMove"
      @mouseleave="hoverSide = 0"
      @click="onStageClick"
    >
      <a
        :href="nav.href(target)"
        class="relative flex shrink-0 cursor-[inherit] items-center justify-center"
        :class="photoSize ? '' : 'size-full'"
        :style="photoSize"
        :aria-label="media.description || current.caption || t('webui.portfolio.slideshow_layout.open_photo')"
        data-slideshow-photo
        @click="onPhotoClick"
      >
        <img
          :key="current.id"
          :src="media.type === 'image' ? media.url : media.preview_url"
          alt=""
          draggable="false"
          class="size-full object-contain"
          :class="hidden ? 'blur-2xl' : ''"
          @load="onLoad"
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
          <template v-else>{{ t('webui.common.sensitive_content') }}</template>
        </span>
        <span class="text-[13px] underline underline-offset-4">{{ t('webui.common.show') }}</span>
      </button>
      <button
        v-if="index > 0"
        type="button"
        :aria-label="t('webui.common.previous_photo')"
        :class="[overlay, 'left-3']"
        data-slideshow-prev
        @click="go(-1)"
      >
        <PfIcon name="chevron-back" :size="24" />
      </button>
      <button
        v-if="index < posts.length - 1"
        type="button"
        :aria-label="t('webui.common.next_photo')"
        :class="[overlay, 'right-3']"
        data-slideshow-next
        @click="go(1)"
      >
        <PfIcon name="chevron-forward" :size="24" />
      </button>
    </div>

    <div class="flex items-center justify-between gap-4 @2xl:justify-center">
      <button
        type="button"
        :aria-label="t('webui.common.previous_photo')"
        :class="arrow"
        :disabled="index === 0"
        @click="go(-1)"
      >
        <PfIcon name="chevron-back" :size="22" />
      </button>
      <p class="min-w-0 truncate text-center text-[13px] text-(--pf-mute)" aria-live="polite">
        <I18nT keypath="webui.portfolio.slideshow_layout.position" tag="span" scope="global">
          <template #current>
            <span class="font-semibold text-(--pf-ink)">{{ index + 1 }}</span>
          </template>
          <template #total>{{ total }}</template>
        </I18nT>
        <template v-if="current.caption">
          <span aria-hidden="true">&#183;</span>
          <PfText :text="` ${current.caption}`" :emojis="current.emojis" />
        </template>
      </p>
      <button
        type="button"
        :aria-label="t('webui.common.next_photo')"
        :class="arrow"
        :disabled="index >= posts.length - 1"
        @click="go(1)"
      >
        <PfIcon name="chevron-forward" :size="22" />
      </button>
    </div>
  </section>
</template>
