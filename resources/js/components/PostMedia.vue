<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import AlbumVideo from '@/components/AlbumVideo.vue'
import AltTextPanel from '@/components/AltTextPanel.vue'
import AppIcon from '@/components/AppIcon.vue'
import CameraDetailsCard from '@/components/camera/CameraDetailsCard.vue'
import EmojiText from '@/components/EmojiText.vue'
import GifPlayer from '@/components/GifPlayer.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import LicenseCard from '@/components/license/LicenseCard.vue'
import LicenseMark from '@/components/license/LicenseMark.vue'
import { useCameraView } from '@/composables/useCameraView'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { useLicenseView } from '@/composables/useLicenseView'
import { hasAspect, measureMedia, mediaAspect } from '@/composables/useMediaAspect'
import { useMediaFit } from '@/composables/useMediaFit'
import { useMediaViewer } from '@/composables/useMediaViewer'
import { motionReduced } from '@/composables/useMotion'
import { cropStyle } from '@/lib/focus'
import type { MediaAttachment, Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { cameraLine, cameraSubtitle, cameraTitle, hasCamera } from '@/utils/camera'
import { fallBack, isKlipy, klipyFallback } from '@/utils/klipy'
import { creditLine, openLicenseOf } from '@/utils/licenses'
import { frameAspect, isGif, isVideo, posterUrl, videoSrc } from '@/utils/media'

defineOptions({ inheritAttrs: false })

const props = withDefaults(
  defineProps<{
    status: Status
    rounded?: string
    fill?: boolean
    minAspect?: number
    filterLabel?: string | null
  }>(),
  {
    rounded: 'rounded-md',
    fill: false,
    minAspect: undefined,
    filterLabel: null,
  },
)

const emit = defineEmits<{
  index: [position: number]
}>()

const { fit } = useMediaFit()
const { settings } = useFeedSettings()
const viewer = useMediaViewer()
const { style: cameraStyle } = useCameraView()
const { view: licenseView } = useLicenseView()

const index = ref(0)
const revealed = ref(false)
const altOpen = ref<string | null>(null)
const cameraOpen = ref<string | null>(null)
const licenseOpen = ref<string | null>(null)
const hud = ref(false)
const track = ref<HTMLElement | null>(null)
const loaded = ref<Record<string, true>>({})
let frame = 0

const media = computed(() => props.status.media_attachments ?? [])
const count = computed(() => media.value.length)
const warned = computed(() => !!props.status.spoiler_text?.trim())
const hidden = computed(
  () =>
    !revealed.value &&
    (!!props.filterLabel || (!!props.status.sensitive && (settings.value.blurSensitive || warned.value))),
)
const cover = computed(() => (media.value[0] ? placeholder(media.value[0]) : null))
const mode = computed(() => (props.fill ? 'fill' : fit.value))
const aspect = computed(() => {
  const base = frameAspect(media.value.map(mediaAspect), fit.value)
  return props.minAspect ? Math.max(base, props.minAspect) : base
})
const frameStyle = computed(() =>
  props.fill
    ? undefined
    : {
        aspectRatio: String(aspect.value),
        maxHeight: fit.value === 'shape' ? '80dvh' : undefined,
      },
)
const who = computed(() => (props.status.reblog ?? props.status).account.username)
const openLicense = computed(() => {
  const item = media.value.find((entry) => entry.id === licenseOpen.value)
  const info = item ? chipLicense(item) : null
  return item && info ? { id: item.id, info, credit: creditLine(props.status, item, info) } : null
})
const popoverOpen = computed(() => !!cameraOpen.value || !!licenseOpen.value)
const objectClass = computed(() => (mode.value === 'crop' ? 'object-cover' : 'object-contain'))
const settled = computed(() => {
  const current = media.value[index.value]
  return !hidden.value && !!current && (!isVideo(current) || isGif(current)) && !!loaded.value[current.id]
})

function markLoaded(item: MediaAttachment) {
  loaded.value = { ...loaded.value, [item.id]: true }
}

watch(
  [media, mode],
  ([items, current]) => {
    const needed = current === 'shape' ? items : items.slice(0, 1)
    needed.forEach((item) => measureMedia(item))
  },
  { immediate: true },
)

function placeholder(item: MediaAttachment): string | null {
  return blurhashUrl(item.blurhash, mediaAspect(item))
}

function needsFill(item: MediaAttachment): boolean {
  if (isVideo(item) && !isGif(item)) {
    return false
  }
  if (mode.value === 'fill') {
    return !!fillSrc(item)
  }
  const filled = mode.value === 'fit' || (mode.value === 'shape' && !!props.minAspect)
  return filled && (!hasAspect(item) || Math.abs(mediaAspect(item) - aspect.value) > 0.01)
}

function fillSrc(item: MediaAttachment): string | null {
  return (isGif(item) ? item.preview_url : item.url) || null
}

function altText(item: MediaAttachment): string {
  return settings.value.altBadges && (!isVideo(item) || isGif(item)) ? (item.description ?? '').trim() : ''
}

function toggleAlt(item: MediaAttachment) {
  altOpen.value = altOpen.value === item.id ? null : item.id
  cameraOpen.value = null
  licenseOpen.value = null
}

function cameraOf(item: MediaAttachment) {
  const chip = cameraStyle.value === 'badge' || cameraStyle.value === 'overlay'
  return chip && !isVideo(item) && hasCamera(item.camera) ? item.camera : null
}

function toggleCamera(item: MediaAttachment) {
  if (cameraStyle.value === 'overlay') {
    hud.value = !hud.value
    return
  }
  cameraOpen.value = cameraOpen.value === item.id ? null : item.id
  altOpen.value = null
  licenseOpen.value = null
}

function chipLicense(item: MediaAttachment) {
  return licenseView.value === 'photo' && (!isVideo(item) || isGif(item)) ? openLicenseOf(item) : null
}

function toggleLicense(item: MediaAttachment) {
  licenseOpen.value = licenseOpen.value === item.id ? null : item.id
  altOpen.value = null
  cameraOpen.value = null
}

function cameraPressed(item: MediaAttachment): boolean {
  return cameraStyle.value === 'overlay' ? hud.value : cameraOpen.value === item.id
}

function isClip(item?: MediaAttachment): boolean {
  return isVideo(item) && !isGif(item)
}

function viewLabel(position: number): string {
  return count.value > 1 ? `View photo ${position + 1} of ${count.value} full size` : 'View photo full size'
}

function onScroll() {
  cancelAnimationFrame(frame)
  frame = requestAnimationFrame(() => {
    const el = track.value
    if (!el || el.clientWidth === 0) {
      return
    }
    index.value = Math.min(count.value - 1, Math.max(0, Math.round(Math.abs(el.scrollLeft) / el.clientWidth)))
  })
}

function go(position: number, instant = false) {
  const el = track.value
  const target = Math.min(count.value - 1, Math.max(0, position))
  if (!el) {
    index.value = target
    return
  }
  const reduced = instant || motionReduced()
  const direction = getComputedStyle(el).direction === 'rtl' ? -1 : 1
  el.scrollTo({ left: direction * target * el.clientWidth, behavior: reduced ? 'auto' : 'smooth' })
  index.value = target
}

watch(index, (position) => {
  cameraOpen.value = null
  licenseOpen.value = null
  emit('index', position)
})

watch(viewer.status, (now, before) => {
  if (!now && before?.id === (props.status.reblog ?? props.status).id && viewer.index.value !== index.value) {
    go(viewer.index.value, true)
  }
})

function heroKey(item: MediaAttachment, position: number): string {
  return position === 0 ? `media:${item.id} post:${(props.status.reblog ?? props.status).id}` : `media:${item.id}`
}

onBeforeUnmount(() => cancelAnimationFrame(frame))
</script>

<template>
  <div
    v-if="count > 0"
    v-bind="$attrs"
    class="@container relative w-full overflow-hidden"
    :class="[rounded, fill ? 'h-full' : '', settled ? '' : 'bg-tile']"
    :style="frameStyle"
  >
    <div
      v-if="!hidden"
      ref="track"
      class="absolute inset-0 flex snap-x snap-mandatory [scrollbar-width:none] overflow-x-auto overflow-y-hidden overscroll-x-contain [&::-webkit-scrollbar]:hidden"
      @scroll.passive="onScroll"
    >
      <div
        v-for="(item, position) in media"
        :key="item.id"
        class="relative h-full w-full shrink-0 snap-center snap-always overflow-hidden"
        :class="isVideo(item) && !isGif(item) ? 'bg-black' : ''"
        :aria-hidden="position !== index"
      >
        <template v-if="needsFill(item)">
          <img
            v-if="placeholder(item) && !loaded[item.id]"
            :src="placeholder(item) ?? undefined"
            alt=""
            aria-hidden="true"
            class="absolute inset-0 size-full object-cover"
          />
          <img
            :src="fillSrc(item) ?? undefined"
            alt=""
            aria-hidden="true"
            loading="lazy"
            decoding="async"
            class="absolute inset-0 size-full scale-125 object-cover blur-2xl saturate-[1.15]"
          />
          <span v-if="mode === 'fill'" aria-hidden="true" class="absolute inset-0 bg-black/20" />
        </template>
        <GifPlayer
          v-if="isGif(item)"
          :media="item"
          :fit="mode === 'crop' ? 'cover' : 'contain'"
          :hero="heroKey(item, position)"
          :open-label="viewLabel(position)"
          :active="position === index"
          :held="!!viewer.status.value"
          :focusable="position === index"
          @open="viewer.open(status, position)"
          @loaded="markLoaded(item)"
        >
          <template #chips>
            <button
              v-if="altText(item)"
              type="button"
              :aria-expanded="altOpen === item.id"
              :aria-controls="`alt-${status.id}-${item.id}`"
              :aria-label="altOpen === item.id ? 'Hide description' : 'Show description'"
              :tabindex="position === index ? 0 : -1"
              class="flex h-[22px] items-center rounded-md px-1.5 text-[11px] font-bold tracking-[0.04em]"
              :class="altOpen === item.id ? 'bg-white text-black' : 'bg-black/65 text-white hover:bg-black/80'"
              @click="toggleAlt(item)"
            >
              ALT
            </button>
            <button
              v-if="chipLicense(item)"
              type="button"
              data-license-chip
              :aria-expanded="licenseOpen === item.id"
              :aria-controls="`license-${status.id}-${item.id}`"
              :aria-label="`License: ${chipLicense(item)?.title}`"
              :tabindex="position === index ? 0 : -1"
              class="flex h-[22px] items-center gap-1 rounded-md pr-1.5 pl-1"
              :class="licenseOpen === item.id ? 'bg-white text-black' : 'bg-black/65 text-white hover:bg-black/80'"
              @click="toggleLicense(item)"
            >
              <LicenseMark :size="14" />
              <span class="text-[11px] font-bold tracking-[0.04em]">{{ chipLicense(item)?.chip }}</span>
            </button>
          </template>
        </GifPlayer>
        <AlbumVideo
          v-else-if="isVideo(item) && count > 1"
          :media="item"
          :hero="heroKey(item, position)"
          :active="position === index"
          :held="!!viewer.status.value"
          @open="viewer.open(status, position)"
        />
        <video
          v-else-if="isVideo(item)"
          :src="videoSrc(item)"
          :poster="posterUrl(item)"
          :data-hero="heroKey(item, position)"
          controls
          playsinline
          preload="metadata"
          class="absolute inset-0 size-full object-contain"
        />
        <span v-if="isVideo(item) && !isGif(item) && isKlipy(item)" class="absolute top-2.5 left-2.5 flex">
          <KlipyMark :placed="false" />
        </span>
        <template v-else-if="!isVideo(item)">
          <img
            v-if="placeholder(item) && !loaded[item.id]"
            :src="placeholder(item) ?? undefined"
            alt=""
            aria-hidden="true"
            class="absolute inset-0 size-full"
            :class="objectClass"
            :style="mode === 'crop' ? cropStyle(item) : undefined"
          />
          <img
            :src="item.url"
            :alt="item.description ?? ''"
            :data-hero="heroKey(item, position)"
            loading="lazy"
            decoding="async"
            :referrerpolicy="isKlipy(item) ? 'no-referrer' : undefined"
            class="absolute inset-0 size-full"
            :class="objectClass"
            :style="mode === 'crop' ? cropStyle(item) : undefined"
            @load="markLoaded(item)"
            @error="fallBack($event, klipyFallback(item))"
          />
          <button
            type="button"
            class="absolute inset-0 cursor-zoom-in"
            :aria-label="viewLabel(position)"
            :tabindex="position === index ? 0 : -1"
            @click="viewer.open(status, position)"
          />
          <div
            v-if="cameraOf(item) && cameraStyle === 'overlay' && hud"
            data-camera-overlay
            class="pointer-events-none absolute inset-x-0 bottom-0 flex flex-col gap-2 bg-linear-to-b from-transparent to-black/70 px-3.5 pt-14 pb-11 text-white @md:flex-row @md:items-end @md:justify-between @md:gap-4"
          >
            <span class="flex min-w-0 flex-col">
              <span class="truncate text-[14px] font-bold">{{ cameraTitle(item.camera ?? {}) }}</span>
              <span v-if="cameraSubtitle(item.camera ?? {})" class="truncate text-caption opacity-80">
                {{ cameraSubtitle(item.camera ?? {}) }}
              </span>
            </span>
            <span class="flex shrink-0 gap-3 text-[13px] font-bold tabular-nums">
              <span v-for="value in cameraLine(item.camera ?? {})" :key="value">{{ value }}</span>
            </span>
          </div>
          <div
            v-if="cameraOf(item) && cameraOpen === item.id"
            :id="`camera-${status.id}-${item.id}`"
            data-camera-popover
            class="absolute bottom-11 left-2.5 max-h-[calc(100%-4rem)] w-[min(340px,calc(100%-1.25rem))] overflow-y-auto rounded-2xl bg-surface p-4 shadow-dock"
          >
            <CameraDetailsCard :camera="item.camera ?? {}" />
          </div>
          <div
            v-if="altText(item) || cameraOf(item) || chipLicense(item) || isKlipy(item)"
            class="absolute bottom-2.5 left-2.5 flex gap-1.5"
          >
            <KlipyMark v-if="isKlipy(item)" :placed="false" class="self-center" />
            <button
              v-if="altText(item)"
              type="button"
              :aria-expanded="altOpen === item.id"
              :aria-controls="`alt-${status.id}-${item.id}`"
              :aria-label="altOpen === item.id ? 'Hide description' : 'Show description'"
              :tabindex="position === index ? 0 : -1"
              class="flex h-[22px] items-center rounded-md px-1.5 text-[11px] font-bold tracking-[0.04em]"
              :class="altOpen === item.id ? 'bg-white text-black' : 'bg-black/65 text-white hover:bg-black/80'"
              @click="toggleAlt(item)"
            >
              ALT
            </button>
            <button
              v-if="cameraOf(item)"
              type="button"
              data-camera-chip
              :aria-pressed="cameraStyle === 'overlay' ? hud : undefined"
              :aria-expanded="cameraStyle === 'badge' ? cameraOpen === item.id : undefined"
              :aria-controls="cameraStyle === 'badge' ? `camera-${status.id}-${item.id}` : undefined"
              :aria-label="cameraPressed(item) ? 'Hide camera details' : 'Show camera details'"
              :tabindex="position === index ? 0 : -1"
              class="flex h-[22px] items-center rounded-md px-1.5"
              :class="cameraPressed(item) ? 'bg-white text-black' : 'bg-black/65 text-white hover:bg-black/80'"
              @click="toggleCamera(item)"
            >
              <AppIcon name="camera-outline" :size="14" />
            </button>
            <button
              v-if="chipLicense(item)"
              type="button"
              data-license-chip
              :aria-expanded="licenseOpen === item.id"
              :aria-controls="`license-${status.id}-${item.id}`"
              :aria-label="`License: ${chipLicense(item)?.title}`"
              :tabindex="position === index ? 0 : -1"
              class="flex h-[22px] items-center gap-1 rounded-md pr-1.5 pl-1"
              :class="licenseOpen === item.id ? 'bg-white text-black' : 'bg-black/65 text-white hover:bg-black/80'"
              @click="toggleLicense(item)"
            >
              <LicenseMark :size="14" />
              <span class="text-[11px] font-bold tracking-[0.04em]">{{ chipLicense(item)?.chip }}</span>
            </button>
          </div>
        </template>
        <div
          v-if="openLicense && openLicense.id === item.id"
          :id="`license-${status.id}-${item.id}`"
          data-license-popover
          class="absolute bottom-11 left-2.5 max-h-[calc(100%-4rem)] w-[min(340px,calc(100%-1.25rem))] overflow-y-auto rounded-2xl bg-surface p-4 shadow-dock"
        >
          <LicenseCard :license="openLicense.info" :who="who" :credit="openLicense.credit" />
        </div>
        <AltTextPanel
          v-if="altText(item) && altOpen === item.id"
          :id="`alt-${status.id}-${item.id}`"
          :status="status"
          :media-id="item.id"
          :text="altText(item)"
        />
      </div>
    </div>

    <button
      v-else
      type="button"
      class="absolute inset-0 flex flex-col items-center justify-center gap-2 overflow-hidden"
      :class="cover ? 'text-white/80' : 'text-mute'"
      @click="revealed = true"
    >
      <img v-if="cover" :src="cover" alt="" aria-hidden="true" class="absolute inset-0 size-full object-cover" />
      <span v-if="cover" aria-hidden="true" class="absolute inset-0 bg-black/35" />
      <AppIcon name="eye-off-outline" :size="28" class="relative" />
      <span class="relative text-label" :class="cover ? 'text-white' : 'text-ink'">
        {{ filterLabel ? 'Filtered' : 'Sensitive content' }}
      </span>
      <span class="relative max-w-[80%] text-small text-pretty">
        <template v-if="filterLabel">{{ filterLabel }}</template>
        <EmojiText v-else-if="status.spoiler_text" :text="status.spoiler_text" :emojis="status.emojis" />
        <template v-else>Select to show</template>
      </span>
    </button>

    <template v-if="count > 1 && !hidden">
      <span
        class="pointer-events-none absolute top-2.5 right-2.5 rounded-full bg-black/60 px-2 py-0.5 text-caption font-semibold text-white"
      >
        {{ index + 1 }}/{{ count }}
      </span>
      <button
        v-if="index > 0 && !popoverOpen"
        type="button"
        aria-label="Previous"
        class="absolute top-1/2 left-2 flex size-touch -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white"
        @click="go(index - 1)"
      >
        <AppIcon name="chevron-back" :size="20" />
      </button>
      <button
        v-if="index < count - 1 && !popoverOpen"
        type="button"
        aria-label="Next"
        class="absolute top-1/2 right-2 flex size-touch -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white"
        @click="go(index + 1)"
      >
        <AppIcon name="chevron-forward" :size="20" />
      </button>
      <div
        v-if="fill && !isClip(media[index])"
        aria-hidden="true"
        class="pointer-events-none absolute bottom-2.5 left-1/2 flex -translate-x-1/2 gap-[5px] rounded-full bg-black/25 px-1.5 py-1"
      >
        <span
          v-for="(item, position) in media"
          :key="item.id"
          class="size-1.5 rounded-full"
          :class="position === index ? 'bg-white' : 'bg-white/50'"
        />
      </div>
    </template>
  </div>

  <div
    v-if="count > 1 && !fill && !hidden"
    aria-hidden="true"
    class="mt-2.5 flex h-2.5 items-center justify-center gap-[5px]"
    data-media-dots
  >
    <span
      v-for="(item, position) in media"
      :key="item.id"
      class="flex shrink-0 items-center justify-center"
      :class="position === index ? 'text-accent' : 'text-edge'"
    >
      <AppIcon v-if="isClip(item)" name="play" :size="10" />
      <span v-else class="size-1.5 rounded-full bg-current" />
    </span>
  </div>
</template>
