<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import CollectionsCard from '@/components/every-color/cards/CollectionsCard.vue'
import ColorCard from '@/components/every-color/cards/ColorCard.vue'
import EndCard from '@/components/every-color/cards/EndCard.vue'
import FollowersCard from '@/components/every-color/cards/FollowersCard.vue'
import HashtagsCard from '@/components/every-color/cards/HashtagsCard.vue'
import HoursCard from '@/components/every-color/cards/HoursCard.vue'
import IntroCard from '@/components/every-color/cards/IntroCard.vue'
import MonthsCard from '@/components/every-color/cards/MonthsCard.vue'
import PlacesCard from '@/components/every-color/cards/PlacesCard.vue'
import ReceiptCard from '@/components/every-color/cards/ReceiptCard.vue'
import SoundCard from '@/components/every-color/cards/SoundCard.vue'
import StarterKitsCard from '@/components/every-color/cards/StarterKitsCard.vue'
import StoriesCard from '@/components/every-color/cards/StoriesCard.vue'
import TopPhotoCard from '@/components/every-color/cards/TopPhotoCard.vue'
import FeedSheet from '@/components/every-color/FeedSheet.vue'
import PosterPhoto from '@/components/every-color/PosterPhoto.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import ShareSheet from '@/components/every-color/ShareSheet.vue'
import { provideCardImages } from '@/composables/useCardImages'
import { useMotion } from '@/composables/useMotion'
import { usePosterStage } from '@/composables/usePosterStage'
import { closeSound, createSong, muteSound } from '@/lib/everyColorSong'
import type { YearReview, YearReviewPhoto } from '@/types/yearReview'
import { cardPhotos, photoSource } from '@/utils/everyColor'
import { isTyping } from '@/utils/keyboard'

const CARD_MS = 6500
const PIXEL_MS = 1900
const PHOTO_MS = 4000
const TOAST_MS = 7000
const SHARP = 3

type Sheet = 'share' | 'feed' | 'hide'

const props = defineProps<{
  story: YearReview
  name: string
  hidePhoto: (id: string) => Promise<unknown>
  unhidePhoto: (id: string) => Promise<unknown>
}>()
const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()
const { reduced } = useMotion()
const stage = usePosterStage()
provideCardImages(
  () => props.story,
  () => props.name,
)

const root = ref<HTMLElement | null>(null)
const panel = ref<HTMLElement | null>(null)
const index = ref(0)
const playing = ref(true)
const muted = ref(false)
const sharp = ref(0)
const sheets = ref<Sheet[]>([])
const busy = ref(false)
const posting = ref(false)
const toast = ref<{ text: string; undo: string | null } | null>(null)
const round = ref(0)
let timer: ReturnType<typeof setTimeout> | undefined
let toastTimer: ReturnType<typeof setTimeout> | undefined

const cards = computed(() => props.story.cards ?? [])
const card = computed(() => cards.value[index.value])
const last = computed(() => index.value >= cards.value.length - 1)
const stripes = computed(() => {
  const intro = cards.value.find((item) => item.type === 'intro')
  return intro?.type === 'intro' ? intro.stripes : []
})
const sound = cards.value.find((item) => item.type === 'sound')
const song = createSong(sound?.type === 'sound' ? sound : { colors: [], months: [] })

const hideable = computed(() => cardPhotos(card.value))
const sheet = computed(() => sheets.value.at(-1) ?? null)
const sheetTitle = computed(() => {
  switch (sheet.value) {
    case 'feed':
      return t('webui.every_color.share.feed')
    case 'hide':
      return t('webui.every_color.player.hide')
    default:
      return t('webui.every_color.share.sheet')
  }
})

function arm() {
  clearTimeout(timer)
  if (!playing.value || sheet.value || reduced.value || !card.value) {
    return
  }
  if (card.value.type === 'top_photo') {
    timer = setTimeout(
      () => {
        if (sharp.value < SHARP) {
          sharp.value += 1
          arm()
        } else {
          go(index.value + 1)
        }
      },
      sharp.value < SHARP ? PIXEL_MS : PHOTO_MS,
    )
    return
  }
  if (!last.value) {
    timer = setTimeout(() => go(index.value + 1), CARD_MS)
  }
}

