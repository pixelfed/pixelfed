<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CameraDetailsCard from '@/components/camera/CameraDetailsCard.vue'
import GifPlayer from '@/components/GifPlayer.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import LicenseCard from '@/components/license/LicenseCard.vue'
import LicenseMark from '@/components/license/LicenseMark.vue'
import { useCameraView } from '@/composables/useCameraView'
import { useLicenseView } from '@/composables/useLicenseView'
import { mediaAspect } from '@/composables/useMediaAspect'
import { useMediaViewer } from '@/composables/useMediaViewer'
import { useModalStack } from '@/composables/useModalStack'
import { useMotion } from '@/composables/useMotion'
import { cropSrc, cropStyle } from '@/lib/focus'
import { transition } from '@/lib/viewTransition'
import { hasCamera } from '@/utils/camera'
import { timeAgo } from '@/utils/format'
import { fallBack, isKlipy, klipyFallback } from '@/utils/klipy'
import { creditLine, licenseOf } from '@/utils/licenses'
import { isGif, isVideo, posterUrl, videoSrc } from '@/utils/media'

const MAX_SCALE = 4
const STEPS = [1, 1.5, 2, 3, 4]
const SWIPE = 60
const GUTTER = 96
const DISMISS = 100

interface Point {
  x: number
  y: number
}

interface Gesture {
  kind: 'pan' | 'pinch'
  origin: Point
  tx: number
  ty: number
  scale: number
  distance: number
  moved: boolean
  onImage: boolean
}

const route = useRoute()
const stack = useModalStack()
const { status, index, close, dismiss } = useMediaViewer()
const { reduced } = useMotion()

const root = ref<HTMLElement | null>(null)
const stage = ref<HTMLElement | null>(null)
const image = ref<HTMLImageElement | null>(null)
const scale = ref(1)
const tx = ref(0)
const ty = ref(0)
const swipe = ref<Point>({ x: 0, y: 0 })
const dragging = ref(false)
const showAlt = ref(true)
const showInfo = ref(false)
const { style: cameraStyle } = useCameraView()
const { view: licenseView } = useLicenseView()
const stageSize = ref({ width: 0, height: 0 })
const natural = ref<number | null>(null)

const pointers = new Map<number, Point>()
let gesture: Gesture | null = null
let lastTap = { time: 0, x: 0, y: 0 }
let restore: HTMLElement | null = null
let observer: ResizeObserver | null = null

