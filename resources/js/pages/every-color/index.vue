<script setup lang="ts">
import '@fontsource/sofia-sans-extra-condensed/700.css'
import '@fontsource/sofia-sans-extra-condensed/900.css'
import '../../../css/every-color.css'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import EveryColorOpening, { type OpeningView } from '@/components/every-color/EveryColorOpening.vue'
import EveryColorStory from '@/components/every-color/EveryColorStory.vue'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { providePosterStage } from '@/composables/usePosterStage'
import { useSession } from '@/composables/useSession'
import { isBuilding, useYearReview, useYearReviewConfig } from '@/composables/useYearReview'
import { wakeSound } from '@/lib/everyColorSong'
import { getErrorStatus } from '@/lib/http'

const FIRST_YEAR = 2026
const FILL_PER_SECOND = 60
const BUILD_PER_SECOND = 35
const UPDATE_AFTER_MS = 12 * 60 * 60_000
const RECHECK_AFTER_MS = 60_000

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { user } = useSession()
const { enabled, openYear, isLoading: configLoading } = useYearReviewConfig()

const stageRoot = ref<HTMLElement | null>(null)
providePosterStage(stageRoot)

const year = computed(() => {
  const asked = Number(Array.isArray(route.params.year) ? route.params.year[0] : route.params.year)
  if (asked) {
    return asked
  }
  return configLoading.value ? null : (openYear.value ?? new Date().getFullYear() - 1)
})
const label = computed(() => year.value ?? new Date().getFullYear())

useDocumentTitle(() => t('webui.every_color.title', { year: label.value }))

const { query, build, hide, unhide } = useYearReview(year)
const story = computed(() => query.data.value ?? null)

const playing = ref(false)
const asked = ref(false)
const waiting = ref(false)
const progress = ref(0)
let frame = 0
let previous = 0

const building = computed(() => asked.value || isBuilding(story.value?.state))
const photos = computed(() => story.value?.totals?.photos ?? 0)
const over = computed(() => new Date().getFullYear() > label.value)
const stripes = computed(() => {
  const intro = story.value?.cards?.[0]
  return intro?.type === 'intro' ? intro.stripes : []
})
const canUpdate = computed(() => {
  const built = Date.parse(story.value?.built_at ?? '')
  return openYear.value === year.value && !over.value && Date.now() - built > UPDATE_AFTER_MS
})

const view = computed<OpeningView>(() => {
  if (building.value || waiting.value) {
    return 'building'
  }
  if (build.isError.value) {
    const status = getErrorStatus(build.error.value)
    return status === 429 ? 'busy' : status === null ? 'offline' : 'failed'
  }
  if (query.isError.value) {
    const status = getErrorStatus(query.error.value)
    if (status === 404) {
      if (!enabled.value) {
        return 'off'
      }
      return label.value >= FIRST_YEAR && over.value ? 'closed' : 'not_open'
    }
    return status === null ? 'offline' : 'failed'
  }
  switch (story.value?.state) {
    case 'none':
      return 'start'
    case 'ready':
      return 'ready'
    case 'too_few':
      return over.value ? 'few_late' : 'few'
    case 'failed':
      return 'failed'
    default:
      return 'loading'
  }
})

function tick(now: number) {
  const seconds = Math.min(0.1, (now - previous) / 1000)
  previous = now
  const done = !building.value && story.value?.state === 'ready'
  const target = done ? 100 : Math.max(2, Math.min(99, story.value?.progress ?? 0))
  progress.value = Math.min(target, progress.value + seconds * (done ? FILL_PER_SECOND : BUILD_PER_SECOND))

  if (!building.value && !done) {
    stop()
    return
  }
  if (done && progress.value >= 100) {
    const play = waiting.value
    stop()
    playing.value = play && !document.hidden
    return
  }
  frame = requestAnimationFrame(tick)
}

function fill() {
  if (!frame) {
    previous = performance.now()
    frame = requestAnimationFrame(tick)
  }
}

function stop() {
  cancelAnimationFrame(frame)
  frame = 0
  waiting.value = false
}

function request(onError: () => void) {
  asked.value = true
  build.mutate(undefined, {
    onError,
    onSettled: () => {
      asked.value = false
    },
  })
}

function start() {
  wakeSound()
  progress.value = 0
  waiting.value = true
  request(stop)
  fill()
}

function act() {
  switch (view.value) {
    case 'start':
    case 'failed':
    case 'busy':
      if (query.isError.value) {
        void query.refetch()
      } else {
        start()
      }
      break
    case 'offline':
      build.reset()
      void query.refetch()
      break
    case 'ready':
      wakeSound()
      playing.value = true
      break
    case 'few':
    case 'few_late':
      void router.push({ name: 'compose' })
      break
    default:
      leave()
  }
}

function leave() {
  if (typeof router.options.history.state.back === 'string') {
    router.back()
    return
  }
  void router.push({ name: 'home' })
}

watch(building, (value) => {
  if (value) {
    fill()
  }
})

const stale = computed(
  () =>
    story.value?.state === 'too_few' &&
    openYear.value === year.value &&
    Date.now() - Date.parse(story.value.built_at ?? '') > RECHECK_AFTER_MS,
)
const stopChecking = watch(
  stale,
  (value) => {
    if (value) {
      request(() => build.reset())
      void Promise.resolve().then(() => stopChecking())
    }
  },
  { immediate: true },
)

onBeforeUnmount(stop)
</script>

<template>
  <div
    ref="stageRoot"
    class="fixed inset-0 z-40 overflow-hidden bg-white font-poster font-bold select-none [container:every-color/size] [&_button]:cursor-pointer"
  >
    <EveryColorStory
      v-if="playing && story?.cards"
      :story="story"
      :name="user?.username ?? ''"
      :hide-photo="hide.mutateAsync"
      :unhide-photo="unhide.mutateAsync"
      @close="leave"
    />
    <EveryColorOpening
      v-else
      :view="view"
      :year="label"
      :progress="progress"
      :stripes="stripes"
      :photos="photos"
      :needed="story?.needed"
      :built-at="story?.built_at"
      :can-update="view === 'ready' && canUpdate"
      @action="act"
      @update="start"
      @close="leave"
    />
  </div>
</template>