function go(to: number) {
  const target = Math.max(0, Math.min(cards.value.length - 1, to))
  if (target !== index.value) {
    sharp.value = 0
    index.value = target
  }
  song.section(target)
  arm()
}

function reveal(step: number) {
  sharp.value = step
  arm()
}

function play() {
  playing.value = true
  song.start()
  arm()
}

function pause() {
  playing.value = false
  song.stop()
  clearTimeout(timer)
}

function toggleSound() {
  muted.value = !muted.value
  muteSound(muted.value)
}

function again() {
  round.value += 1
  go(0)
  play()
}

function say(text: string, undo: string | null = null) {
  clearTimeout(toastTimer)
  toast.value = { text, undo }
  toastTimer = setTimeout(() => {
    toast.value = null
  }, TOAST_MS)
}

async function change(run: () => Promise<unknown>, done: () => void) {
  if (busy.value) {
    return
  }
  const type = card.value?.type
  busy.value = true
  clearTimeout(timer)
  try {
    await run()
    const same = cards.value.findIndex((item) => item.type === type)
    index.value = same === -1 ? Math.min(index.value, cards.value.length - 1) : same
    done()
  } catch {
    say(t('webui.every_color.player.failed'))
  } finally {
    busy.value = false
    arm()
  }
}

function hide(photo: YearReviewPhoto) {
  sheets.value = []
  void change(
    () => props.hidePhoto(photo.id),
    () => say(t('webui.every_color.player.hidden'), photo.id),
  )
}

function undo() {
  const id = toast.value?.undo
  toast.value = null
  if (id) {
    void change(
      () => props.unhidePhoto(id),
      () => undefined,
    )
  }
}

function open(next: Sheet) {
  if (next === 'hide' && hideable.value.length === 1) {
    hide(hideable.value[0])
    return
  }
  if (card.value?.type === 'top_photo') {
    sharp.value = SHARP
  }
  sheets.value = [...sheets.value, next]
  clearTimeout(timer)
  void nextTick(() => panel.value?.focus({ preventScroll: true }))
}

function back() {
  if (posting.value) {
    return
  }
  sheets.value = sheets.value.slice(0, -1)
  if (sheet.value) {
    void nextTick(() => panel.value?.focus({ preventScroll: true }))
    return
  }
  arm()
  void nextTick(() => root.value?.focus({ preventScroll: true }))
}

function hideLabel(photo: YearReviewPhoto, position: number): string {
  return photo.description
    ? t('webui.every_color.player.hide_photo', { alt: photo.description })
    : t('webui.every_color.player.hide_photo_number', { number: position + 1 })
}

function keepFocus(event: KeyboardEvent) {
  const items = [...(panel.value?.querySelectorAll<HTMLElement>('button, textarea, select, a[href]') ?? [])].filter(
    (item) => !item.matches(':disabled'),
  )
  const edge = event.shiftKey ? items[0] : items.at(-1)
  const outside = !(event.target instanceof Node) || !panel.value?.contains(event.target)
  if (outside || event.target === edge || event.target === panel.value) {
    event.preventDefault()
    const next = event.shiftKey ? items.at(-1) : items[0]
    next?.focus()
  }
}

function onKey(event: KeyboardEvent) {
  if (event.key === 'Tab' && sheet.value) {
    keepFocus(event)
    return
  }
  if (isTyping(event.target) || event.metaKey || event.ctrlKey || event.altKey) {
    return
  }
  if (event.key === 'Escape') {
    if (sheet.value) {
      back()
    } else {
      emit('close')
    }
    return
  }
  if (sheet.value) {
    return
  }
  if (event.key === 'ArrowRight') {
    go(index.value + 1)
  } else if (event.key === 'ArrowLeft') {
    go(index.value - 1)
  } else if (event.key === ' ' && !(event.target instanceof HTMLButtonElement)) {
    event.preventDefault()
    if (playing.value) {
      pause()
    } else {
      play()
    }
  }
}