const post = computed(() => status.value)
const media = computed(() => post.value?.media_attachments ?? [])
const count = computed(() => media.value.length)
const current = computed(() => media.value[index.value])
const isImage = computed(() => !!current.value && !isVideo(current.value))
const currentGif = computed(() => isGif(current.value))
const zoomed = computed(() => scale.value > 1.001)
const fitted = computed(() => {
  const { width, height } = stageSize.value
  if (!current.value || width <= 0 || height <= 0) {
    return null
  }
  const aspect = natural.value ?? mediaAspect(current.value)
  const room = width >= 640 && count.value > 1 ? width - GUTTER * 2 : width
  const fitWidth = Math.min(room, height * aspect)
  return { width: fitWidth, height: fitWidth / aspect }
})
const percent = computed(() => `${Math.round(scale.value * 100)}%`)
const description = computed(() => current.value?.description?.trim() ?? '')
const hasCameraInfo = computed(
  () => cameraStyle.value !== 'off' && media.value.some((item) => !isVideo(item) && hasCamera(item.camera)),
)
const currentCamera = computed(() =>
  current.value && !isVideo(current.value) && hasCamera(current.value.camera) ? current.value.camera : null,
)
const currentLicense = computed(() =>
  post.value && licenseView.value !== 'off' ? licenseOf(post.value, current.value) : null,
)
const footerLicense = computed(() => (currentLicense.value?.open ? currentLicense.value : null))
const hasLicenseInfo = computed(() => {
  const value = post.value
  return !!value && licenseView.value !== 'off' && media.value.some((item) => !!licenseOf(value, item))
})
const licenseCredit = computed(() =>
  post.value && current.value && currentLicense.value?.open
    ? creditLine(post.value, current.value, currentLicense.value)
    : null,
)
const who = computed(() => post.value?.account.username ?? '')
const hasInfo = computed(() => hasCameraInfo.value || hasLicenseInfo.value)
const infoOpen = computed(() => showInfo.value && hasInfo.value)
const profile = computed(() => (post.value ? { name: 'profile', params: { username: post.value.account.acct } } : null))
const label = computed(() => {
  const author = post.value?.account.acct ?? ''
  return count.value > 1 ? `Photo ${index.value + 1} of ${count.value} by ${author}` : `Photo by ${author}`
})
const dismissProgress = computed(() => (zoomed.value ? 0 : Math.min(1, Math.max(0, swipe.value.y) / 300)))
const imageStyle = computed(() => {
  const x = tx.value + (zoomed.value ? 0 : swipe.value.x)
  const y = ty.value + (zoomed.value ? 0 : Math.max(0, swipe.value.y))
  const backdrop = natural.value === null ? posterUrl(current.value) : undefined
  return {
    width: fitted.value ? `${fitted.value.width}px` : undefined,
    height: fitted.value ? `${fitted.value.height}px` : undefined,
    transform: `translate3d(${x}px, ${y}px, 0) scale(${scale.value * (1 - dismissProgress.value * 0.2)})`,
    transition: dragging.value ? 'none' : 'transform 180ms ease-out',
    backgroundImage: backdrop ? `url(${JSON.stringify(backdrop)})` : undefined,
    backgroundSize: '100% 100%',
  }
})

function stageCenter(): Point {
  const rect = stage.value?.getBoundingClientRect()
  return rect ? { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 } : { x: 0, y: 0 }
}

function relative(point: Point): Point {
  const center = stageCenter()
  return { x: point.x - center.x, y: point.y - center.y }
}

function bounds(value: number): Point {
  const size = fitted.value
  const box = stageSize.value
  if (!size) {
    return { x: 0, y: 0 }
  }
  return {
    x: Math.max(0, (size.width * value - box.width) / 2),
    y: Math.max(0, (size.height * value - box.height) / 2),
  }
}

function onImageLoad(event: Event) {
  const el = event.target
  if (el instanceof HTMLImageElement && el.naturalWidth > 0 && el.naturalHeight > 0) {
    natural.value = el.naturalWidth / el.naturalHeight
  }
}

function place(nextScale: number, nextX: number, nextY: number) {
  const clamped = Math.min(MAX_SCALE, Math.max(1, nextScale))
  const limit = bounds(clamped)
  scale.value = clamped
  tx.value = Math.min(limit.x, Math.max(-limit.x, nextX))
  ty.value = Math.min(limit.y, Math.max(-limit.y, nextY))
}

function zoomAt(nextScale: number, point?: Point) {
  if (!isImage.value) {
    return
  }
  const anchor = point ? relative(point) : { x: 0, y: 0 }
  const target = Math.min(MAX_SCALE, Math.max(1, nextScale))
  const ratio = target / scale.value
  place(target, anchor.x - (anchor.x - tx.value) * ratio, anchor.y - (anchor.y - ty.value) * ratio)
}

function zoomIn() {
  zoomAt(STEPS.find((step) => step > scale.value + 0.01) ?? MAX_SCALE)
}

function zoomOut() {
  zoomAt([...STEPS].reverse().find((step) => step < scale.value - 0.01) ?? 1)
}

function resetZoom() {
  scale.value = 1
  tx.value = 0
  ty.value = 0
}

function toggleZoom(point?: Point) {
  if (zoomed.value) {
    resetZoom()
  } else {
    zoomAt(2, point)
  }
}

function go(position: number) {
  if (position < 0 || position >= count.value || position === index.value) {
    return
  }
  void transition(
    () => {
      index.value = position
    },
    { kind: position > index.value ? 'next' : 'prev', slide: () => stage.value?.querySelector('img, video') },
  )
}

function distance(points: Point[]): number {
  const [a, b] = points
  return a && b ? Math.hypot(a.x - b.x, a.y - b.y) : 0
}

function midpoint(points: Point[]): Point {
  const [a, b] = points
  return a && b ? { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 } : (a ?? { x: 0, y: 0 })
}

function begin(onImage: boolean) {
  const points = [...pointers.values()]
  const pinch = points.length >= 2
  gesture = {
    kind: pinch ? 'pinch' : 'pan',
    origin: pinch ? midpoint(points) : (points[0] ?? { x: 0, y: 0 }),
    tx: tx.value,
    ty: ty.value,
    scale: scale.value,
    distance: distance(points),
    moved: gesture?.moved ?? false,
    onImage,
  }
  dragging.value = true
}

function onPointerDown(event: PointerEvent) {
  if (!isImage.value || (event.pointerType === 'mouse' && event.button !== 0)) {
    return
  }
  if (event.target instanceof Element && event.target.closest('button')) {
    return
  }
  stage.value?.setPointerCapture(event.pointerId)
  pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
  begin(event.target === image.value)
}

function onPointerMove(event: PointerEvent) {
  if (!pointers.has(event.pointerId) || !gesture) {
    return
  }
  pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
  const points = [...pointers.values()]

  if (gesture.kind === 'pinch' && points.length >= 2) {
    gesture.moved = true
    const nextScale = Math.min(MAX_SCALE, Math.max(1, gesture.scale * (distance(points) / (gesture.distance || 1))))
    const from = relative(gesture.origin)
    const to = relative(midpoint(points))
    const ratio = nextScale / gesture.scale
    place(nextScale, to.x - (from.x - gesture.tx) * ratio, to.y - (from.y - gesture.ty) * ratio)
    return
  }

  const dx = event.clientX - gesture.origin.x
  const dy = event.clientY - gesture.origin.y
  if (Math.hypot(dx, dy) > 6) {
    gesture.moved = true
  }
  if (zoomed.value) {
    place(scale.value, gesture.tx + dx, gesture.ty + dy)
  } else if (gesture.moved) {
    swipe.value = Math.abs(dx) > Math.abs(dy) ? { x: dx, y: 0 } : { x: 0, y: dy }
  }
}

function onPointerUp(event: PointerEvent) {
  if (!pointers.has(event.pointerId)) {
    return
  }
  pointers.delete(event.pointerId)
  const finished = gesture
  const { x, y } = swipe.value
  swipe.value = { x: 0, y: 0 }

  if (pointers.size > 0) {
    begin(finished?.onImage ?? false)
    return
  }

  gesture = null
  dragging.value = false

  if (!finished || finished.kind !== 'pan' || event.type === 'pointercancel') {
    return
  }

  if (!finished.moved) {
    const now = Date.now()
    const near = Math.hypot(event.clientX - lastTap.x, event.clientY - lastTap.y) < 30
    if (finished.onImage && now - lastTap.time < 300 && near) {
      lastTap = { time: 0, x: 0, y: 0 }
      toggleZoom({ x: event.clientX, y: event.clientY })
    } else {
      lastTap = { time: now, x: event.clientX, y: event.clientY }
      if (!finished.onImage && !zoomed.value) {
        close()
      }
    }
    return
  }

  if (zoomed.value) {
    return
  }

  if (Math.abs(x) > SWIPE) {
    go(index.value + (x < 0 ? 1 : -1))
  } else if (y > DISMISS) {
    close()
  }
}

function onWheel(event: WheelEvent) {
  if (!isImage.value) {
    return
  }
  event.preventDefault()
  zoomAt(scale.value * Math.exp(-event.deltaY * 0.002), { x: event.clientX, y: event.clientY })
}