function onVisibility() {
  if (document.hidden && playing.value) {
    pause()
  }
}

watch(
  () => cards.value[index.value + 1],
  (next) => {
    for (const photo of cardPhotos(next)) {
      new Image().src = photoSource(photo)
    }
  },
  { immediate: true },
)

watch(reduced, arm)

onMounted(() => {
  window.addEventListener('keydown', onKey)
  document.addEventListener('visibilitychange', onVisibility)
  muteSound(false)
  play()
  void nextTick(() => root.value?.focus({ preventScroll: true }))
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
  document.removeEventListener('visibilitychange', onVisibility)
  clearTimeout(timer)
  clearTimeout(toastTimer)
  song.stop()
  closeSound()
})

const chip = 'flex h-12 items-center justify-center'
</script>

<template>
  <main
    ref="root"
    tabindex="-1"
    class="absolute inset-0 text-black outline-none"
    :aria-label="t('webui.every_color.title', { year: story.year })"
  >
    <button
      type="button"
      tabindex="-1"
      :aria-label="t('webui.every_color.player.previous')"
      class="absolute top-20 bottom-0 left-0 z-[5] w-[28%] focus-visible:outline-none"
      @click="go(index - 1)"
    />
    <button
      type="button"
      tabindex="-1"
      :aria-label="t('webui.every_color.player.next')"
      class="absolute top-20 right-0 bottom-0 z-[5] w-[72%] focus-visible:outline-none"
      @click="go(index + 1)"
    />

    <div
      v-if="card"
      :key="`${round}-${card.type}`"
      role="group"
      :aria-label="t('webui.every_color.player.card', { number: index + 1, total: cards.length })"
      :data-every-color-card="card.type"
    >
      <IntroCard v-if="card.type === 'intro'" :card="card" />
      <ColorCard v-else-if="card.type === 'color'" :card="card" />
      <MonthsCard v-else-if="card.type === 'months'" :card="card" />
      <TopPhotoCard v-else-if="card.type === 'top_photo'" :card="card" :step="sharp" @reveal="reveal" />
      <HashtagsCard v-else-if="card.type === 'hashtags'" :card="card" />
      <PlacesCard v-else-if="card.type === 'places'" :card="card" />
      <HoursCard v-else-if="card.type === 'hours'" :card="card" />
      <StoriesCard v-else-if="card.type === 'stories'" :card="card" :stripes="stripes" />
      <CollectionsCard v-else-if="card.type === 'collections'" :card="card" />
      <StarterKitsCard v-else-if="card.type === 'starter_kits'" :card="card" />
      <FollowersCard v-else-if="card.type === 'followers'" :card="card" />
      <SoundCard v-else-if="card.type === 'sound'" :card="card" />
      <ReceiptCard v-else-if="card.type === 'receipt'" :card="card" :stripes="stripes" :name="name" />
      <EndCard
        v-else-if="card.type === 'share'"
        :card="card"
        :stripes="stripes"
        :name="name"
        :year="story.year"
        @again="again"
        @feed="open('feed')"
      />
    </div>

    <header class="absolute inset-x-0 top-0 z-[7]">
      <div class="flex bg-white">
        <button
          v-for="(item, position) in cards"
          :key="item.type"
          type="button"
          :aria-label="t('webui.every_color.player.card', { number: position + 1, total: cards.length })"
          :aria-current="position === index ? 'step' : undefined"
          class="h-3.5 min-w-0 flex-1 border-r-2 border-white last:border-r-0"
          :class="position <= index ? 'bg-black' : 'bg-[#c9c9c9]'"
          @click="go(position)"
        />
      </div>
      <div class="flex justify-between gap-2">
        <p class="h-12 min-w-0 truncate bg-white pr-4 pl-5 text-[24px] leading-[48px]">
          {{ t('webui.every_color.player.name', { name, year: story.year }) }}
        </p>
        <div class="flex shrink-0">
          <button
            v-if="card && card.type !== 'share'"
            type="button"
            class="bg-white px-5 text-[24px]"
            :class="chip"
            :disabled="busy"
            data-every-color-share
            @click="open('share')"
          >
            {{ t('webui.every_color.share.button') }}
          </button>
          <button
            type="button"
            :aria-label="muted ? t('webui.every_color.player.sound_on') : t('webui.every_color.player.sound_off')"
            class="w-12 bg-black text-white"
            :class="chip"
            data-every-color-sound
            @click="toggleSound"
          >
            <AppIcon :name="muted ? 'volume-mute-outline' : 'volume-high-outline'" :size="24" />
          </button>
          <button
            type="button"
            :aria-label="playing ? t('webui.every_color.pause') : t('webui.every_color.play')"
            class="w-12 bg-black text-white"
            :class="chip"
            data-every-color-toggle
            @click="playing ? pause() : play()"
          >
            <AppIcon :name="playing ? 'pause' : 'play'" :size="22" />
          </button>
          <button
            type="button"
            :aria-label="t('webui.every_color.close')"
            class="w-12 bg-black text-white"
            :class="chip"
            data-every-color-close
            @click="emit('close')"
          >
            <AppIcon name="close" :size="26" />
          </button>
        </div>
      </div>
      <div v-if="toast" role="status" class="flex pt-3" data-every-color-toast>
        <p class="h-12 bg-white pr-4 pl-5 text-[24px] leading-[48px]">{{ toast.text }}</p>
        <button
          v-if="toast.undo"
          type="button"
          class="bg-black px-5 text-[22px] text-white"
          :class="chip"
          @click="undo"
        >
          {{ t('webui.every_color.player.undo') }}
        </button>
      </div>
    </header>

    <div
      v-if="sheet && card"
      ref="panel"
      role="dialog"
      aria-modal="true"
      tabindex="-1"
      :aria-label="sheetTitle"
      class="absolute inset-0 z-[9] bg-[#ffd23f] outline-none"
      :data-every-color-sheet="sheet"
    >
      <ShareSheet
        v-if="sheet === 'share'"
        :card="card"
        :photos="hideable.length"
        @feed="open('feed')"
        @hide="open('hide')"
      />
      <FeedSheet v-else-if="sheet === 'feed'" :cards="cards" :year="story.year" @busy="posting = $event" />
      <div
        v-else
        class="absolute inset-0 flex flex-col gap-[26px] px-10 pt-[72px] pb-8 poster-tall:gap-[18px] poster-tall:px-5 poster-tall:pb-6"
        data-every-color-chooser
      >
        <div
          class="grid min-h-0 flex-1 auto-rows-fr gap-3"
          :style="{ gridTemplateColumns: `repeat(${stage.tall ? 2 : hideable.length}, minmax(0, 1fr))` }"
        >
          <button
            v-for="(photo, position) in hideable"
            :key="photo.id"
            type="button"
            :aria-label="hideLabel(photo, position)"
            class="min-h-0 min-w-0 overflow-hidden bg-black poster-tall:last:odd:col-span-full"
            @click="hide(photo)"
          >
            <PosterPhoto :photo="{ ...photo, description: '' }" />
          </button>
        </div>
        <PosterText
          :text="t('webui.every_color.player.hide_which')"
          :lines="1"
          :tall-lines="2"
          class="text-[min(13cqw,22cqh)] poster-tall:text-[min(21cqw,10cqh)]"
        />
        <p class="poster-copy">{{ t('webui.every_color.player.hide_text') }}</p>
      </div>
      <div class="absolute inset-x-0 top-0 z-[2] flex justify-between bg-[#ffd23f]">
        <p class="h-12 min-w-0 truncate bg-white pr-4 pl-5 text-[24px] leading-[48px]">{{ sheetTitle }}</p>
        <button
          type="button"
          class="bg-black px-5 text-[22px] text-white disabled:opacity-40"
          :class="chip"
          :disabled="posting"
          data-every-color-back
          @click="back"
        >
          {{ sheets.length > 1 ? t('webui.every_color.player.back') : t('webui.every_color.close') }}
        </button>
      </div>
    </div>
  </main>
</template>