function onKeydown(event: KeyboardEvent) {
  if (!stack.isTop()) {
    return
  }
  if (event.key === 'Escape') {
    event.preventDefault()
    close()
  } else if (event.key === 'ArrowLeft') {
    go(index.value - 1)
  } else if (event.key === 'ArrowRight') {
    go(index.value + 1)
  } else if (event.key === '+' || event.key === '=') {
    zoomIn()
  } else if (event.key === '-') {
    zoomOut()
  } else if (event.key === '0') {
    resetZoom()
  } else if (event.key === 'i' && hasCameraInfo.value) {
    showInfo.value = !showInfo.value
  }
}

function preload(position: number) {
  const item = media.value[position]
  if (item && !isVideo(item) && item.url) {
    const probe = new Image()
    probe.src = item.url
  }
}

watch(
  index,
  (position) => {
    natural.value = null
    resetZoom()
    pointers.clear()
    gesture = null
    dragging.value = false
    preload(position + 1)
    preload(position - 1)
  },
  { immediate: true },
)

watch(
  () => route.fullPath,
  () => dismiss(),
)

onMounted(async () => {
  restore = document.activeElement instanceof HTMLElement ? document.activeElement : null
  stack.push()
  window.addEventListener('keydown', onKeydown)
  await nextTick()
  root.value?.focus()
  if (stage.value) {
    const rect = stage.value.getBoundingClientRect()
    stageSize.value = { width: rect.width, height: rect.height }
    observer = new ResizeObserver(([entry]) => {
      if (entry) {
        stageSize.value = { width: entry.contentRect.width, height: entry.contentRect.height }
      }
    })
    observer.observe(stage.value)
  }
})

onBeforeUnmount(() => {
  observer?.disconnect()
  window.removeEventListener('keydown', onKeydown)
  stack.pop()
  restore?.focus()
})

const control = 'flex size-touch shrink-0 items-center justify-center rounded-full text-[#f5f5f7] hover:bg-white/15'
const controlActive = 'flex size-touch shrink-0 items-center justify-center rounded-full bg-[#f5f5f7] text-[#111113]'
const arrow =
  'absolute top-1/2 z-10 hidden size-12 -translate-y-1/2 items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/25 sm:flex'
</script>

<template>
  <Teleport to="body">
    <div
      v-if="post && current"
      ref="root"
      role="dialog"
      aria-modal="true"
      :aria-label="label"
      tabindex="-1"
      data-vt-overlay
      data-hero-detail
      class="fixed inset-0 z-50 flex flex-col overflow-hidden text-[#f5f5f7] outline-none"
      :style="{ backgroundColor: `rgba(5, 5, 6, ${1 - dismissProgress * 0.6})` }"
    >
      <header
        class="relative z-10 flex h-14 shrink-0 items-center gap-2 px-1.5 pt-[env(safe-area-inset-top)] transition-opacity sm:h-16 sm:gap-3 sm:pr-3 sm:pl-5"
        :class="dismissProgress > 0 ? 'opacity-0' : ''"
      >
        <button type="button" :class="control" class="sm:hidden" aria-label="Close" @click="close">
          <AppIcon name="close" :size="26" />
        </button>
        <RouterLink v-if="profile" :to="profile" class="hidden min-w-0 items-center gap-2.5 hover:opacity-80 sm:flex">
          <Avatar :src="post.account.avatar" :name="post.account.username" :size="32" />
          <span class="truncate font-semibold">{{ post.account.acct }}</span>
          <span class="shrink-0 text-[#a1a1a6]">{{ timeAgo(post.created_at, 'short') }}</span>
        </RouterLink>
        <span aria-live="polite" class="flex-1 text-center text-small font-semibold text-[#d2d2d7]">
          <template v-if="count > 1">{{ index + 1 }} of {{ count }}</template>
        </span>
        <button
          v-if="hasInfo"
          type="button"
          data-camera-info
          :class="infoOpen ? controlActive : control"
          aria-label="About this photo"
          :aria-pressed="infoOpen"
          @click="showInfo = !showInfo"
        >
          <AppIcon name="information-circle-outline" :size="24" />
        </button>
        <button
          v-if="isImage"
          type="button"
          :class="control"
          :aria-label="zoomed ? 'Fit to screen' : 'Zoom in'"
          @click="toggleZoom()"
        >
          <AppIcon :name="zoomed ? 'zoom-out' : 'zoom-in'" :size="22" />
        </button>
        <span v-else class="size-touch shrink-0 sm:hidden" />
        <button type="button" :class="control" class="hidden sm:flex" aria-label="Close" @click="close">
          <AppIcon name="close" :size="26" />
        </button>
      </header>

      <div class="flex min-h-0 flex-1">
        <div
          ref="stage"
          class="relative flex min-h-0 min-w-0 flex-1 items-center justify-center overflow-hidden select-none"
          :class="[isImage ? 'touch-none' : '', zoomed ? (dragging ? 'cursor-grabbing' : 'cursor-grab') : '']"
          @pointerdown="onPointerDown"
          @pointermove="onPointerMove"
          @pointerup="onPointerUp"
          @pointercancel="onPointerUp"
          @wheel="onWheel"
        >
          <div
            v-if="currentGif"
            :key="current.id"
            data-viewer-gif
            class="relative shrink-0"
            :class="fitted ? '' : 'size-full'"
            :style="fitted ? { width: `${fitted.width}px`, height: `${fitted.height}px` } : undefined"
          >
            <GifPlayer :media="current" :hero="`media:${current.id}`" :autoplay="!reduced" />
          </div>
          <video
            v-else-if="!isImage"
            :key="current.id"
            :src="videoSrc(current)"
            :poster="posterUrl(current)"
            :data-hero="`media:${current.id}`"
            controls
            playsinline
            class="max-h-full max-w-full"
          />
          <img
            v-else
            ref="image"
            :key="current.id"
            :src="current.url"
            :alt="description"
            :data-hero="`media:${current.id}`"
            draggable="false"
            :referrerpolicy="isKlipy(current) ? 'no-referrer' : undefined"
            class="shrink-0 object-contain will-change-transform"
            :class="fitted ? 'max-w-none' : 'max-h-full max-w-full'"
            :style="imageStyle"
            @load="onImageLoad"
            @error="fallBack($event, klipyFallback(current))"
          />
          <span
            v-if="current && !currentGif && isKlipy(current)"
            class="pointer-events-none absolute top-3 left-3 flex"
            data-viewer-klipy
          >
            <KlipyMark :placed="false" />
          </span>

          <template v-if="count > 1 && !zoomed">
            <button
              v-if="index > 0"
              type="button"
              :class="arrow"
              class="left-6"
              aria-label="Previous photo"
              @click="go(index - 1)"
            >
              <AppIcon name="chevron-back" :size="22" />
            </button>
            <button
              v-if="index < count - 1"
              type="button"
              :class="arrow"
              class="right-6"
              aria-label="Next photo"
              @click="go(index + 1)"
            >
              <AppIcon name="chevron-forward" :size="22" />
            </button>
          </template>

          <div
            v-if="zoomed"
            class="absolute bottom-7 left-1/2 z-10 flex -translate-x-1/2 items-center gap-1 rounded-full bg-[#1c1c1e]/85 p-0.5"
          >
            <button type="button" :class="control" aria-label="Zoom out" @click="zoomOut">
              <AppIcon name="remove-outline" :size="20" />
            </button>
            <span class="min-w-[52px] text-center text-small font-semibold" aria-live="polite">{{ percent }}</span>
            <button
              type="button"
              :class="control"
              aria-label="Zoom in"
              :disabled="scale >= MAX_SCALE"
              class="disabled:opacity-40"
              @click="zoomIn"
            >
              <AppIcon name="add-outline" :size="20" />
            </button>
          </div>
        </div>

        <aside
          v-if="infoOpen"
          data-camera-panel
          aria-label="About this photo"
          class="absolute inset-x-0 bottom-0 z-20 flex max-h-[62%] flex-col gap-4 overflow-y-auto rounded-t-[28px] bg-[#1c1c1e] px-5 pt-4 pb-[max(1.5rem,env(safe-area-inset-bottom))] sm:static sm:z-auto sm:mr-4 sm:mb-4 sm:max-h-none sm:w-[360px] sm:shrink-0 sm:rounded-[20px] sm:pb-5"
        >
          <div class="flex items-center justify-between">
            <h2 class="font-display text-title-sm">About this photo</h2>
            <button type="button" :class="control" class="-mr-2.5" aria-label="Close details" @click="showInfo = false">
              <AppIcon name="close" :size="22" />
            </button>
          </div>
          <template v-if="currentLicense || currentCamera">
            <section v-if="currentLicense" data-viewer-license-section class="flex flex-col gap-3">
              <h3 class="text-caption font-bold tracking-[0.06em] text-[#a1a1a6] uppercase">License</h3>
              <LicenseCard :license="currentLicense" :who="who" :credit="licenseCredit" tone="dark" />
            </section>
            <span v-if="currentLicense && currentCamera" aria-hidden="true" class="h-px shrink-0 bg-white/[0.12]" />
            <section v-if="currentCamera" class="flex flex-col gap-3">
              <h3 class="text-caption font-bold tracking-[0.06em] text-[#a1a1a6] uppercase">Camera</h3>
              <CameraDetailsCard :camera="currentCamera" tone="dark" />
            </section>
          </template>
          <p v-else class="py-4 text-small text-[#a1a1a6]">Nothing more to show for this photo.</p>
        </aside>
      </div>

      <footer
        v-if="!zoomed"
        class="relative z-10 flex shrink-0 flex-col items-center gap-3 px-5 pt-1 pb-[max(1.25rem,env(safe-area-inset-bottom))] transition-opacity sm:gap-2.5 sm:pb-[18px]"
        :class="dismissProgress > 0 ? 'opacity-0' : ''"
      >
        <div v-if="count > 1" aria-hidden="true" class="flex gap-1.5 sm:hidden">
          <span
            v-for="(item, position) in media"
            :key="item.id"
            class="size-1.5 rounded-full"
            :class="position === index ? 'bg-[#f5f5f7]' : 'bg-[#f5f5f7]/35'"
          />
        </div>

        <div v-if="description || footerLicense" class="flex min-h-touch max-w-2xl items-center justify-center gap-2.5">
          <button
            v-if="description"
            type="button"
            :aria-expanded="showAlt"
            aria-label="Alt text"
            class="flex h-[26px] shrink-0 items-center rounded-md bg-white/15 px-2 text-[11px] font-bold tracking-[0.04em] text-white hover:bg-white/25"
            @click="showAlt = !showAlt"
          >
            ALT
          </button>
          <button
            v-if="footerLicense"
            type="button"
            data-viewer-license
            :aria-label="`License: ${footerLicense.title}`"
            :aria-expanded="infoOpen"
            class="flex h-[26px] shrink-0 items-center gap-1.5 rounded-md bg-white/15 pr-2 pl-1.5 text-[11px] font-bold tracking-[0.04em] text-white hover:bg-white/25"
            @click="showInfo = !showInfo"
          >
            <LicenseMark :size="15" />
            {{ footerLicense.chip }}
          </button>
          <p v-if="description && showAlt" class="line-clamp-3 text-small text-[#d2d2d7]">{{ description }}</p>
        </div>

        <div v-if="count > 1" class="hidden justify-center gap-2.5 sm:flex">
          <button
            v-for="(item, position) in media"
            :key="item.id"
            type="button"
            :aria-label="`Photo ${position + 1}`"
            :aria-current="position === index ? 'true' : 'false'"
            class="relative size-12 overflow-hidden rounded-md"
            :class="position === index ? 'opacity-100 ring-2 ring-[#f5f5f7]' : 'opacity-45 hover:opacity-80'"
            @click="go(position)"
          >
            <img :src="cropSrc(item)" alt="" class="size-full object-cover" :style="cropStyle(item)" />
            <span v-if="isVideo(item)" class="absolute inset-0 flex items-center justify-center bg-black/30">
              <AppIcon name="play" :size="16" />
            </span>
          </button>
        </div>
      </footer>
    </div>
  </Teleport>
</template>
